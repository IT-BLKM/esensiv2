<?php

use App\Actions\Log\DeteksiPerangkatAction;

it('mendeteksi perangkat dari user agent', function (string $agen, string $perangkat, string $sistemOperasi, string $peramban) {
    $hasil = (new DeteksiPerangkatAction)($agen);

    expect($hasil)->toBe([
        'perangkat' => $perangkat,
        'sistem_operasi' => $sistemOperasi,
        'peramban' => $peramban,
    ]);
})->with([
    'chrome android' => [
        'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36',
        'Ponsel', 'Android', 'Chrome',
    ],
    'safari iphone' => [
        'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1',
        'Ponsel', 'iOS', 'Safari',
    ],
    'ipad' => [
        'Mozilla/5.0 (iPad; CPU OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1',
        'Tablet', 'iOS', 'Safari',
    ],
    'edge windows' => [
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0',
        'Desktop', 'Windows', 'Microsoft Edge',
    ],
    'firefox ubuntu' => [
        'Mozilla/5.0 (X11; Ubuntu; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0',
        'Desktop', 'Ubuntu', 'Firefox',
    ],
    'samsung tablet' => [
        'Mozilla/5.0 (Linux; Android 13; SM-X700) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/27.0 Chrome/125.0.0.0 Safari/537.36',
        'Tablet', 'Android', 'Samsung Internet',
    ],
    'bot' => ['curl/8.5.0', 'Bot', 'Lainnya', 'Lainnya'],
    'kosong' => ['', 'Tidak diketahui', 'Tidak diketahui', 'Tidak diketahui'],
]);
