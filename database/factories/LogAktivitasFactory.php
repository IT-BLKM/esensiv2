<?php

namespace Database\Factories;

use App\Models\LogAktivitas;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LogAktivitas>
 */
class LogAktivitasFactory extends Factory
{
    protected $model = LogAktivitas::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_user' => User::factory()->admin(),
            'nama_akun' => fake()->name(),
            'role_akun' => 'admin',
            'modul' => fake()->randomElement(['Pegawai', 'Presensi', 'Konfigurasi']),
            'aksi' => fake()->randomElement(['lihat', 'tambah', 'ubah']),
            'deskripsi' => fake()->sentence(4),
            'metode' => fake()->randomElement(['GET', 'POST', 'PUT']),
            'rute' => 'admin.pegawai.index',
            'url' => 'http://localhost/admin/pegawai',
            'ip' => fake()->ipv4(),
            'user_agent' => 'Mozilla/5.0 (X11; Linux x86_64) Gecko/20100101 Firefox/128.0',
            'perangkat' => 'Desktop',
            'sistem_operasi' => 'Linux',
            'peramban' => 'Firefox',
            'status_http' => 200,
            'properti' => null,
        ];
    }
}
