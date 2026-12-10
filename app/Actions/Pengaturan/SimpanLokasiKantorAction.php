<?php

namespace App\Actions\Pengaturan;

use App\Models\LokasiKantor;

/**
 * Tambah atau ubah satu titik kantor dari form admin.
 */
class SimpanLokasiKantorAction
{
    /**
     * @param  array{nama: string, latitude: string|float|int, longitude: string|float|int, radius: int|string}  $data
     */
    public function __invoke(array $data, ?LokasiKantor $lokasi = null): LokasiKantor
    {
        $nilai = [
            'nama' => trim($data['nama']),
            'latitude' => (string) $data['latitude'],
            'longitude' => (string) $data['longitude'],
            'radius' => (int) $data['radius'],
        ];

        if ($lokasi === null) {
            return LokasiKantor::query()->create($nilai);
        }

        $lokasi->update($nilai);

        return $lokasi->refresh();
    }
}
