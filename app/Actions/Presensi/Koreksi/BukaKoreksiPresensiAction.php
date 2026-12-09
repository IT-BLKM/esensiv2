<?php

namespace App\Actions\Presensi\Koreksi;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Buka area koreksi presensi dengan memverifikasi password akun admin.
 *
 * Password login sengaja diminta ulang (sudo mode): sesi admin yang tertinggal
 * di komputer bersama tidak cukup untuk membuka fitur yang bisa mengubah dan
 * menghapus presensi.
 */
class BukaKoreksiPresensiAction
{
    /**
     * @return int timestamp kapan kunci otomatis kedaluwarsa
     *
     * @throws ValidationException bila password salah
     */
    public function __invoke(User $admin, string $password): int
    {
        if (! Hash::check($password, (string) $admin->password)) {
            throw ValidationException::withMessages([
                'password' => 'Password akun admin salah.',
            ]);
        }

        return now()
            ->addMinutes((int) config('presensi.koreksi_menit', 20))
            ->getTimestamp();
    }
}
