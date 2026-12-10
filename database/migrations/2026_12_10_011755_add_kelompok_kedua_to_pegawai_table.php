<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kelompok WFH kedua untuk pegawai tertentu. Bila terisi, pegawai ikut
     * rolling pada kedua kelompok (mis. A + B) sehingga selalu WFH.
     */
    public function up(): void
    {
        Schema::table('pegawai', function (Blueprint $table) {
            $table->char('kelompok_kedua', 1)->nullable()->after('kelompok');
        });
    }

    public function down(): void
    {
        Schema::table('pegawai', function (Blueprint $table) {
            $table->dropColumn('kelompok_kedua');
        });
    }
};
