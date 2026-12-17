<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jejak audit perubahan jadwal WFH per tanggal.
 *
 * `wfh_jadwal` memang dapat dikoreksi (tambah/hapus), tetapi setiap
 * perubahan harus dapat ditelusuri karena ikut memengaruhi rekap dan TUKIN
 * tanggal tersebut.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wfh_jadwal_log', function (Blueprint $table): void {
            $table->id();
            $table->date('tanggal');
            $table->string('kelompok', 10);
            $table->string('aksi', 10);
            $table->foreignId('id_admin')->nullable()->constrained('user')->nullOnDelete();
            $table->string('admin_nama');
            $table->timestamp('created_at')->nullable();

            $table->index(['tanggal', 'kelompok']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wfh_jadwal_log');
    }
};
