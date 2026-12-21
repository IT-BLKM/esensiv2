<?php

use App\Models\LogAktivitas;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Gate;

uses(LazilyRefreshDatabase::class);

it('hanya mengizinkan admin membaca log aktivitas', function () {
    $log = LogAktivitas::factory()->create();

    $admin = User::factory()->admin()->create();
    $pegawai = User::factory()->pegawai()->create();
    $ketua = User::factory()->ketua()->create();

    expect(Gate::forUser($admin)->allows('viewAny', LogAktivitas::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('view', $log))->toBeTrue()
        ->and(Gate::forUser($pegawai)->denies('viewAny', LogAktivitas::class))->toBeTrue()
        ->and(Gate::forUser($pegawai)->denies('view', $log))->toBeTrue()
        ->and(Gate::forUser($ketua)->denies('viewAny', LogAktivitas::class))->toBeTrue()
        ->and(Gate::forUser($ketua)->denies('view', $log))->toBeTrue();
});
