<?php

namespace App\Console\Commands;

use App\Models\Pegawai;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ketua:aktifkan {email}')]
#[Description('Jadikan akun pegawai sebagai Ketua yang berhak menyetujui/menolak pengajuan')]
class AktifkanKetua extends Command
{
    /**
     * Role ketua (#177) selalu tertaut ke data pegawai — syarat wajib
     * supaya Ketua punya identitas kehadiran dan hak decide di policy.
     */
    public function handle(): int
    {
        $email = (string) $this->argument('email');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Email tidak valid.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error('Akun dengan email tersebut tidak ditemukan.');

            return self::FAILURE;
        }

        if ($user->role === 'admin') {
            $this->error('Akun admin tidak bisa diubah menjadi ketua. Buat akun pegawai lain.');

            return self::FAILURE;
        }

        if (! Pegawai::query()->where('user_id', $user->id)->exists()) {
            $this->error('Akun harus tertaut ke data pegawai dulu sebelum menjadi ketua.');

            return self::FAILURE;
        }

        if ($user->role === 'ketua') {
            $this->info('Akun sudah berrole ketua: '.$email);

            return self::SUCCESS;
        }

        $user->update(['role' => 'ketua']);

        $this->info('Akun ketua aktif: '.$email);

        return self::SUCCESS;
    }
}
