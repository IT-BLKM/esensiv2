<?php

namespace App\Actions\Presensi;

use App\Models\Presensi;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Satu-satunya tempat menerjemahkan jam shift + tanggal presensi menjadi
 * waktu absolut, termasuk shift malam yang melewati tengah malam.
 *
 * Shift dianggap lintas hari bila `jam_pulang <= jam_masuk` (mis. 22:00–06:00).
 * Untuk baris seperti itu, jam pulang berada di H+1. Absen keluar juga
 * dipindah ke H+1 bila jamnya lebih kecil/sama dengan jam masuk (artinya
 * dilakukan setelah tengah malam); absen sebelum tengah malam tetap di H.
 */
class TentukanWaktuShiftAction
{
    /**
     * Hasil parsing tanggal + jam. Laporan mengevaluasi ribuan baris dengan
     * kombinasi tanggal/jam yang berulang (mis. jam pulang shift yang sama).
     *
     * @var array<string, CarbonImmutable>
     */
    private array $waktuCache = [];

    public function melewatiHari(Presensi $presensi): bool
    {
        $masuk = $this->jamMasuk($presensi);
        $pulang = $this->jamPulang($presensi);

        return $masuk !== null && $pulang !== null && $pulang <= $masuk;
    }

    /**
     * Waktu jam masuk shift pada tanggal presensi.
     */
    public function masuk(Presensi $presensi, CarbonInterface $tanggal): ?CarbonImmutable
    {
        $jam = $this->jamMasuk($presensi);

        return $jam === null ? null : $this->waktu($tanggal, $jam);
    }

    /**
     * Waktu jam pulang shift pada tanggal presensi (H+1 untuk shift malam).
     */
    public function pulang(Presensi $presensi, CarbonInterface $tanggal): ?CarbonImmutable
    {
        $jam = $this->jamPulang($presensi);

        if ($jam === null) {
            return null;
        }

        $waktu = $this->waktu($tanggal, $jam);

        return $this->melewatiHari($presensi) ? $waktu->addDay() : $waktu;
    }

    /**
     * Waktu absen keluar, dipindah ke H+1 bila shift lintas hari dan absen
     * dilakukan setelah tengah malam.
     */
    public function keluar(Presensi $presensi, CarbonInterface $tanggal): ?CarbonImmutable
    {
        if ($presensi->jam_keluar === null) {
            return null;
        }

        $waktu = $this->waktu($tanggal, (string) $presensi->jam_keluar);
        $masuk = $this->jamMasuk($presensi);

        if ($this->melewatiHari($presensi) && $masuk !== null && (string) $presensi->jam_keluar <= $masuk) {
            return $waktu->addDay();
        }

        return $waktu;
    }

    public function jamMasuk(Presensi $presensi): ?string
    {
        $jam = $presensi->shift_jam_masuk ?? $presensi->jamKerja?->jam_masuk;

        return $jam === null || $jam === '' ? null : (string) $jam;
    }

    public function jamPulang(Presensi $presensi): ?string
    {
        $jam = $presensi->shift_jam_pulang ?? $presensi->jamKerja?->jam_pulang;

        return $jam === null || $jam === '' ? null : (string) $jam;
    }

    private function waktu(CarbonInterface $tanggal, string $jam): CarbonImmutable
    {
        $kunci = $tanggal->format('Y-m-d').' '.$jam;

        return $this->waktuCache[$kunci] ??= CarbonImmutable::parse(
            $kunci,
            (string) config('presensi.zona_waktu', 'Asia/Jakarta'),
        );
    }
}
