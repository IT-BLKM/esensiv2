<?php

namespace App\Actions\Wfh;

use App\Models\Pegawai;
use Illuminate\Support\Facades\DB;

/**
 * Tugaskan kelompok WFH untuk banyak pegawai sekaligus (#187).
 *
 * Dipanggil dari halaman Konfigurasi agar admin tidak perlu membuka halaman
 * edit pegawai satu per satu. Nilai 'AB' menempatkan pegawai di kedua
 * kelompok (selalu WFH), sedangkan '' mengosongkan keduanya.
 */
class TugaskanKelompokWfhMassalAction
{
    /**
     * @param  array<int, int|string>  $pegawaiIds
     * @param  string  $kelompok  'A', 'B', 'AB', atau '' (kosongkan)
     * @return int jumlah pegawai yang diperbarui
     */
    public function __invoke(array $pegawaiIds, string $kelompok): int
    {
        $nilai = match ($kelompok) {
            'A', 'B' => ['kelompok' => $kelompok, 'kelompok_kedua' => null],
            'AB' => ['kelompok' => 'A', 'kelompok_kedua' => 'B'],
            default => ['kelompok' => null, 'kelompok_kedua' => null],
        };

        return DB::transaction(
            fn (): int => (int) Pegawai::query()
                ->whereIn('id', $pegawaiIds)
                ->update($nilai)
        );
    }
}
