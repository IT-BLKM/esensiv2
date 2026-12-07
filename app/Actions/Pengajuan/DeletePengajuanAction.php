<?php

namespace App\Actions\Pengajuan;

use App\Models\Pengajuan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeletePengajuanAction
{
    /**
     * Hapus pengajuan hanya setelah policy memeriksa kepemilikan.
     *
     * Baris dikunci dan statusnya dibaca ulang di dalam transaksi: model yang
     * sudah basi (misalnya dimuat saat masih pending lalu disetujui request
     * lain) tidak boleh lolos policy dan menghapus pengajuan yang sudah
     * diputuskan.
     */
    public function __invoke(User $user, Pengajuan $pengajuan): bool
    {
        return DB::transaction(function () use ($user, $pengajuan): bool {
            $terkunci = Pengajuan::query()
                ->whereKey($pengajuan->id)
                ->lockForUpdate()
                ->first();

            if ($terkunci === null) {
                return false;
            }

            Gate::forUser($user)->authorize('delete', $terkunci);

            return (bool) $terkunci->delete();
        });
    }
}
