<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Snapshot jam shift pada baris presensi.
     *
     * Selama ini TL/PSW membaca jam dari master `jam_kerja` lewat relasi,
     * sehingga mengubah jam satu shift ikut mengubah laporan historis.
     * Dengan snapshot, baris lama tetap memakai jam saat absen terjadi.
     */
    public function up(): void
    {
        Schema::table('presensi', function (Blueprint $table) {
            $table->time('shift_jam_masuk')->nullable()->after('id_jam_kerja');
            $table->time('shift_jam_pulang')->nullable()->after('shift_jam_masuk');
        });

        // Backfill sekali dari master shift yang saat ini tertaut.
        DB::statement(
            'UPDATE presensi
             SET shift_jam_masuk = (SELECT jam_masuk FROM jam_kerja WHERE jam_kerja.id = presensi.id_jam_kerja),
                 shift_jam_pulang = (SELECT jam_pulang FROM jam_kerja WHERE jam_kerja.id = presensi.id_jam_kerja)
             WHERE id_jam_kerja IS NOT NULL'
        );
    }

    public function down(): void
    {
        Schema::table('presensi', function (Blueprint $table) {
            $table->dropColumn(['shift_jam_masuk', 'shift_jam_pulang']);
        });
    }
};
