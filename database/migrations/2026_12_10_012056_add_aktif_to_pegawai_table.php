<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Status aktif pegawai. Pegawai nonaktif tetap menyimpan seluruh riwayat,
     * tetapi dikecualikan dari rekap/laporan.
     */
    public function up(): void
    {
        Schema::table('pegawai', function (Blueprint $table) {
            $table->boolean('aktif')->default(true)->after('kelompok_kedua')->index();
        });
    }

    public function down(): void
    {
        Schema::table('pegawai', function (Blueprint $table) {
            $table->dropColumn('aktif');
        });
    }
};
