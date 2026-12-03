<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Penanda WFH (#160): shift dengan `wfh` true mengizinkan absen dari
     * luar radius kantor. Server yang memutuskan lewat flag ini — bukan
     * kode shift dan bukan browser.
     */
    public function up(): void
    {
        Schema::table('jam_kerja', function (Blueprint $table) {
            $table->boolean('wfh')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('jam_kerja', function (Blueprint $table) {
            $table->dropColumn('wfh');
        });
    }
};
