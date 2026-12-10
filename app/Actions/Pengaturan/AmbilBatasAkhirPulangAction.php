<?php

namespace App\Actions\Pengaturan;

use App\Models\Pengaturan;

/**
 * Baca batas jam terakhir absen pulang (HH:MM) yang diatur admin.
 *
 * Nilai disimpan di tabel `pengaturan`; bila belum pernah disimpan, config
 * `presensi.batas_akhir_pulang` dipakai sebagai fallback. Nilai kosong atau
 * tidak valid berarti tidak ada batas tambahan, sehingga aturan bawaan
 * (target pulang + 60 menit) tetap berlaku.
 */
class AmbilBatasAkhirPulangAction
{
    public const KUNCI = 'batas_akhir_pulang';

    /**
     * Cache per instance: dipanggil ribuan kali saat menghitung laporan,
     * cukup satu query untuk satu proses.
     */
    private ?string $nilai = null;

    private bool $sudahDibaca = false;

    public function __invoke(): ?string
    {
        if (! $this->sudahDibaca) {
            $nilai = trim((string) Pengaturan::nilai(
                self::KUNCI,
                (string) config('presensi.batas_akhir_pulang', ''),
            ));

            $this->nilai = preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $nilai) === 1
                ? $nilai
                : null;
            $this->sudahDibaca = true;
        }

        return $this->nilai;
    }
}
