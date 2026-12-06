<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Baris `saldo_cuti` berflag `ditangguhkan` (#176) menyimpan hari cuti
     * tahunan yang ditangguhkan admin. Baris ini dibawa penuh ke tahun
     * depan tanpa batas `maks_bawa`, sehingga unique key harus meluas dengan
     * kolom barunya: satu pegawai/jenis/tahun kini boleh punya satu baris
     * tabungan biasa + satu baris ditangguhkan.
     *
     * Baris lama semua `ditangguhkan = 0` sehingga aman untuk data produksi.
     */
    public function up(): void
    {
        Schema::table('saldo_cuti', function (Blueprint $table) {
            $table->boolean('ditangguhkan')->default(false)->after('saldo');
        });

        Schema::table('saldo_cuti', function (Blueprint $table) {
            $table->dropUnique(['id_pegawai', 'id_cuti', 'tahun_sumber']);
            $table->unique(['id_pegawai', 'id_cuti', 'tahun_sumber', 'ditangguhkan']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('saldo_cuti', function (Blueprint $table) {
            $table->dropUnique(['id_pegawai', 'id_cuti', 'tahun_sumber', 'ditangguhkan']);
            $table->unique(['id_pegawai', 'id_cuti', 'tahun_sumber']);
        });

        Schema::table('saldo_cuti', function (Blueprint $table) {
            $table->dropColumn('ditangguhkan');
        });
    }
};
