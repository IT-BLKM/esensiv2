<?php

use App\Models\LogAktivitas;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(fn () => $this->withoutVite());

it('mencatat kunjungan halaman admin beserta akun dan perangkat', function () {
    $admin = User::factory()->admin()->create(['nama' => 'Admin Log']);
    $agen = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0';

    $this->actingAs($admin)
        ->withHeader('User-Agent', $agen)
        ->get(route('admin.dashboard'))
        ->assertOk();

    $log = LogAktivitas::query()->sole();

    expect($log->id_user)->toBe($admin->id)
        ->and($log->nama_akun)->toBe('Admin Log')
        ->and($log->role_akun)->toBe('admin')
        ->and($log->modul)->toBe('Dashboard')
        ->and($log->aksi)->toBe('lihat')
        ->and($log->deskripsi)->toBe('Membuka halaman Dashboard')
        ->and($log->metode)->toBe('GET')
        ->and($log->rute)->toBe('admin.dashboard')
        ->and($log->status_http)->toBe(200)
        ->and($log->ip)->toBe('127.0.0.1')
        ->and($log->perangkat)->toBe('Desktop')
        ->and($log->sistem_operasi)->toBe('Windows')
        ->and($log->peramban)->toBe('Microsoft Edge')
        ->and($log->properti)->toBeNull();
});

it('menyimpan waktu UTC yang ditampilkan sebagai WIB', function () {
    $this->travelTo('2026-12-21 01:30:00');

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();

    $log = LogAktivitas::query()->sole();

    expect($log->created_at->toDateTimeString())->toBe('2026-12-21 01:30:00')
        ->and($log->created_at->timezone('Asia/Jakarta')->format('H:i'))->toBe('08:30');
});

it('mencatat login berhasil dengan akun yang masuk', function () {
    $admin = User::factory()->admin()->create(['nama' => 'Admin Masuk']);

    $this->post(route('login.store'), [
        'identitas' => $admin->email,
        'password' => 'password',
    ])->assertRedirect('/admin/dashboard');

    $log = LogAktivitas::query()->sole();

    expect($log->aksi)->toBe('login')
        ->and($log->modul)->toBe('Autentikasi')
        ->and($log->id_user)->toBe($admin->id)
        ->and($log->nama_akun)->toBe('Admin Masuk')
        ->and($log->properti['password'])->toBe('[disembunyikan]');
});

it('mencatat login gagal tanpa menyimpan password', function () {
    $admin = User::factory()->admin()->create();

    $this->post(route('login.store'), [
        'identitas' => $admin->email,
        'password' => 'password-salah',
    ])->assertSessionHasErrors('identitas');

    $log = LogAktivitas::query()->sole();

    expect($log->aksi)->toBe('login_gagal')
        ->and($log->id_user)->toBeNull()
        ->and($log->nama_akun)->toBeNull()
        ->and($log->status_http)->toBe(302)
        ->and($log->properti['identitas'])->toBe($admin->email)
        ->and($log->properti['password'])->toBe('[disembunyikan]')
        ->and(json_encode($log->properti))->not->toContain('password-salah');
});

it('mencatat logout memakai akun sebelum sesi dihapus', function () {
    $admin = User::factory()->admin()->create(['nama' => 'Admin Keluar']);

    $this->actingAs($admin)->post(route('logout'))->assertRedirect(route('login'));

    $log = LogAktivitas::query()->sole();

    expect($log->aksi)->toBe('logout')
        ->and($log->id_user)->toBe($admin->id)
        ->and($log->nama_akun)->toBe('Admin Keluar');
});

it('menyamarkan password pada perubahan akun', function () {
    $user = User::factory()->pegawai()->create();

    $this->actingAs($user)->post(route('password.update'), [
        'current_password' => 'password',
        'password' => 'password-baru-keren',
        'password_confirmation' => 'password-baru-keren',
    ])->assertRedirect(route('password.edit'));

    $log = LogAktivitas::query()->sole();

    expect($log->aksi)->toBe('ubah_password')
        ->and($log->properti['current_password'])->toBe('[disembunyikan]')
        ->and($log->properti['password'])->toBe('[disembunyikan]')
        ->and($log->properti['password_confirmation'])->toBe('[disembunyikan]')
        ->and(json_encode($log->properti))->not->toContain('password-baru-keren');
});

it('tidak mencatat tamu yang hanya membuka halaman login', function () {
    $this->get(route('login'))->assertOk();

    expect(LogAktivitas::query()->count())->toBe(0);
});
