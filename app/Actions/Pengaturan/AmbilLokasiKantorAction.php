<?php

namespace App\Actions\Pengaturan;

use App\Models\LokasiKantor;
use Illuminate\Support\Collection;

/**
 * Ambil semua titik kantor yang boleh dipakai absen.
 *
 * Bila tabel belum berisi apa pun (mis. instalasi baru sebelum migration),
 * dipakai satu lokasi sementara dari config agar validasi radius tidak
 * mendadak menolak semua absen.
 */
class AmbilLokasiKantorAction
{
    /**
     * @return Collection<int, LokasiKantor>
     */
    public function __invoke(): Collection
    {
        $lokasi = LokasiKantor::query()->orderBy('id')->get();

        if ($lokasi->isNotEmpty()) {
            return $lokasi;
        }

        return collect([new LokasiKantor([
            'nama' => 'Kantor (config)',
            'latitude' => (string) config('presensi.latitude'),
            'longitude' => (string) config('presensi.longitude'),
            'radius' => (int) config('presensi.radius'),
        ])]);
    }
}
