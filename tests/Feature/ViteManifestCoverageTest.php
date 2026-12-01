<?php

/*
 * Setiap target @vite di view wajib terdaftar di input vite.config.js.
 *
 * Tanpa ini, entry yang terlewat tidak ikut dibangun → di produksi Laravel
 * melempar "Vite manifest not found" (HTTP 500) hanya di halaman tersebut.
 * Test feature memakai withoutVite() sehingga bug ini lolos dari suite biasa.
 */

it('lists every @vite target from blade views in vite.config.js', function () {
    $konfigurasi = (string) file_get_contents(base_path('vite.config.js'));
    $target = [];

    $semua = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(resource_path('views'), FilesystemIterator::SKIP_DOTS),
    );

    foreach ($semua as $berkas) {
        if (! $berkas->isFile() || ! str_ends_with($berkas->getFilename(), '.blade.php')) {
            continue;
        }

        $isi = (string) file_get_contents($berkas->getPathname());

        preg_match_all('/@vite\(([^)]*)\)/', $isi, $panggilan);

        foreach ($panggilan[1] as $argumen) {
            preg_match_all('/[\'"]([^\'"]+)[\'"]/', $argumen, $jalur);

            foreach ($jalur[1] as $path) {
                $target[] = $path;
            }
        }
    }

    $target = array_values(array_unique($target));

    expect($target)->not->toBeEmpty();

    $hilang = array_values(array_filter(
        $target,
        fn (string $berkas): bool => ! str_contains($konfigurasi, $berkas),
    ));

    expect($hilang)->toBe([]);
});

it('bundles monitoring.js in the vite manifest after build', function () {
    $manifestPath = public_path('build/manifest.json');

    if (! is_file($manifestPath)) {
        test()->markTestSkipped('public/build/manifest.json belum ada; jalankan npm run build.');
    }

    $manifest = json_decode((string) file_get_contents($manifestPath), true);

    expect($manifest)->toBeArray()->toHaveKey('resources/js/monitoring.js');
});
