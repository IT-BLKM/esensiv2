<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pengajuan C03 lebih dari 5 hari dipecah saat approve (#174): 5 hari
     * pertama tetap di pengajuan C03, sisanya jadi pengajuan C01 internal
     * berstatus approved. Kolom ini menautkan pengajuan potongan tersebut ke
     * induknya agar pembatalan persetujuan induk ikut menghapusnya dan jejak
     * audit pemotongan tetap terbaca.
     *
     * Sengaja tanpa constraint FK: ditambahkan lewat ALTER pada tabel yang
     * sudah ada, dan hidupnya baris ditangani oleh action (approve/cancel).
     */
    public function up(): void
    {
        Schema::table('pengajuan', function (Blueprint $table) {
            $table->unsignedBigInteger('id_pengajuan_induk')->nullable()->after('id_cuti');
            $table->index('id_pengajuan_induk');
        });
    }

    public function down(): void
    {
        Schema::table('pengajuan', function (Blueprint $table) {
            $table->dropIndex(['id_pengajuan_induk']);
            $table->dropColumn('id_pengajuan_induk');
        });
    }
};
