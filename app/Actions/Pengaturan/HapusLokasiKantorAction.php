<?php

namespace App\Actions\Pengaturan;

use App\Models\LokasiKantor;

/**
 * Hapus satu titik kantor; lokasi terakhir tidak boleh dihapus agar absen
 * tidak kehilangan semua acuan radius.
 */
class HapusLokasiKantorAction
{
    public function __invoke(LokasiKantor $lokasi): bool
    {
        if (LokasiKantor::query()->count() <= 1) {
            return false;
        }

        return (bool) $lokasi->delete();
    }
}
