<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Banyak lokasi kantor untuk validasi absen.
     *
     * Sebelumnya hanya satu titik yang disimpan di `pengaturan`. Nilai itu
     * dipindahkan menjadi baris pertama agar perilaku instalasi lama tetap.
     */
    public function up(): void
    {
        Schema::create('lokasi_kantor', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 100);
            $table->string('latitude', 20);
            $table->string('longitude', 20);
            $table->unsignedInteger('radius');
            $table->timestamps();
        });

        $nilai = fn (string $kunci, mixed $default): string => (string) (DB::table('pengaturan')
            ->where('kunci', $kunci)
            ->value('nilai') ?? $default);

        DB::table('lokasi_kantor')->insert([
            'nama' => 'Kantor Utama',
            'latitude' => $nilai('lokasi_latitude', config('presensi.latitude')),
            'longitude' => $nilai('lokasi_longitude', config('presensi.longitude')),
            'radius' => (int) $nilai('lokasi_radius', config('presensi.radius')),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('pengaturan')
            ->whereIn('kunci', ['lokasi_latitude', 'lokasi_longitude', 'lokasi_radius'])
            ->delete();
    }

    public function down(): void
    {
        $lokasi = DB::table('lokasi_kantor')->orderBy('id')->first();

        if ($lokasi !== null) {
            foreach ([
                'lokasi_latitude' => $lokasi->latitude,
                'lokasi_longitude' => $lokasi->longitude,
                'lokasi_radius' => $lokasi->radius,
            ] as $kunci => $isi) {
                DB::table('pengaturan')->updateOrInsert(
                    ['kunci' => $kunci],
                    ['nilai' => (string) $isi, 'created_at' => now(), 'updated_at' => now()],
                );
            }
        }

        Schema::dropIfExists('lokasi_kantor');
    }
};
