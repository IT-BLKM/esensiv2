<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Status `ditangguhkan` (#176): pengajuan Cuti Tahunan yang sudah
     * disetujui lalu ditangguhkan admin. Hari cutinya dibawa penuh ke tahun
     * depan lewat baris `saldo_cuti` berflag `ditangguhkan`.
     *
     * Kolom `alasan_tangguh` wajib diisi admin; `ditangguhkan_pada` mencatat
     * kapan status berubah.
     */
    public function up(): void
    {
        Schema::table('pengajuan', function (Blueprint $table) {
            $table->dateTime('ditangguhkan_pada')->nullable()->after('disetujui_pada');
            $table->string('alasan_tangguh', 255)->nullable()->after('ditangguhkan_pada');
        });

        // MySQL/MariaDB memakai ENUM native; SQLite menyimpan status sebagai
        // TEXT tanpa batasan nilai sehingga tidak perlu diubah.
        if (DB::getDriverName() === 'mysql') {
            DB::statement(
                "ALTER TABLE pengajuan MODIFY status ENUM('pending', 'approved', 'rejected', 'ditangguhkan') NOT NULL"
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement(
                "ALTER TABLE pengajuan MODIFY status ENUM('pending', 'approved', 'rejected') NOT NULL"
            );
        }

        Schema::table('pengajuan', function (Blueprint $table) {
            $table->dropColumn(['ditangguhkan_pada', 'alasan_tangguh']);
        });
    }
};
