<?php

use App\Models\Pegawai;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

/*
 * /admin/dashboard kini melewatinya layout yang ber-@vite. withoutVite()
 * membuat test tidak bergantung pada public/build — sama seperti LoginTest
 * dan LayoutTest (lihat issue #3).
 */
beforeEach(fn () => $this->withoutVite());

it('redirects guests to the login page', function (string $path) {
    $this->get($path)->assertRedirect('/login');
})->with([
    'dashboard pegawai' => '/dashboard',
    'dashboard admin' => '/admin/dashboard',
]);

it('allows an admin on the admin dashboard', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)->get('/admin/dashboard')
        ->assertOk()
        ->assertSee('Dashboard admin');
});

it('allows a pegawai on the pegawai dashboard', function () {
    $pegawai = User::factory()->create(['role' => 'pegawai']);

    $this->actingAs($pegawai)->get('/dashboard')
        ->assertOk()
        ->assertSee('Dashboard pegawai');
});

it('redirects a pegawai away from the admin dashboard with a warning', function () {
    $pegawai = User::factory()->create(['role' => 'pegawai']);

    $this->actingAs($pegawai)->get('/admin/dashboard')
        ->assertRedirect('/dashboard')
        ->assertSessionHas('warning', 'Halaman ini hanya untuk akun admin atau ketua.');
});

it('redirects an admin away from the pegawai dashboard with a warning', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)->get('/dashboard')
        ->assertRedirect('/admin/dashboard')
        ->assertSessionHas('warning', 'Halaman ini hanya untuk akun pegawai atau ketua.');
});

it('allows a ketua on the shared approval dashboard', function () {
    $ketua = User::factory()->ketua()->create();
    Pegawai::factory()->create(['user_id' => $ketua->id]);

    $this->actingAs($ketua)->get('/admin/dashboard')
        ->assertOk()
        ->assertSee('Dashboard Ketua');
});

it('allows a ketua on the pegawai dashboard', function () {
    $ketua = User::factory()->ketua()->create();

    $this->actingAs($ketua)->get('/dashboard')
        ->assertOk()
        ->assertSee('Dashboard pegawai');
});

it('redirects a ketua away from admin-only routes with a warning', function () {
    $ketua = User::factory()->ketua()->create();

    $this->actingAs($ketua)->get('/admin/pegawai')
        ->assertRedirect('/admin/dashboard')
        ->assertSessionHas('warning', 'Halaman ini hanya untuk akun admin.');
});
