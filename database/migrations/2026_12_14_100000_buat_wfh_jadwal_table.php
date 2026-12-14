<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jadwal WFH untuk tanggal tertentu (mis. 23 Des dan 4 Jan), terpisah dari
 * pola hari mingguan. Satu tanggal boleh punya beberapa kelompok.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wfh_jadwal', function (Blueprint $table): void {
            $table->id();
            $table->date('tanggal');
            $table->string('kelompok', 10);
            $table->timestamps();

            $table->unique(['tanggal', 'kelompok']);
            $table->index('tanggal');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wfh_jadwal');
    }
};
