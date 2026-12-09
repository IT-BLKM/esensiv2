<?php

namespace App\Http\Requests;

use App\Models\Presensi;
use Illuminate\Validation\Rules\Unique;

/**
 * Validasi ubah presensi manual. Aturan sama dengan tambah, kecuali baris
 * yang sedang diedit tidak dianggap duplikat.
 */
class UpdatePresensiKoreksiRequest extends StorePresensiKoreksiRequest
{
    protected function aturanUnik(): Unique
    {
        $presensi = $this->route('presensi');

        return parent::aturanUnik()
            ->ignore($presensi instanceof Presensi ? $presensi->id : null);
    }
}
