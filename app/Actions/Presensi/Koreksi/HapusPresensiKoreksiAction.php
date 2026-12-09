<?php

namespace App\Actions\Presensi\Koreksi;

use App\Models\Presensi;
use App\Models\PresensiKoreksiLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Hapus presensi manual dengan tetap menyimpan jejak auditnya.
 */
class HapusPresensiKoreksiAction
{
    public function __invoke(User $admin, Presensi $presensi): void
    {
        DB::transaction(function () use ($admin, $presensi): void {
            PresensiKoreksiLog::query()->create([
                'id_admin' => $admin->id,
                'admin_nama' => $admin->nama,
                'id_presensi' => $presensi->id,
                'aksi' => PresensiKoreksiLog::AKSI_HAPUS,
                'data_lama' => $presensi->only(PresensiKoreksiLog::KOLOM_AUDIT),
                'data_baru' => null,
            ]);

            $presensi->delete();
        });
    }
}
