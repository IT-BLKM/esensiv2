<?php

namespace App\Policies;

use App\Models\LogAktivitas;
use App\Models\User;

/**
 * Log aktivitas memuat IP, perangkat, dan data masukan pengguna lain,
 * jadi hanya admin yang boleh membukanya.
 */
class LogAktivitasPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === 'admin';
    }

    public function view(User $user, LogAktivitas $log): bool
    {
        return $user->role === 'admin';
    }
}
