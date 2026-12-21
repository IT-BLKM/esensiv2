<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Jejak aktivitas seluruh pengguna aplikasi.
     *
     * Waktu disimpan UTC seperti timestamp lain di aplikasi; halaman Log
     * menampilkannya dalam WIB. `nama_akun` dan `role_akun` adalah snapshot
     * supaya log tetap terbaca setelah akun dihapus (FK id_user menjadi NULL).
     */
    public function up(): void
    {
        Schema::create('log_aktivitas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_user')->nullable()->constrained('user')->nullOnDelete();
            $table->string('nama_akun', 255)->nullable();
            $table->string('role_akun', 20)->nullable();
            $table->string('modul', 50);
            $table->string('aksi', 30);
            $table->string('deskripsi', 255)->nullable();
            $table->string('metode', 10);
            $table->string('rute', 255)->nullable();
            $table->string('url', 2048);
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('perangkat', 20)->nullable();
            $table->string('sistem_operasi', 50)->nullable();
            $table->string('peramban', 50)->nullable();
            $table->unsignedSmallInteger('status_http')->nullable();
            $table->json('properti')->nullable();
            $table->timestamp('created_at')->nullable();

            /*
             * Halaman Log selalu mengurutkan yang terbaru dan menyaring per
             * rentang tanggal; filter modul/aksi/akun memasangkannya dengan
             * created_at supaya satu index melayani filter + urutan.
             */
            $table->index(['created_at', 'id']);
            $table->index(['id_user', 'created_at']);
            $table->index(['modul', 'created_at']);
            $table->index(['aksi', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('log_aktivitas');
    }
};
