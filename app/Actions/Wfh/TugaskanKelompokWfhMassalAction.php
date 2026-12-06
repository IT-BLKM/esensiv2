<?php

namespace App\Actions\Wfh;

use App\Models\Pegawai;
use Illuminate\Support\Facades\DB;

/**
 * Tugaskan kelompok WFH untuk banyak pegawai sekaligus (#187).
 *
 * Dipanggil dari halaman Konfigurasi agar admin tidak perlu membuka halaman
 * edit pegawai satu per satu. Nilai kelompok kosong ('') mengosongkan
 * kelompok pegawai — berguna saat pembagian kelompok ingin diulang dari awal.
 */
class TugaskanKelompokWfhMassalAction
{
    /**
     * @param  array<int, int|string>  $pegawaiIds
     * @param  string  $kelompok  'A', 'B', atau '' (kosongkan)
     * @return int jumlah pegawai yang diperbarui
     */
    public function __invoke(array $pegawaiIds, string $kelompok): int
    {
        return DB::transaction(
            fn (): int => (int) Pegawai::query()
                ->whereIn('id', $pegawaiIds)
                ->update(['kelompok' => $kelompok === '' ? null : $kelompok])
        );
    }
}
