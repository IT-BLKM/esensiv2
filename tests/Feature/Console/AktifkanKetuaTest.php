<?php

use App\Models\Pegawai;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('promotes a pegawai-linked account to ketua', function () {
    $user = User::factory()->create(['role' => 'pegawai']);
    Pegawai::factory()->create(['user_id' => $user->id]);

    $this->artisan('ketua:aktifkan', ['email' => $user->email])->assertSuccessful();

    expect($user->fresh()->role)->toBe('ketua');
});

it('keeps an already promoted account as ketua', function () {
    $user = User::factory()->ketua()->create();
    Pegawai::factory()->create(['user_id' => $user->id]);

    $this->artisan('ketua:aktifkan', ['email' => $user->email])->assertSuccessful();

    expect($user->fresh()->role)->toBe('ketua');
});

it('rejects an account without a pegawai record', function () {
    $user = User::factory()->create(['role' => 'pegawai']);

    $this->artisan('ketua:aktifkan', ['email' => $user->email])->assertFailed();

    expect($user->fresh()->role)->toBe('pegawai');
});

it('rejects an admin account', function () {
    $admin = User::factory()->admin()->create();

    $this->artisan('ketua:aktifkan', ['email' => $admin->email])->assertFailed();

    expect($admin->fresh()->role)->toBe('admin');
});

it('rejects an unknown email', function () {
    $this->artisan('ketua:aktifkan', ['email' => 'tidak-ada@example.test'])->assertFailed();
});

it('rejects an invalid email', function () {
    $this->artisan('ketua:aktifkan', ['email' => 'bukan-email'])->assertFailed();
});
