<?php

use App\Models\Pegawai;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

test('manifest pwa memakai start url dan scope akar serta ikon yang tersedia', function () {
    $manifest = json_decode((string) file_get_contents(public_path('site.webmanifest')), true);

    expect($manifest)->toBeArray()
        ->and($manifest['start_url'])->toBe('/')
        ->and($manifest['scope'])->toBe('/')
        ->and($manifest['display'])->toBe('standalone');

    foreach ($manifest['icons'] as $ikon) {
        expect(file_exists(public_path(ltrim((string) $ikon['src'], '/'))))->toBeTrue();
    }
});

test('layout pegawai memuat meta pwa dan tombol pasang aplikasi', function () {
    $user = User::factory()->create(['role' => 'pegawai']);
    Pegawai::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('rel="manifest"', false)
        ->assertSee('name="theme-color"', false)
        ->assertSee('apple-mobile-web-app-capable', false)
        ->assertSee('data-pwa-install', false);
});

test('service worker punya handler fetch dan halaman offline tersedia', function () {
    $serviceWorker = (string) file_get_contents(public_path('sw.js'));

    expect($serviceWorker)->toContain("addEventListener('fetch'")
        ->and($serviceWorker)->toContain('offline.html')
        ->and(file_exists(public_path('offline.html')))->toBeTrue();
});
