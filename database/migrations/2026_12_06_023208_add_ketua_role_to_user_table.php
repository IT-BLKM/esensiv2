<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Role Ketua (#177): pegawai yang berhak menyetujui/menolak pengajuan.
     * Enum `user.role` diperluas lewat ALTER TABLE (via change()); jangan
     * pernah memakai migrate:fresh di produksi karena data pegawai ikut hilang.
     */
    public function up(): void
    {
        Schema::table('user', function (Blueprint $table) {
            $table->enum('role', ['pegawai', 'admin', 'ketua'])->default('pegawai')->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * Gagal bila masih ada akun berrole ketua; kembalikan dulu role-nya
     * ke pegawai sebelum rollback.
     */
    public function down(): void
    {
        Schema::table('user', function (Blueprint $table) {
            $table->enum('role', ['pegawai', 'admin'])->default('pegawai')->change();
        });
    }
};
