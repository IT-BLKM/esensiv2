<?php

use App\Models\LokasiKantor;
use App\Models\Pegawai;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(fn () => $this->withoutVite());

/**
 * Nomor issue yang diuji di sini: #30 (info lokasi) dan #137 (admin dapat
 * mengubah koordinat/radius).
 */
function adminInfoLokasi(): User
{
    return User::factory()->create(['role' => 'admin']);
}

it('shows the office location and radius as editable fields', function () {
    $lokasi = LokasiKantor::query()->firstOrFail();

    $this->actingAs(adminInfoLokasi())->get(route('admin.konfigurasi.index'))
        ->assertOk()
        ->assertSee('Lokasi & radius absen')
        ->assertSee('Lintang')
        ->assertSee((string) $lokasi->latitude)
        ->assertSee('Bujur')
        ->assertSee((string) $lokasi->longitude)
        ->assertSee('Radius (m)')
        ->assertSee('value="'.$lokasi->radius.'"', false)
        ->assertSee('Simpan')
        ->assertSee('Peta');
});

it('links the coordinates to a map without hardcoding a url literal', function () {
    $lokasi = LokasiKantor::query()->firstOrFail();
    $titik = urlencode($lokasi->latitude.','.$lokasi->longitude);

    $this->actingAs(adminInfoLokasi())->get(route('admin.konfigurasi.index'))
        ->assertOk()
        ->assertSee('https://www.google.com/maps/search/?api=1&amp;query='.$titik, false)
        ->assertSee('rel="noopener noreferrer"', false);
});

it('lets an admin save the office coordinates and radius', function () {
    $lokasi = LokasiKantor::query()->firstOrFail();

    $this->actingAs(adminInfoLokasi())
        ->put(route('admin.konfigurasi.lokasi.update', $lokasi), [
            'nama' => 'Kantor Pusat',
            'latitude' => '-3.0123456',
            'longitude' => '104.7123456',
            'radius' => 2500,
        ])
        ->assertRedirect(route('admin.konfigurasi.index'))
        ->assertSessionHas('success', 'Lokasi dan radius kantor berhasil disimpan.');

    $lokasi->refresh();

    expect($lokasi->nama)->toBe('Kantor Pusat')
        ->and($lokasi->latitude)->toBe('-3.0123456')
        ->and($lokasi->longitude)->toBe('104.7123456')
        ->and($lokasi->radius)->toBe(2500);
});

it('adds and removes office locations', function () {
    $admin = adminInfoLokasi();

    $this->actingAs($admin)
        ->post(route('admin.konfigurasi.lokasi.store'), [
            'nama' => 'Kantor Cabang',
            'latitude' => '-3.2',
            'longitude' => '104.8',
            'radius' => 500,
        ])
        ->assertRedirect(route('admin.konfigurasi.index'))
        ->assertSessionHas('success');

    $baru = LokasiKantor::query()->where('nama', 'Kantor Cabang')->sole();

    $this->actingAs($admin)
        ->delete(route('admin.konfigurasi.lokasi.destroy', $baru))
        ->assertRedirect(route('admin.konfigurasi.index'))
        ->assertSessionHas('success');

    expect(LokasiKantor::query()->whereKey($baru->id)->exists())->toBeFalse();
});

it('refuses to delete the last office location', function () {
    $lokasi = LokasiKantor::query()->sole();

    $this->actingAs(adminInfoLokasi())
        ->delete(route('admin.konfigurasi.lokasi.destroy', $lokasi))
        ->assertSessionHas('error');

    expect(LokasiKantor::query()->count())->toBe(1);
});

it('uses the saved location on the presensi page', function () {
    $lokasi = LokasiKantor::query()->firstOrFail();
    $lokasi->update(['latitude' => '-3.1', 'longitude' => '104.7', 'radius' => 75]);

    $user = User::factory()->create(['role' => 'pegawai']);
    Pegawai::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)->get(route('presensi.index'))
        ->assertOk()
        ->assertSee('data-kantor=', false)
        ->assertSee('"latitude":-3.1')
        ->assertSee('"longitude":104.7')
        ->assertSee('"radius":75');
});

it('rejects invalid office location input', function (array $data, string $field, string $message) {
    $lokasi = LokasiKantor::query()->firstOrFail();

    $this->actingAs(adminInfoLokasi())
        ->put(route('admin.konfigurasi.lokasi.update', $lokasi), $data)
        ->assertSessionHasErrors([$field => $message]);

    expect(LokasiKantor::query()->count())->toBe(1);
})->with([
    'lintang di luar rentang' => [
        ['nama' => 'Kantor Uji', 'latitude' => '-91', 'longitude' => '104.7', 'radius' => 2500],
        'latitude',
        'Lintang kantor harus berada di antara -90 dan 90.',
    ],
    'bujur di luar rentang' => [
        ['nama' => 'Kantor Uji', 'latitude' => '-3.0', 'longitude' => '181', 'radius' => 2500],
        'longitude',
        'Bujur kantor harus berada di antara -180 dan 180.',
    ],
    'radius nol' => [
        ['nama' => 'Kantor Uji', 'latitude' => '-3.0', 'longitude' => '104.7', 'radius' => 0],
        'radius',
        'Radius absen minimal 1 meter.',
    ],
    'radius bukan angka bulat' => [
        ['nama' => 'Kantor Uji', 'latitude' => '-3.0', 'longitude' => '104.7', 'radius' => '12.5'],
        'radius',
        'Radius absen harus berupa angka bulat.',
    ],
]);

it('forbids guests and pegawai from changing the office location', function () {
    $lokasi = LokasiKantor::query()->firstOrFail();
    $data = ['nama' => 'Kantor Uji', 'latitude' => '-3.0', 'longitude' => '104.7', 'radius' => 2500];

    $this->put(route('admin.konfigurasi.lokasi.update', $lokasi), $data)
        ->assertRedirect(route('login'));

    $pegawai = User::factory()->create(['role' => 'pegawai']);

    $this->actingAs($pegawai)
        ->put(route('admin.konfigurasi.lokasi.update', $lokasi), $data)
        ->assertRedirect('/dashboard');

    expect(LokasiKantor::query()->count())->toBe(1);
});
