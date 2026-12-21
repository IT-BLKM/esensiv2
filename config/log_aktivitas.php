<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Masa Simpan Log Aktivitas
    |--------------------------------------------------------------------------
    |
    | Log aktivitas ditulis untuk setiap permintaan pengguna, jadi jumlahnya
    | terus bertambah. Perintah `log:bersihkan` (dijadwalkan harian) menghapus
    | baris yang lebih lama dari nilai ini. Isi 0 untuk menyimpan selamanya.
    |
    */

    'simpan_hari' => (int) env('LOG_SIMPAN_HARI', 365),

];
