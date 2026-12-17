<?php

namespace App\Actions\Presensi;

use App\Models\Pegawai;
use App\Models\Presensi;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Baris presensi kemarin yang masih terbuka untuk shift lintas tengah malam.
 *
 * Satu baris presensi mewakili satu shift pada tanggal masuk. Shift malam
 * (mis. 22:00–06:00) baru selesai di hari berikutnya, sehingga absen pulang
 * harus mencari baris kemarin yang belum punya jam keluar.
 *
 * Dipakai StorePresensiAction (absen pulang setelah tengah malam) dan
 * RekapKehadiranAction (halaman presensi harus menawarkan absen pulang, bukan
 * absen masuk lagi).
 */
class CariPresensiLintasHariAction
{
    /**
     * @param  bool  $kunci  Pakai lockForUpdate di dalam transaksi presensi.
     */
    public function __invoke(Pegawai $pegawai, CarbonInterface $sekarang, bool $kunci = false): ?Presensi
    {
        $query = Presensi::query()
            ->with('jamKerja')
            ->where('id_pegawai', $pegawai->id)
            ->where('tgl_presensi', CarbonImmutable::instance($sekarang)->subDay()->toDateString())
            ->whereNull('jam_keluar')
            ->orderBy('id');

        if ($kunci) {
            $query->lockForUpdate();
        }

        $kandidat = $query->first();

        if ($kandidat === null) {
            return null;
        }

        $masuk = $kandidat->shift_jam_masuk ?? $kandidat->jamKerja?->jam_masuk;
        $pulang = $kandidat->shift_jam_pulang ?? $kandidat->jamKerja?->jam_pulang;

        return $masuk !== null && $pulang !== null && $pulang <= $masuk
            ? $kandidat
            : null;
    }
}
