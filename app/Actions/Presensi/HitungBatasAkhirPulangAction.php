<?php

namespace App\Actions\Presensi;

use App\Actions\Pengaturan\AmbilBatasAkhirPulangAction;
use App\Models\JamKerja;
use App\Models\Pengajuan;
use App\Models\Presensi;
use Carbon\CarbonImmutable;

/**
 * Satu-satunya tempat menentukan batas akhir absen pulang dan penerapan
 * PSW4 (issue #159):
 *
 * - Batas dasar = target pulang (jam_pulang + menit keterlambatan) + 60 menit;
 *   tanpa keterlambatan batasnya jam_pulang + 60 menit.
 * - Admin dapat menetapkan batas jam terakhir absen pulang (HH:MM). Bila
 *   batas itu lebih lambat dari batas dasar, absen pulang setelah target + 1
 *   jam tetap tidak dinilai PSW4 selama belum melewati batas tersebut
 *   (mis. karena lembur). Batas mengikuti tanggal jam pulang shift, sehingga
 *   shift malam memakai tanggal H+1.
 * - PSW4 (langsung, tidak bertingkat) bila absen pulang melewati batas akhir,
 *   termasuk bila hadir tanpa absen pulang setelah batas akhir terlewati.
 *   Batas akhir (bukan `jam_pulang`) dipakai agar pegawai tetap punya waktu
 *   mengganti keterlambatan sebelum dinilai PSW4 (issue #167).
 *
 * Dipakai potongan TUKIN dan laporan harian supaya keputusannya sama.
 * Pengecualian sama dengan aturan PSW lain: shift `kode_jam_kerja_diabaikan`
 * dan DL setengah hari tidak dinilai.
 */
class HitungBatasAkhirPulangAction
{
    /**
     * Toleransi dasar setelah target pulang sebelum absen pulang dinilai PSW4
     * (keputusan QA, issue #159).
     */
    private const TOLERANSI_AKHIR_MENIT = 60;

    /** @var array<string, CarbonImmutable> */
    private array $tanggalCache = [];

    public function __construct(
        private readonly HitungMenitTerlambatAction $hitungMenitTerlambat,
        private readonly TentukanWaktuShiftAction $waktuShift,
        private readonly AmbilBatasAkhirPulangAction $ambilBatasAkhir,
    ) {}

    /**
     * Waktu batas akhir absen pulang pada tanggal presensi, atau null bila
     * baris tidak dinilai PSW (bukan hadir, tanpa shift, shift dikecualikan,
     * atau DL setengah hari).
     */
    public function __invoke(Presensi $presensi, ?JamKerja $shift = null): ?CarbonImmutable
    {
        $shift = $this->shiftDinilai($presensi, $shift);

        if ($presensi->status !== 'hadir' || $shift === null) {
            return null;
        }

        $menitTerlambat = ($this->hitungMenitTerlambat)($presensi);
        $jamPulang = $this->waktuShift->pulang($presensi, $this->tanggalPresensi((string) $presensi->tgl_presensi));

        if ($jamPulang === null) {
            return null;
        }

        return $this->batasEfektif(
            $jamPulang->addMinutes($menitTerlambat)->addMinutes(self::TOLERANSI_AKHIR_MENIT),
        );
    }

    /**
     * Batas yang diatur admin hanya memperpanjang batas dasar (tidak pernah
     * mempersempit jendela target + 60 menit). Jam ditempel pada tanggal jam
     * pulang shift agar shift malam dinilai pada H+1.
     */
    private function batasEfektif(CarbonImmutable $batasDasar): CarbonImmutable
    {
        $jamBatas = ($this->ambilBatasAkhir)();

        if ($jamBatas === null) {
            return $batasDasar;
        }

        [$jam, $menit] = array_map('intval', explode(':', $jamBatas));
        $batasAdmin = $batasDasar->setTime($jam, $menit);

        return $batasAdmin->gt($batasDasar) ? $batasAdmin : $batasDasar;
    }

    /**
     * PSW4 bila absen pulang melewati batas akhir, atau bila hadir tanpa absen
     * pulang dan batas akhir sudah terlewati. Hari ini dinilai terhadap jam
     * sekarang; hari yang sudah lewat pasti PSW4, hari yang belum lewat belum
     * bisa diputuskan.
     */
    public function psw4(Presensi $presensi, ?JamKerja $shift = null): bool
    {
        $shift = $this->shiftDinilai($presensi, $shift);

        if ($presensi->status !== 'hadir' || $shift === null) {
            return false;
        }

        $batas = ($this)($presensi, $shift);

        if ($batas === null) {
            return false;
        }

        if ($presensi->jam_keluar === null) {
            // Detik dibuang agar 17:00:30 masih dianggap 17:00.
            return $this->sekarang()->startOfMinute()->gt($batas->startOfMinute());
        }

        $keluar = $this->waktuShift->keluar($presensi, $this->tanggalPresensi((string) $presensi->tgl_presensi));

        return $keluar !== null && $keluar->startOfMinute()->gt($batas->startOfMinute());
    }

    /**
     * Shift yang dinilai PSW, atau null bila tidak ada jam pulang, masuk
     * daftar kecualikan, atau baris ini DL setengah hari.
     */
    private function shiftDinilai(Presensi $presensi, ?JamKerja $shift): ?JamKerja
    {
        $shift ??= $presensi->jamKerja;

        if (! $shift instanceof JamKerja || $this->waktuShift->jamPulang($presensi) === null) {
            return null;
        }

        if (in_array($shift->kode, $this->kodeJamKerjaDiabaikan(), true)) {
            return null;
        }

        $pengajuan = $presensi->pengajuan;

        if (
            $pengajuan instanceof Pengajuan
            && $pengajuan->jenis === 'dl'
            && $pengajuan->mode_dl === Pengajuan::MODE_DL_SETENGAH
        ) {
            return null;
        }

        return $shift;
    }

    private function sekarang(): CarbonImmutable
    {
        return CarbonImmutable::now((string) config('presensi.zona_waktu', 'Asia/Jakarta'));
    }

    /**
     * Parse tanggal presensi sekali per tanggal; dipanggil untuk setiap baris.
     */
    private function tanggalPresensi(string $tanggal): CarbonImmutable
    {
        return $this->tanggalCache[$tanggal] ??= CarbonImmutable::parse($tanggal);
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
