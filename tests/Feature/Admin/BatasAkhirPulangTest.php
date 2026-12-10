<?php

use App\Models\Pengaturan;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(fn () => $this->withoutVite());

function adminBatasPulang(): User
{
    return User::factory()->admin()->create();
}

it('shows the last checkout limit on the configuration page', function () {
    Pengaturan::simpan('batas_akhir_pulang', '21:00');

    $this->actingAs(adminBatasPulang())->get(route('admin.konfigurasi.index'))
        ->assertOk()
        ->assertSee('Batas jam terakhir absen pulang')
        ->assertSee('value="21:00"', false);
});

it('lets an admin save and clear the last checkout limit', function () {
    $admin = adminBatasPulang();

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.batas-akhir-pulang.update'), ['batas_akhir_pulang' => '21:00'])
        ->assertRedirect(route('admin.konfigurasi.index'))
        ->assertSessionHas('success');

    expect(Pengaturan::nilai('batas_akhir_pulang'))->toBe('21:00');

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.batas-akhir-pulang.update'), ['batas_akhir_pulang' => ''])
        ->assertRedirect(route('admin.konfigurasi.index'))
        ->assertSessionHas('success');

    expect(Pengaturan::nilai('batas_akhir_pulang'))->toBe('');
});

it('rejects an invalid last checkout limit', function () {
    $this->actingAs(adminBatasPulang())
        ->put(route('admin.konfigurasi.batas-akhir-pulang.update'), ['batas_akhir_pulang' => '25:00'])
        ->assertSessionHasErrors('batas_akhir_pulang');

    expect(Pengaturan::nilai('batas_akhir_pulang'))->toBeNull();
});

it('forbids guests and pegawai from changing the last checkout limit', function () {
    $this->put(route('admin.konfigurasi.batas-akhir-pulang.update'), ['batas_akhir_pulang' => '21:00'])
        ->assertRedirect(route('login'));

    $this->actingAs(User::factory()->pegawai()->create())
        ->put(route('admin.konfigurasi.batas-akhir-pulang.update'), ['batas_akhir_pulang' => '21:00'])
        ->assertRedirect('/dashboard');

    expect(Pengaturan::nilai('batas_akhir_pulang'))->toBeNull();
});
