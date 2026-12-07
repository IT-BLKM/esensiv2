<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Asal baris saldo cuti: `etl`, `admin`, `rollover`, `ditangguhkan`, atau
     * `manual` untuk data lama. Sinkronisasi penangguhan hanya boleh mengubah
     * baris turunan sistem (`rollover`), bukan isian admin/ETL.
     *
     * Default `manual` sengaja dipilih untuk baris lama: lebih aman tidak
     * memperbarui baris yang asalnya tidak diketahui daripada menimpa saldo
     * hasil migrasi.
     */
    public function up(): void
    {
        Schema::table('saldo_cuti', function (Blueprint $table) {
            $table->string('sumber', 20)->default('manual')->after('ditangguhkan');
        });
    }

    public function down(): void
    {
        Schema::table('saldo_cuti', function (Blueprint $table) {
            $table->dropColumn('sumber');
        });
    }
};
