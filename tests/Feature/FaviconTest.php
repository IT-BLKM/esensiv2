<?php

use Illuminate\Support\Facades\File;

/*
 * Aset favicon dari paket favicon_io (issue #152) + tag <link> di layout.
 * public/favicon.ico dulu 0 byte sehingga tab browser kosong.
 */

it('ships every favicon asset from favicon_io in public', function () {
    $berkas = [
        'favicon.ico',
        'favicon-16x16.png',
        'favicon-32x32.png',
        'apple-touch-icon.png',
        'android-chrome-192x192.png',
        'android-chrome-512x512.png',
        'site.webmanifest',
    ];

    foreach ($berkas as $nama) {
        $path = public_path($nama);

        expect(is_file($path))->toBeTrue("public/{$nama} tidak ada");
        expect(filesize($path))->toBeGreaterThan(0, "public/{$nama} kosong");
    }
});

it('points site.webmanifest at the android chrome icons', function () {
    $manifest = json_decode(
        (string) file_get_contents(public_path('site.webmanifest')),
        true,
    );

    expect($manifest)
        ->toBeArray()
        ->toHaveKey('name')
        ->toHaveKey('icons');

    $src = array_column($manifest['icons'], 'src');

    expect($src)
        ->toContain('/android-chrome-192x192.png')
        ->toContain('/android-chrome-512x512.png');
});

it('links the favicon from every standalone head and both layouts', function () {
    $halaman = [
        'components/layouts/admin.blade.php',
        'components/layouts/pegawai.blade.php',
        'auth/login.blade.php',
        'auth/password/edit.blade.php',
        'welcome.blade.php',
        'dev/komponen.blade.php',
    ];

    $wajibLangsung = [
        "asset('favicon.ico')",
        "asset('favicon-32x32.png')",
    ];

    // Boleh ditulis langsung atau lewat komponen bersama x-pwa-head.
    $wajibPwa = [
        "asset('apple-touch-icon.png')",
        "asset('site.webmanifest')",
    ];

    $hilang = [];

    foreach ($halaman as $view) {
        $isi = File::get(resource_path('views/'.$view));

        foreach ($wajibLangsung as $cari) {
            if (! str_contains($isi, $cari)) {
                $hilang[] = "{$view} tidak merujuk {$cari}";
            }
        }

        if (str_contains($isi, '<x-pwa-head')) {
            continue;
        }

        foreach ($wajibPwa as $cari) {
            if (! str_contains($isi, $cari)) {
                $hilang[] = "{$view} tidak merujuk {$cari}";
            }
        }
    }

    $komponen = File::get(resource_path('views/components/pwa-head.blade.php'));

    foreach ($wajibPwa as $cari) {
        if (! str_contains($komponen, $cari)) {
            $hilang[] = "components/pwa-head.blade.php tidak merujuk {$cari}";
        }
    }

    expect($hilang)->toBe([]);
});
