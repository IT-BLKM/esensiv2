<?php

namespace App\Actions\Presensi;

use App\Models\Pengajuan;
use App\Models\Presensi;
use Illuminate\Support\Carbon;

/**
 * Satu-satunya tempat menghitung menit keterlambatan satu baris presensi.
 *
 * Dipakai dashboard (#34), histori pegawai (#33), dan nanti rekap semua
 * pegawai (#44) supaya angkanya tidak pernah berbeda antar halaman.
 */
class HitungMenitTerlambatAction
{
    /**
     * Hasil per baris presensi yang sudah tersimpan. TUKIN memanggil action
     * ini beberapa kali untuk baris yang sama (TL, batas pulang, penggantian).
     *
     * @var array<string, int>
     */
    private array $cache = [];

    /**
     * Menit keterlambatan satu baris presensi. Nol berarti tidak terlambat
     * atau tidak bisa dihitung (bukan hadir, tanpa jam masuk, tanpa shift,
     * atau shift yang dikecualikan lewat config).
     *
     * @param  list<string>|null  $kodeDiabaikan  Default: ambil dari config/presensi.php
     */
    public function __invoke(Presensi $presensi, ?array $kodeDiabaikan = null): int
    {
        /*
         * Hanya baris tersimpan dengan snapshot shift yang di-cache: kunci
         * memuat nilai yang menentukan hasil, jadi perubahan jam tetap aman.
         */
        $kunci = $kodeDiabaikan === null && $presensi->exists && $presensi->shift_jam_masuk !== null
            ? $presensi->id.'|'.$presensi->jam_masuk.'|'.$presensi->shift_jam_masuk
            : null;

        if ($kunci !== null && array_key_exists($kunci, $this->cache)) {
            return $this->cache[$kunci];
        }

        $hasil = $this->hitung($presensi, $kodeDiabaikan);

        if ($kunci !== null) {
            $this->cache[$kunci] = $hasil;
        }

        return $hasil;
    }

    /**
     * @param  list<string>|null  $kodeDiabaikan
     */
    private function hitung(Presensi $presensi, ?array $kodeDiabaikan): int
    {
        if ($presensi->status !== 'hadir' || $presensi->jam_masuk === null) {
            return 0;
        }

        $kodeDiabaikan ??= $this->kodeJamKerjaDiabaikan();
        $shift = $presensi->jamKerja;

        if ($shift === null || in_array($shift->kode, $kodeDiabaikan, true)) {
            return 0;
        }

        $pengajuan = $presensi->pengajuan;

        if (
            $pengajuan !== null
            && $pengajuan->jenis === 'dl'
            && $pengajuan->mode_dl === Pengajuan::MODE_DL_SETENGAH
        ) {
            return 0;
        }

        $batasMasuk = Carbon::parse($presensi->shift_jam_masuk ?? $shift->jam_masuk);
        $jamMasuk = Carbon::parse($presensi->jam_masuk);
        $selisihDetik = $jamMasuk->getTimestamp() - $batasMasuk->getTimestamp();

        if ($selisihDetik <= 0) {
            return 0;
        }

        /*
         * Detik dibuang, bukan dibulatkan: 07:30:56 masih dianggap 07:30
         * (tidak terlambat), 08:00:59 masih 30 menit (TL1), dan 08:01:00
         * baru 31 menit (TL2).
         */
        return intdiv($selisihDetik, 60);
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
