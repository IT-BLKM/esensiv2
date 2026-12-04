<?php

use App\Models\Pengaturan;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(fn () => $this->withoutVite());

it('redirects guests and pegawai away from the WFH settings route', function () {
    $this->put(route('admin.konfigurasi.wfh.update'), [])->assertRedirect(route('login'));

    $pegawai = User::factory()->create(['role' => 'pegawai']);

    $this->actingAs($pegawai)
        ->put(route('admin.konfigurasi.wfh.update'), [])
        ->assertRedirect('/dashboard');
});

it('saves the rolling settings and normalizes the reference date to Monday', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.wfh.update'), [
            'wfh_aktif' => '1',
            'wfh_minggu_acuan' => '2026-12-09',
            'wfh_kelompok_acuan' => 'B',
        ])
        ->assertRedirect(route('admin.konfigurasi.index'))
        ->assertSessionHas('success');

    expect(Pengaturan::nilai('wfh_aktif'))->toBe('1')
        ->and(Pengaturan::nilai('wfh_minggu_acuan'))->toBe('2026-12-07')
        ->and(Pengaturan::nilai('wfh_kelompok_acuan'))->toBe('B');
});

it('validates the rolling settings', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.wfh.update'), [
            'wfh_minggu_acuan' => 'bukan-tanggal',
            'wfh_kelompok_acuan' => 'C',
        ])
        ->assertSessionHasErrors(['wfh_minggu_acuan', 'wfh_kelompok_acuan']);
});

it('shows the current WFH group on the configuration page', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    Pengaturan::simpan('wfh_aktif', '1');
    Pengaturan::simpan('wfh_minggu_acuan', '2026-12-07');
    Pengaturan::simpan('wfh_kelompok_acuan', 'A');

    $this->actingAs($admin)
        ->get(route('admin.konfigurasi.index'))
        ->assertOk()
        ->assertSee('Rolling WFH kelompok A/B')
        ->assertSee('Simpan pengaturan WFH');
});
