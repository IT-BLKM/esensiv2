<?php

namespace App\Actions\Keamanan;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cabut sesi pengguna setelah password diganti/direset.
 *
 * - Sesi di tabel `sessions` (driver database) dihapus; sesi yang sedang
 *   dipakai admin/pegawai bisa dikecualikan.
 * - `remember_token` selalu dirotasi agar cookie remember-me lama tidak
 *   bisa masuk lagi, apa pun driver sesinya.
 */
class CabutSesiPenggunaAction
{
    public function __invoke(User $user, ?string $kecualiSesi = null): void
    {
        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->when(
                    $kecualiSesi !== null,
                    fn ($query) => $query->where('id', '!=', $kecualiSesi),
                )
                ->delete();
        }

        $user->forceFill(['remember_token' => Str::random(60)])->save();
    }
}
