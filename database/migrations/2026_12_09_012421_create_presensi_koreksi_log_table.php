<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Jejak audit koreksi presensi manual oleh admin.
     *
     * Baris log sengaja tidak ikut terhapus saat presensi dihapus: id_presensi
     * menjadi NULL (nullOnDelete) dan data_lama tetap menyimpan isinya.
     */
    public function up(): void
    {
        Schema::create('presensi_koreksi_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_admin')->nullable()->constrained('user')->nullOnDelete();
            $table->string('admin_nama', 255);
            $table->foreignId('id_presensi')->nullable()->constrained('presensi')->nullOnDelete();
            $table->string('aksi', 20);
            $table->json('data_lama')->nullable();
            $table->json('data_baru')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('presensi_koreksi_log');
    }
};
