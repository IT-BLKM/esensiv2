<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kelompok rolling WFH (#169). Null berarti pegawai tidak ikut rolling.
     */
    public function up(): void
    {
        Schema::table('pegawai', function (Blueprint $table) {
            $table->char('kelompok', 1)->nullable()->after('jabatan');
        });
    }

    public function down(): void
    {
        Schema::table('pegawai', function (Blueprint $table) {
            $table->dropColumn('kelompok');
        });
    }
};
