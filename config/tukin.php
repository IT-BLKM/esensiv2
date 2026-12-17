<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cache Halaman TUKIN Admin
    |--------------------------------------------------------------------------
    |
    | Lama (detik) hasil rekap TUKIN seluruh pegawai dan tren tahunan disimpan
    | sebelum dihitung ulang. Perhitungan mengevaluasi setiap baris presensi
    | untuk semua pegawai x 12 bulan, sehingga mahal. Nilai 0 menonaktifkan
    | cache. Ekspor slip/laporan tidak memakai cache ini.
    |
    */

    'cache_detik' => (int) env('TUKIN_CACHE_DETIK', 300),

];
