<?php

use App\Models\LogAktivitas;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

it('menghapus log yang melewati masa simpan', function () {
    $lama = LogAktivitas::factory()->create();
    $lama->forceFill(['created_at' => now()->subDays(40)])->save();

    $baru = LogAktivitas::factory()->create();
    $baru->forceFill(['created_at' => now()->subDays(5)])->save();

    $this->artisan('log:bersihkan', ['--hari' => 30])->assertSuccessful();

    expect(LogAktivitas::query()->pluck('id')->all())->toBe([$baru->id]);
});

it('tidak menghapus apa pun ketika masa simpan nol', function () {
    LogAktivitas::factory()->create();

    $this->artisan('log:bersihkan', ['--hari' => 0])->assertSuccessful();

    expect(LogAktivitas::query()->count())->toBe(1);
});
