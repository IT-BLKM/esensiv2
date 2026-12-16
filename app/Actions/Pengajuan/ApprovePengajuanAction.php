<?php

namespace App\Actions\Pengajuan;

use App\Actions\Cuti\HitungSisaCutiAction;
use App\Models\Cuti;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\PenggantianKeterlambatan;
use App\Models\Presensi;
use App\Models\TukinPeriode;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Setujui pengajuan dalam satu transaksi (issue #39):
 * 1. kunci baris pengajuan dan pastikan masih pending;
 * 2. tolak utuh bila ada presensi di rentang atau pengajuan approved lain
 *    yang tumpang tindih;
 * 3. buat baris presensi HANYA untuk hari kerja (bukan Sabtu/Minggu atau
 *    hari tanpa shift);
 * 4. update status + approver + waktu + catatan.
 *
 * Pengajuan Cuti Alasan Penting (C03) yang melebihi batas harinya dipecah
 * saat approve (#174): 5 hari kerja pertama tetap menempel pada pengajuan
 * C03, hari ke-6 dst menjadi pengajuan C01 internal berstatus approved
 * sehingga pemakaian dan rollover Cuti Tahunan ikut terhitung. Sisa C01
 * dicek ulang di sini karena bisa saja berubah sejak pengajuan dikirim.
 *
 * `saldo_cuti` sengaja tidak diubah: konsumsi diturunkan dari baris presensi
 * + saldo (docs/database-design.md aturan #4).
 */
class ApprovePengajuanAction
{
    public function __construct(
        private readonly DaftarHariKerjaAction $daftarHariKerja,
        private readonly HitungSisaCutiAction $hitungSisaCuti,
    ) {}

    /**
     * @return array{pengajuan: Pengajuan, jumlahPresensi: int, jumlahDilewati: int, jumlahDikonversi: int, jumlahDitaatkan: int, pengajuanPotongan: Pengajuan|null}
     */
    public function __invoke(User $admin, Pengajuan $pengajuan, ?string $catatan = null): array
    {
        Gate::forUser($admin)->authorize('decide', $pengajuan);

        $sekarang = CarbonImmutable::now((string) config('presensi.zona_waktu', 'Asia/Jakarta'));

        try {
            return DB::transaction(function () use ($admin, $pengajuan, $catatan, $sekarang): array {
                $terkunci = Pengajuan::query()
                    ->whereKey($pengajuan->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($terkunci->status !== 'pending') {
                    throw ValidationException::withMessages([
                        'pengajuan' => 'Pengajuan ini sudah diputuskan sebelumnya.',
                    ]);
                }

                /*
                 * Kunci data pegawai: dua approval berbeda untuk pegawai yang
                 * sama harus berjalan berurutan agar pengecekan tumpang tindih
                 * melihat keputusan transaksi sebelumnya.
                 */
                Pegawai::query()->whereKey($terkunci->id_pegawai)->lockForUpdate()->first();

                $mulai = CarbonImmutable::parse((string) $terkunci->tanggal_mulai)->startOfDay();
                $selesai = CarbonImmutable::parse((string) $terkunci->tanggal_berakhir)->startOfDay();

                TukinPeriode::kunciRentang($mulai, $selesai);

                if (TukinPeriode::adaTerkunciDalamRentang($mulai, $selesai)) {
                    throw ValidationException::withMessages([
                        'pengajuan' => 'Tidak bisa disetujui: periode TUKIN pada rentang ini sudah dikunci.',
                    ]);
                }

                $pengajuanBentrok = Pengajuan::query()
                    ->where('id_pegawai', $terkunci->id_pegawai)
                    ->where('id', '!=', $terkunci->id)
                    ->where('status', 'approved')
                    ->where('tanggal_mulai', '<=', $selesai->toDateString())
                    ->where('tanggal_berakhir', '>=', $mulai->toDateString())
                    ->orderBy('tanggal_mulai')
                    ->first(['tanggal_mulai', 'tanggal_berakhir']);

                if ($pengajuanBentrok !== null) {
                    $dari = CarbonImmutable::parse((string) $pengajuanBentrok->tanggal_mulai)->format('d/m/Y');
                    $sampai = CarbonImmutable::parse((string) $pengajuanBentrok->tanggal_berakhir)->format('d/m/Y');

                    throw ValidationException::withMessages([
                        'pengajuan' => "Tidak bisa disetujui: rentang bertabrakan dengan pengajuan approved {$dari} – {$sampai}.",
                    ]);
                }

                /*
                 * Hari dengan presensi lengkap atau non-hadir dilewati, bukan
                 * dibatalkan seluruhnya. Baris hadir yang belum lengkap (hanya
                 * masuk atau hanya pulang) tetap dipakai, lalu dikonversi
                 * menjadi baris pengajuan supaya tidak tersisa setengah absen
                 * yang tetap dinilai TL/PSW.
                 */
                $presensiAda = Presensi::query()
                    ->where('id_pegawai', $terkunci->id_pegawai)
                    ->whereBetween('tgl_presensi', [$mulai->toDateString(), $selesai->toDateString()])
                    ->get(['id', 'tgl_presensi', 'status', 'jam_masuk', 'jam_keluar', 'id_pengajuan'])
                    ->keyBy(fn (Presensi $item): string => (string) $item->tgl_presensi)
                    ->all();

                $terkunci->loadMissing(['pegawai', 'cuti']);

                $dlSetengah = $terkunci->jenis === 'dl'
                    && $terkunci->mode_dl === Pengajuan::MODE_DL_SETENGAH;

                // DL setengah: pegawai absen sendiri sekali; jangan buat baris otomatis.
                $hariKerja = $dlSetengah
                    ? []
                    : ($this->daftarHariKerja)($terkunci->pegawai, $mulai, $selesai);

                $jumlahHariAwal = count($hariKerja);
                $hariKerja = array_values(array_filter(
                    $hariKerja,
                    fn (array $hari): bool => $this->bolehDipakai($presensiAda[$hari['tanggal']] ?? null),
                ));
                $jumlahDilewati = $jumlahHariAwal - count($hariKerja);
                $jumlahDikonversi = count(array_filter(
                    $hariKerja,
                    fn (array $hari): bool => isset($presensiAda[$hari['tanggal']]),
                ));

                /*
                 * Kuota dicek ulang saat approve: pengajuan pending lain bisa
                 * disetujui lebih dulu, atau kuota berubah sejak pengajuan dibuat.
                 * C03 dikecualikan karena kelebihannya ditangani pecahC03.
                 */
                $cuti = $terkunci->cuti;

                if ($terkunci->jenis === 'cuti' && $cuti !== null && $cuti->kode !== Cuti::KODE_ALASAN_PENTING) {
                    $sisa = ($this->hitungSisaCuti)($terkunci->pegawai, $cuti, $mulai->year, $mulai);

                    if (($sisa['memenuhiSyarat'] ?? true) === false) {
                        throw ValidationException::withMessages([
                            'pengajuan' => $sisa['alasanTidakMemenuhi'] ?? 'Syarat cuti ini belum terpenuhi.',
                        ]);
                    }

                    $tersedia = $sisa['totalTersedia'];
                    $jumlahHari = count($hariKerja);

                    if ($tersedia !== null && $jumlahHari > $tersedia) {
                        throw ValidationException::withMessages([
                            'pengajuan' => "Tidak bisa disetujui: sisa kuota {$cuti->nama} hanya {$tersedia} hari, "
                                ."sedangkan pengajuan ini {$jumlahHari} hari kerja.",
                        ]);
                    }
                }

                $potongan = $this->pecahC03($terkunci, $hariKerja, $mulai->year);
                $hariC03 = $potongan === null ? $hariKerja : $potongan['c03'];

                $catatan = $catatan === null ? null : trim($catatan);

                $terkunci->update([
                    'status' => 'approved',
                    'disetujui_oleh' => $admin->id,
                    'disetujui_pada' => $sekarang->toDateTimeString(),
                    'catatan' => $catatan === '' ? null : $catatan,
                ]);

                /*
                 * DL setengah memakai baris presensi pegawai sendiri, bukan baris
                 * otomatis. Baris yang dibuat sebelum DL disetujui belum tertaut,
                 * sehingga TL/PSW tetap dinilai; tautkan sekarang supaya aturan
                 * "DL setengah tidak dinilai" berlaku.
                 */
                $jumlahDitaatkan = $dlSetengah
                    ? $this->tautkanPresensiDlSetengah($terkunci, $presensiAda)
                    : 0;

                foreach ($hariC03 as $hari) {
                    $this->terapkanPresensi($terkunci, $terkunci->id, $hari, $presensiAda[$hari['tanggal']] ?? null);
                }

                $pengajuanPotongan = null;

                if ($potongan !== null) {
                    $pengajuanPotongan = $this->buatPengajuanPotongan(
                        $terkunci,
                        $potongan['c01'],
                        $potongan['cutiTahunan'],
                        $admin,
                        $catatan === '' ? null : $catatan,
                        $sekarang,
                    );

                    foreach ($potongan['c01'] as $hari) {
                        $this->terapkanPresensi($terkunci, $pengajuanPotongan->id, $hari, $presensiAda[$hari['tanggal']] ?? null);
                    }
                }

                return [
                    'pengajuan' => $terkunci->refresh(),
                    'jumlahPresensi' => count($hariKerja) - $jumlahDikonversi,
                    'jumlahDilewati' => $jumlahDilewati,
                    'jumlahDikonversi' => $jumlahDikonversi,
                    'jumlahDitaatkan' => $jumlahDitaatkan,
                    'pengajuanPotongan' => $pengajuanPotongan,
                ];
            });
        } catch (UniqueConstraintViolationException $error) {
            // Race: presensi baru masuk setelah pengecekan. Transaksi sudah rollback.
            throw ValidationException::withMessages([
                'pengajuan' => 'Persetujuan gagal karena ada presensi baru di rentang tanggal tersebut. Coba lagi.',
            ]);
        }
    }

    /**
     * Pecah hari kerja pengajuan C03 yang melebihi batasnya (#174).
     *
     * Batas dihitung per hari kerja, bukan hari kalender. Sisa Cuti Tahunan
     * dicek ulang di sini karena bisa saja berubah sejak pengajuan dikirim;
     * bila kurang, persetujuan ditolak utuh.
     *
     * @param  list<array{id_jam_kerja: int|null, tanggal: string}>  $hariKerja
     * @return array{
     *     c03: list<array{id_jam_kerja: int|null, tanggal: string}>,
     *     c01: list<array{id_jam_kerja: int|null, tanggal: string}>,
     *     cutiTahunan: Cuti
     * }|null null bila bukan C03 atau tidak melebihi batas
     */
    private function pecahC03(Pengajuan $pengajuan, array $hariKerja, int $tahun): ?array
    {
        if ($pengajuan->jenis !== 'cuti') {
            return null;
        }

        $pengajuan->loadMissing(['pegawai', 'cuti']);
        $cuti = $pengajuan->cuti;
        $pegawai = $pengajuan->pegawai;

        if ($cuti === null || $pegawai === null || $cuti->kode !== Cuti::KODE_ALASAN_PENTING) {
            return null;
        }

        $batas = $cuti->maks_hari === null ? null : max(0, (int) $cuti->maks_hari);

        if ($batas === null || count($hariKerja) <= $batas) {
            return null;
        }

        $kelebihan = array_slice($hariKerja, $batas);

        $cutiTahunan = Cuti::query()->where('kode', Cuti::KODE_TAHUNAN)->first();

        if ($cutiTahunan === null) {
            throw ValidationException::withMessages([
                'pengajuan' => 'Tidak bisa disetujui: master Cuti Tahunan belum tersedia '
                    .'untuk memotong hari kelebihan Cuti Alasan Penting.',
            ]);
        }

        $sisa = (int) (($this->hitungSisaCuti)($pegawai, $cutiTahunan, $tahun)['totalTersedia'] ?? 0);
        $jumlahKelebihan = count($kelebihan);

        if ($jumlahKelebihan > $sisa) {
            throw ValidationException::withMessages([
                'pengajuan' => "Tidak bisa disetujui: kelebihan {$jumlahKelebihan} hari memotong Cuti Tahunan, "
                    ."tetapi sisa Cuti Tahunan hanya {$sisa} hari.",
            ]);
        }

        return [
            'c03' => array_slice($hariKerja, 0, $batas),
            'c01' => $kelebihan,
            'cutiTahunan' => $cutiTahunan,
        ];
    }

    /**
     * Pengajuan C01 internal berstatus approved untuk hari kelebihan C03.
     * Nama pengajuan dan penautan `id_pengajuan_induk` menjadi jejak audit
     * bahwa pemotongan berasal dari pengajuan C03 (#174).
     *
     * @param  list<array{id_jam_kerja: int|null, tanggal: string}>  $hari
     */
    private function buatPengajuanPotongan(
        Pengajuan $induk,
        array $hari,
        Cuti $cutiTahunan,
        User $admin,
        ?string $catatan,
        CarbonImmutable $sekarang,
    ): Pengajuan {
        return Pengajuan::query()->create([
            'id_pegawai' => $induk->id_pegawai,
            'id_cuti' => $cutiTahunan->id,
            'id_pengajuan_induk' => $induk->id,
            'tanggal_mulai' => $hari[0]['tanggal'],
            'tanggal_berakhir' => $hari[count($hari) - 1]['tanggal'],
            'jenis' => 'cuti',
            'keterangan' => "Potongan Cuti Tahunan dari pengajuan C03 #{$induk->id}.",
            'status' => 'approved',
            'disetujui_oleh' => $admin->id,
            'disetujui_pada' => $sekarang->toDateTimeString(),
            'catatan' => $catatan,
        ]);
    }

    /**
     * Tautkan baris hadir yang sudah ada ke pengajuan DL setengah. Snapshot
     * penggantian keterlambatan ikut dihapus karena DL setengah tidak dinilai
     * TL/PSW, sehingga jendela penggantian tidak relevan lagi.
     *
     * @param  array<string, Presensi>  $presensiAda
     */
    private function tautkanPresensiDlSetengah(Pengajuan $pengajuan, array $presensiAda): int
    {
        $jumlah = 0;

        foreach ($presensiAda as $presensi) {
            if ($presensi->status !== 'hadir' || $presensi->id_pengajuan !== null) {
                continue;
            }

            $presensi->update(['id_pengajuan' => $pengajuan->id]);

            PenggantianKeterlambatan::query()->where('id_presensi', $presensi->id)->delete();

            $jumlah++;
        }

        return $jumlah;
    }

    /**
     * Hari dengan presensi lengkap atau non-hadir dilewati. Baris hadir yang
     * belum lengkap tetap dipakai agar bisa dikonversi menjadi baris pengajuan.
     */
    private function bolehDipakai(?Presensi $presensi): bool
    {
        if ($presensi === null) {
            return true;
        }

        return $presensi->status === 'hadir'
            && ($presensi->jam_masuk === null || $presensi->jam_keluar === null);
    }

    /**
     * Buat baris presensi baru, atau konversi baris hadir parsial menjadi baris
     * pengajuan. Jam, foto, dan koordinat yang sudah tercatat dipertahankan
     * sebagai jejak; shift dilepas karena baris non-hadir tidak membawa shift.
     *
     * @param  array{id_jam_kerja: int|null, tanggal: string}  $hari
     */
    private function terapkanPresensi(Pengajuan $pengajuan, int $idPengajuan, array $hari, ?Presensi $lama): void
    {
        if (! $lama instanceof Presensi) {
            $this->buatPresensi($pengajuan, $idPengajuan, $hari);

            return;
        }

        $lama->update([
            'id_pengajuan' => $idPengajuan,
            'id_jam_kerja' => null,
            'status' => $pengajuan->jenis,
        ]);
    }

    private function buatPresensi(Pengajuan $pengajuan, int $idPengajuan, array $hari): void
    {
        Presensi::query()->create([
            'id_pegawai' => $pengajuan->id_pegawai,
            'id_jam_kerja' => $hari['id_jam_kerja'],
            'id_pengajuan' => $idPengajuan,
            'tgl_presensi' => $hari['tanggal'],
            'jam_masuk' => null,
            'jam_keluar' => null,
            'foto_masuk' => null,
            'foto_keluar' => null,
            'koordinat_masuk' => null,
            'koordinat_keluar' => null,
            'status' => $pengajuan->jenis,
        ]);
    }
}
