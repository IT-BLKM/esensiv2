<?php

use App\Actions\Log\MasukanAmanAction;
use Illuminate\Http\UploadedFile;

it('menyimpan metadata berkas dan menyamarkan nilai rahasia', function () {
    $hasil = (new MasukanAmanAction)([
        'foto' => UploadedFile::fake()->image('absen.jpg'),
        'catatan' => 'halo',
        'password' => 'rahasia',
        'panjang' => str_repeat('x', 700),
        'bersarang' => ['token' => 'abc', 'nilai' => 1],
    ]);

    expect($hasil['foto'])->toHaveKeys(['nama', 'ukuran', 'tipe'])
        ->and($hasil['foto']['nama'])->toBe('absen.jpg')
        ->and($hasil['catatan'])->toBe('halo')
        ->and($hasil['password'])->toBe('[disembunyikan]')
        ->and($hasil['panjang'])->toEndWith('[dipotong]')
        ->and($hasil['bersarang']['token'])->toBe('[disembunyikan]')
        ->and($hasil['bersarang']['nilai'])->toBe(1);
});
