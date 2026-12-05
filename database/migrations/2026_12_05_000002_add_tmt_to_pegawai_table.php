<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tanggal mulai kerja/TMT pegawai (#175). Null untuk data lama; admin
     * melengkapi lewat form pegawai. Dipakai syarat 5 tahun masa kerja C04.
     */
    public function up(): void
    {
        Schema::table('pegawai', function (Blueprint $table) {
            $table->date('tmt')->nullable()->after('jabatan');
        });
    }

    public function down(): void
    {
        Schema::table('pegawai', function (Blueprint $table) {
            $table->dropColumn('tmt');
        });
    }
};
