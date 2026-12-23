<?php

namespace App\Actions\Presensi;

use App\Actions\Pengajuan\CariPengajuanDlHariIniAction;
use App\Actions\Pengaturan\AmbilLokasiKantorAction;
use App\Actions\Wfh\TentukanShiftEfektifAction;
use App\Models\HariLibur;
use App\Models\JamKerja;
use App\Models\KonfigurasiJamKerja;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\PenggantianKeterlambatan;
use App\Models\Presensi;
use App\Models\TukinPeriode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class StorePresensiAction
{
    public function __construct(
        private readonly CariPengajuanDlHariIniAction $cariDlHariIni,
        private readonly AmbilLokasiKantorAction $ambilLokasiKantor,
        private readonly HitungPenggantianKeterlambatanAction $hitungPenggantian,
        private readonly TentukanShiftEfektifAction $tentukanShiftEfektif,
        private readonly CariPresensiLintasHariAction $cariPresensiLintasHari,
    ) {}

    /**
     * Batas ukuran foto setelah base64 didekode (byte).
     */
    private const MAKS_BYTE_FOTO = 3 * 1024 * 1024;

    /**
     * Format gambar yang diterima dari canvas halaman presensi.
     *
     * @var array<int, string>
     */
    private const MIME_FOTO = ['image/jpeg', 'image/png'];

    /**
     * Catat absen masuk atau pulang untuk satu pegawai pada hari ini.
     *
     * Server tidak mempercayai klien: shift, radius (Haversine), jenis alur,
     * dan foto divalidasi ulang di sini. Foto disimpan di disk `local`
     * (storage/app/private), bukan storage publik.
     *
     * @param  array{jenis: string, foto: string, koordinat: string, akurasi?: int|string|null, konfirmasi_pulang_cepat?: bool|string|null}  $data
     * @return array{jenis: string, presensi: Presensi, diganti: bool}
     *
     * @throws PresensiException
     */
    public function __invoke(Pegawai $pegawai, array $data): array
    {
        $sekarang = CarbonImmutable::now((string) config('presensi.zona_waktu', 'Asia/Jakarta'));

        if (TukinPeriode::terkunci($sekarang->year, $sekarang->month)) {
            throw PresensiException::periodeTerkunci();
        }

        $jenis = $data['jenis'];
        $konfirmasiPulangCepat = (bool) ($data['konfirmasi_pulang_cepat'] ?? false);
        $koordinat = $this->normalisasiKoordinat($data['koordinat']);

        $dlHariIni = ($this->cariDlHariIni)($pegawai, $sekarang);
        $dlSetengah = $dlHariIni?->mode_dl === Pengajuan::MODE_DL_SETENGAH;

        [$isiFoto, $ekstensiFoto] = $this->bacaFoto($data['foto']);

        $pathFoto = null;
        $fotoLama = null;
        $menggantiPulang = false;

        try {
            $presensi = DB::transaction(function () use (
                $pegawai,
                $jenis,
                $konfirmasiPulangCepat,
                $koordinat,
                $isiFoto,
                $ekstensiFoto,
                $sekarang,
                $dlHariIni,
                $dlSetengah,
                &$pathFoto,
                &$fotoLama,
                &$menggantiPulang,
            ): Presensi {
                /*
                 * Kunci periode yang sama dengan aksi admin: menutup celah
                 * admin mengunci setelah pengecekan di luar transaksi.
                 */
                if (TukinPeriode::kunci($sekarang->year, $sekarang->month)->terkunci) {
                    throw PresensiException::periodeTerkunci();
                }

                $presensi = Presensi::query()
                    ->where('id_pegawai', $pegawai->id)
                    ->where('tgl_presensi', $sekarang->toDateString())
                    ->lockForUpdate()
                    ->first();

                /*
                 * Shift malam: absen pulang dilakukan setelah tengah malam,
                 * padahal barisnya tercatat pada tanggal masuk. Bila hari ini
                 * belum ada baris, cari baris kemarin yang masih terbuka dan
                 * shift-nya melewati tengah malam.
                 */
                if ($presensi === null && $jenis === 'keluar') {
                    $presensi = ($this->cariPresensiLintasHari)($pegawai, $sekarang, kunci: true);
                }

                /*
                 * Shift pulang mengikuti shift yang tercatat saat masuk, bukan
                 * jadwal efektif hari ini (bisa berubah bila admin mengubah
                 * rolling WFH di tengah hari). Shift masuk memakai jadwal efektif.
                 */
                $shiftTercatat = $presensi?->jamKerja;
                $shift = $jenis === 'keluar' && $shiftTercatat instanceof JamKerja
                    ? $shiftTercatat
                    : $this->shiftHariIni($pegawai, $sekarang);

                /*
                 * Shift WFH (#160) boleh absen dari luar radius kantor. Koordinat
                 * tetap diminta dan direkam untuk riwayat; hanya validasi radius
                 * yang dilewati. Wajah tetap wajib terdeteksi.
                 *
                 * Keputusan WFH diambil terpisah dari shift pengganti: bila
                 * JWFH belum ada atau shiftnya tidak kompatibel, pegawai tetap
                 * berhak absen dari rumah. Untuk absen pulang shift malam,
                 * tanggal yang dinilai adalah tanggal presensinya (kemarin).
                 */
                $tanggalWfh = $presensi?->tgl_presensi !== null
                    ? CarbonImmutable::parse((string) $presensi->tgl_presensi, (string) config('presensi.zona_waktu', 'Asia/Jakarta'))
                    : $sekarang;

                if (! $shift->wfh && ! $this->tentukanShiftEfektif->wfhPada($pegawai, $tanggalWfh)) {
                    $this->pastikanDalamRadius($koordinat);
                }

                if ($presensi !== null && $presensi->status !== 'hadir') {
                    throw PresensiException::statusHariIni($presensi->status);
                }

                if ($jenis === 'masuk') {
                    if ($presensi !== null) {
                        throw PresensiException::sudahMasuk();
                    }

                    $jamSekarang = $sekarang->format('H:i:s');

                    if ($dlSetengah) {
                        if ($jamSekarang > $shift->jam_pulang) {
                            throw PresensiException::dlSetengahLewat($shift->jam_pulang);
                        }
                    } else {
                        /*
                         * Sebelum awal_masuk tetap ditolak. Setelah akhir_masuk
                         * absen masuk diterima sebagai keterlambatan (#159):
                         * jam masuk = waktu sekarang, lalu alur masuk → pulang
                         * berjalan normal sehingga tidak ada jalan buntu.
                         */
                        if ($jamSekarang < $shift->awal_masuk) {
                            throw PresensiException::sebelumAwalMasuk($shift->awal_masuk);
                        }
                    }

                    $pathFoto = $this->simpanFoto($pegawai, 'masuk', $sekarang, $isiFoto, $ekstensiFoto);

                    return Presensi::create([
                        'id_pegawai' => $pegawai->id,
                        'id_jam_kerja' => $shift->id,
                        'shift_jam_masuk' => $shift->jam_masuk,
                        'shift_jam_pulang' => $shift->jam_pulang,
                        'id_pengajuan' => $dlSetengah ? $dlHariIni?->id : null,
                        'tgl_presensi' => $sekarang->toDateString(),
                        'jam_masuk' => $sekarang->format('H:i:s'),
                        'jam_keluar' => null,
                        'foto_masuk' => $pathFoto,
                        'foto_keluar' => null,
                        'koordinat_masuk' => $koordinat['teks'],
                        'koordinat_keluar' => null,
                        'status' => 'hadir',
                    ]);
                }

                if ($dlSetengah) {
                    throw PresensiException::dlSetengahSatuKali();
                }

                if ($presensi === null || $presensi->jam_masuk === null) {
                    throw PresensiException::belumMasuk();
                }

                /*
                 * Absen pulang ulang hanya dibuka selama penggantian
                 * keterlambatan belum terpenuhi. Jam baru wajib lebih lambat
                 * dari jam pulang sebelumnya agar klik ganda tidak menimpa
                 * foto dan snapshot yang sama. Foto lama dihapus setelah
                 * transaksi berhasil.
                 */
                if ($presensi->jam_keluar !== null) {
                    $penggantian = ($this->hitungPenggantian)($presensi, $shift);

                    $bolehPulangUlang = $penggantian !== null
                        && $penggantian['bisaDiganti']
                        && ! $penggantian['terpenuhi'];

                    if (! $bolehPulangUlang || $sekarang->format('H:i:s') <= $presensi->jam_keluar) {
                        throw PresensiException::sudahKeluar();
                    }

                    $fotoLama = $presensi->foto_keluar;
                    $menggantiPulang = true;
                }

                /*
                 * Pulang lebih awal boleh dicatat setelah pegawai menyetujui
                 * konfirmasi di halaman presensi. Flag ini mencegah checkout
                 * tidak sengaja lewat API tanpa konfirmasi. Jam pulang diambil
                 * dari snapshot saat masuk agar perubahan master shift tidak
                 * mengunci pegawai yang sudah absen dengan jam berbeda.
                 */
                $jamPulang = $presensi->shift_jam_pulang ?? $shift->jam_pulang;

                if ($sekarang->format('H:i:s') < $jamPulang && ! $konfirmasiPulangCepat) {
                    throw PresensiException::sebelumJamPulang($jamPulang);
                }

                $pathFoto = $this->simpanFoto($pegawai, 'keluar', $sekarang, $isiFoto, $ekstensiFoto);

                $presensi->update([
                    'jam_keluar' => $sekarang->format('H:i:s'),
                    'foto_keluar' => $pathFoto,
                    'koordinat_keluar' => $koordinat['teks'],
                    // Lengkapi snapshot untuk baris lama yang belum punya.
                    'shift_jam_masuk' => $presensi->shift_jam_masuk ?? $shift->jam_masuk,
                    'shift_jam_pulang' => $presensi->shift_jam_pulang ?? $shift->jam_pulang,
                ]);

                $presensi->refresh();

                $this->simpanPenggantianKeterlambatan($presensi, $shift);

                return $presensi;
            });
        } catch (Throwable $error) {
            if (is_string($pathFoto)) {
                Storage::disk('local')->delete($pathFoto);
            }

            /*
             * Dobel klik race: dua request masuk lolos pengecekan awal, lalu
             * yang kalah menabrak UNIQUE(tgl_presensi, id_pegawai). Ubah jadi
             * respons 409 yang jelas, bukan error 500.
             */
            if (
                $error instanceof QueryException
                && $jenis === 'masuk'
                && $this->sudahAdaPresensi($pegawai, $sekarang)
            ) {
                throw PresensiException::sudahMasuk();
            }

            throw $error;
        }

        if (
            is_string($fotoLama)
            && $fotoLama !== ''
            && $fotoLama !== $presensi->foto_keluar
        ) {
            Storage::disk('local')->delete($fotoLama);
        }

        return [
            'jenis' => $jenis,
            'presensi' => $presensi,
            'diganti' => $menggantiPulang,
        ];
    }

    /**
     * Simpan snapshot penggantian otomatis setelah absen pulang. Baris lama
     * tanpa snapshot tetap dihitung langsung dari jam masuk/keluar.
     */
    private function simpanPenggantianKeterlambatan(Presensi $presensi, JamKerja $shift): void
    {
        $hasil = ($this->hitungPenggantian)($presensi, $shift, abaikanSnapshot: true);

        if ($hasil === null || $hasil['jamSelesai'] === null) {
            return;
        }

        PenggantianKeterlambatan::query()->updateOrCreate(
            ['id_presensi' => $presensi->id],
            [
                'tanggal' => $hasil['tanggal'],
                'jam_mulai' => $hasil['jamMulai'],
                'jam_selesai' => $hasil['jamSelesai'],
                'target_pulang' => $hasil['targetPulang'],
                'batas_pulang' => $hasil['batasPulang'],
                'menit_terlambat' => $hasil['menitTerlambat'],
                'menit_diganti' => $hasil['menitDiganti'],
                'bisa_diganti' => $hasil['bisaDiganti'],
                'terpenuhi' => $hasil['terpenuhi'],
                'catatan' => $hasil['catatan'],
            ],
        );
    }

    private function shiftHariIni(Pegawai $pegawai, CarbonInterface $sekarang): JamKerja
    {
        if (HariLibur::padaTanggal($sekarang)) {
            throw PresensiException::hariLibur();
        }

        $namaHari = KonfigurasiJamKerja::HARI[$sekarang->dayOfWeekIso - 1];

        $shift = KonfigurasiJamKerja::query()
            ->with('jamKerja')
            ->where('id_pegawai', $pegawai->id)
            ->where('hari', $namaHari)
            ->first()
            ?->jamKerja;

        if ($shift === null) {
            throw PresensiException::jadwal();
        }

        return $this->tentukanShiftEfektif->untukBase($pegawai, $sekarang, $shift) ?? $shift;
    }

    /**
     * @return array{latitude: float, longitude: float, teks: string}
     */
    private function normalisasiKoordinat(string $koordinat): array
    {
        [$lintang, $bujur] = array_map('trim', explode(',', $koordinat, 2));

        return [
            'latitude' => (float) $lintang,
            'longitude' => (float) $bujur,
            'teks' => $lintang.','.$bujur,
        ];
    }

    /**
     * @param  array{latitude: float, longitude: float, teks: string}  $koordinat
     */
    private function pastikanDalamRadius(array $koordinat): void
    {
        $daftarLokasi = ($this->ambilLokasiKantor)();
        $jarakTerdekat = null;
        $radiusTerdekat = null;

        foreach ($daftarLokasi as $lokasi) {
            $jarak = $this->jarakMeter(
                $koordinat['latitude'],
                $koordinat['longitude'],
                (float) $lokasi->latitude,
                (float) $lokasi->longitude,
            );

            if ($jarak <= $lokasi->radius) {
                return;
            }

            if ($jarakTerdekat === null || $jarak < $jarakTerdekat) {
                $jarakTerdekat = $jarak;
                $radiusTerdekat = $lokasi->radius;
            }
        }

        throw PresensiException::radius($jarakTerdekat ?? 0.0, $radiusTerdekat ?? 0);
    }

    /**
     * Jarak Haversine dalam meter — bukan selisih derajat mentah.
     */
    private function jarakMeter(float $lintang1, float $bujur1, float $lintang2, float $bujur2): float
    {
        $radiusBumi = 6371000.0;
        $selisihLintang = deg2rad($lintang2 - $lintang1);
        $selisihBujur = deg2rad($bujur2 - $bujur1);

        $a = sin($selisihLintang / 2) ** 2
            + cos(deg2rad($lintang1)) * cos(deg2rad($lintang2)) * sin($selisihBujur / 2) ** 2;

        return 2 * $radiusBumi * asin(sqrt($a));
    }

    /**
     * @return array{0: string, 1: string} isi biner dan ekstensi file
     */
    private function bacaFoto(string $foto): array
    {
        if (preg_match('#^data:image/(jpeg|jpg|png);base64,(.+)$#is', $foto, $cocok) !== 1) {
            throw PresensiException::foto();
        }

        $isi = base64_decode($cocok[2], true);

        if ($isi === false || $isi === '' || strlen($isi) > self::MAKS_BYTE_FOTO) {
            throw PresensiException::foto();
        }

        $info = @getimagesizefromstring($isi);

        if ($info === false || ! in_array($info['mime'], self::MIME_FOTO, true)) {
            throw PresensiException::foto();
        }

        return [$isi, $info['mime'] === 'image/png' ? 'png' : 'jpg'];
    }

    private function simpanFoto(
        Pegawai $pegawai,
        string $jenis,
        CarbonInterface $sekarang,
        string $isi,
        string $ekstensi,
    ): string {
        $path = sprintf(
            'presensi/%s/%d-%s-%s.%s',
            $sekarang->format('Y/m/d'),
            $pegawai->id,
            $jenis,
            Str::uuid()->toString(),
            $ekstensi,
        );

        if (! Storage::disk('local')->put($path, $isi)) {
            throw PresensiException::fotoGagalDisimpan();
        }

        return $path;
    }

    private function sudahAdaPresensi(Pegawai $pegawai, CarbonInterface $sekarang): bool
    {
        return Presensi::query()
            ->where('id_pegawai', $pegawai->id)
            ->where('tgl_presensi', $sekarang->toDateString())
            ->exists();
    }
}
