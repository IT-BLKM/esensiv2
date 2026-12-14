<?php

namespace App\Actions\Wfh;

use App\Models\WfhJadwal;

/**
 * Tambahkan satu jadwal WFH per tanggal dari form admin.
 *
 * Kombinasi tanggal + kelompok unik; menyimpan ulang kombinasi yang sama
 * tidak membuat baris ganda.
 */
class SimpanJadwalWfhAction
{
    /**
     * @param  array{tanggal: string, kelompok: string}  $data
     */
    public function __invoke(array $data): WfhJadwal
    {
        return WfhJadwal::query()->firstOrCreate([
            'tanggal' => $data['tanggal'],
            'kelompok' => $data['kelompok'],
        ]);
    }
}
