<?php

namespace App\Actions\Laporan;

use App\Actions\Wfh\TentukanShiftEfektifAction;
use App\Models\HariLibur;
use App\Models\JamKerja;
use App\Models\KonfigurasiJamKerja;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\Presensi;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Daftar hari kerja terjadwal yang tidak punya baris presensi sama sekali.
 *
 * Dipakai HitungPotonganTunjanganKinerjaAction (issue #167): hari yang tidak
 * pernah diabsen tetap harus dinilai TL3 setelah batas akhir masuk dan PSW4
 * setelah batas akhir pulang. Baris yang dikembalikan belum tersimpan dan
 * sengaja berbentuk Presensi supaya evaluasi TL/PSW memakai jalur yang sama
 * dengan baris presensi biasa.
 *
 * Jadwal, hari libur, dan pengajuan approved di-cache per instance karena
 * rekap tahunan memanggil action ini berkali-kali untuk pegawai yang sama.
 */
class HitungHariTanpaPresensiAction
{
    /** @var array<int, Collection<string, KonfigurasiJamKerja>> */
    private array $jadwalCache = [];

    /** @var array<string, array<string, true>> */
    private array $hariLiburCache = [];

    /** @var array<string, array<string, true>> */
    private array $pengajuanCache = [];

    public function __construct(
        private readonly TentukanShiftEfektifAction $tentukanShiftEfektif,
    ) {}

    /**
     * @param  list<string>  $tanggalAdaPresensi  Tanggal (Y-m-d) yang sudah punya baris presensi.
     * @return list<Presensi>
     */
    public function __invoke(
        Pegawai $pegawai,
        CarbonImmutable $mulai,
        CarbonImmutable $selesai,
        array $tanggalAdaPresensi,
    ): array {
        // Rentang dari pemanggil berupa tanggal; samakan zona waktu dengan
        // jam kantor agar perbandingan "hari ini" tidak bergeser satu hari.
        $mulai = CarbonImmutable::parse($mulai->toDateString(), $this->zonaWaktu())->startOfDay();
        $selesai = CarbonImmutable::parse($selesai->toDateString(), $this->zonaWaktu())->startOfDay();

        if ($selesai->lt($mulai)) {
            return [];
        }

        // Tanpa konfigurasi eksplisit jadwal tidak bisa dipastikan; jangan menilai.
        $jadwalPerHari = $this->jadwal($pegawai);

        if ($jadwalPerHari->isEmpty()) {
            return [];
        }

        $sekarang = CarbonImmutable::now($this->zonaWaktu());
        $hariIni = $sekarang->startOfDay();
        $batasAwal = $mulai->gt($hariIni) ? null : $mulai;
        $batasAkhir = $selesai->lt($hariIni) ? $selesai : $hariIni;

        if ($batasAwal === null || $batasAkhir->lt($batasAwal)) {
            return [];
        }

        $sudahAda = array_fill_keys($tanggalAdaPresensi, true);
        $hariLibur = $this->hariLibur($batasAwal, $batasAkhir);
        $dibuatPada = $this->tanggalDibuat($pegawai);
        $pengajuan = $this->tanggalPengajuan($batasAwal, $batasAkhir, $pegawai);
        $kodeDiabaikan = $this->kodeJamKerjaDiabaikan();
        $hasil = [];

        for ($tanggal = $batasAwal; $tanggal->lte($batasAkhir); $tanggal = $tanggal->addDay()) {
            $key = $tanggal->toDateString();

            if (
                isset($sudahAda[$key])
                || isset($hariLibur[$key])
                || isset($pengajuan[$key])
                || ($dibuatPada !== null && $tanggal->lt($dibuatPada))
            ) {
                continue;
            }

            $namaHari = KonfigurasiJamKerja::HARI[$tanggal->dayOfWeekIso - 1];
            $shift = $this->tentukanShiftEfektif->untukBase(
                $pegawai,
                $tanggal,
                $jadwalPerHari->get($namaHari)?->jamKerja,
            );

            if (! $shift instanceof JamKerja || in_array($shift->kode, $kodeDiabaikan, true)) {
                continue;
            }

            /*
             * TL3 baru berlaku setelah batas akhir masuk terlewati. Hari yang
             * sudah lewat selalu lolos; hari ini dibandingkan dengan jam sekarang.
             */
            $akhirMasuk = $this->waktu($key, (string) $shift->akhir_masuk);

            if ($sekarang->lte($akhirMasuk)) {
                continue;
            }

            $baris = new Presensi([
                'id_pegawai' => $pegawai->id,
                'id_jam_kerja' => $shift->id,
                'id_pengajuan' => null,
                'tgl_presensi' => $key,
                'jam_masuk' => null,
                'jam_keluar' => null,
                'status' => 'hadir',
            ]);
            $baris->setRelation('jamKerja', $shift);
            $baris->setRelation('pengajuan', null);
            $baris->setRelation('penggantianKeterlambatan', null);

            $hasil[] = $baris;
        }

        return $hasil;
    }

    /**
     * @return Collection<string, KonfigurasiJamKerja>
     */
    private function jadwal(Pegawai $pegawai): Collection
    {
        return $this->jadwalCache[$pegawai->id] ??= KonfigurasiJamKerja::query()
            ->with('jamKerja')
            ->where('id_pegawai', $pegawai->id)
            ->get(['hari', 'id_jam_kerja'])
            ->keyBy('hari');
    }

    /**
     * Tanggal (zona waktu kantor) saat data pegawai dibuat; tanggal sebelumnya
     * tidak dinilai agar pegawai baru tidak dihukum mundur.
     */
    private function tanggalDibuat(Pegawai $pegawai): ?CarbonImmutable
    {
        $dibuat = $pegawai->created_at;

        return $dibuat === null
            ? null
            : CarbonImmutable::instance($dibuat)->setTimezone($this->zonaWaktu())->startOfDay();
    }

    /**
     * Peta tanggal libur satu tahun penuh, dipakai ulang antar bulan.
     *
     * @return array<string, true>
     */
    private function hariLibur(CarbonImmutable $mulai, CarbonImmutable $selesai): array
    {
        $key = $mulai->year.'-'.$selesai->year;

        return $this->hariLiburCache[$key] ??= array_fill_keys(
            HariLibur::dalamRentang($mulai->copy()->startOfYear(), $selesai->copy()->endOfYear()),
            true,
        );
    }

    /**
     * Peta tanggal yang tercakup pengajuan pending atau approved, supaya
     * cuti/sakit/DL resmi maupun yang masih menunggu keputusan tidak pernah
     * dianggap tidak hadir. Pengajuan yang ditolak tidak masuk peta, sehingga
     * TL3/PSW4 hari itu otomatis kembali dinilai.
     *
     * @return array<string, true>
     */
    private function tanggalPengajuan(CarbonImmutable $mulai, CarbonImmutable $selesai, Pegawai $pegawai): array
    {
        $key = $pegawai->id.'|'.$mulai->year.'-'.$selesai->year;

        if (isset($this->pengajuanCache[$key])) {
            return $this->pengajuanCache[$key];
        }

        $awalTahun = $mulai->copy()->startOfYear();
        $akhirTahun = $selesai->copy()->endOfYear();
        $pengajuan = Pengajuan::query()
            ->where('id_pegawai', $pegawai->id)
            ->whereIn('status', ['pending', 'approved'])
            ->where('tanggal_mulai', '<=', $akhirTahun->toDateString())
            ->where('tanggal_berakhir', '>=', $awalTahun->toDateString())
            ->get(['tanggal_mulai', 'tanggal_berakhir']);

        $tanggal = [];

        foreach ($pengajuan as $item) {
            $dari = CarbonImmutable::parse((string) $item->tanggal_mulai)->startOfDay();
            $sampai = CarbonImmutable::parse((string) $item->tanggal_berakhir)->startOfDay();

            for ($hari = $dari; $hari->lte($sampai); $hari = $hari->addDay()) {
                $tanggal[$hari->toDateString()] = true;
            }
        }

        return $this->pengajuanCache[$key] = $tanggal;
    }

    private function waktu(string $tanggal, string $jam): CarbonImmutable
    {
        return CarbonImmutable::parse("{$tanggal} {$jam}", $this->zonaWaktu());
    }

    private function zonaWaktu(): string
    {
        return (string) config('presensi.zona_waktu', 'Asia/Jakarta');
    }

    /**
     * @return list<string>
     */
    private function kodeJamKerjaDiabaikan(): array
    {
        $kode = config('presensi.kode_jam_kerja_diabaikan', []);

        return is_array($kode) ? array_values($kode) : [];
    }
}
