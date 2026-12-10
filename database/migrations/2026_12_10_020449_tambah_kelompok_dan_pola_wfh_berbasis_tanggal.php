<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mengganti kolom `pegawai.kelompok`/`kelompok_kedua` dengan tabel
     * keanggotaan ber-tanggal, menambah pola hari WFH per kelompok, dan
     * menyimpan riwayat konfigurasi WFH agar laporan lampau tidak berubah.
     *
     * `pegawai_wfh_kelompok` menyimpan keanggotaan beserta rentang berlaku
     * (mulai/sampai); baris tanpa `sampai` adalah yang aktif sekarang.
     */
    public function up(): void
    {
        Schema::create('pegawai_wfh_kelompok', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_pegawai')->constrained('pegawai')->cascadeOnDelete();
            $table->string('kelompok', 10);
            $table->date('mulai');
            $table->date('sampai')->nullable();
            $table->unique(['id_pegawai', 'kelompok', 'mulai']);
        });

        Schema::create('wfh_hari', function (Blueprint $table) {
            $table->id();
            $table->string('kelompok', 10);
            $table->string('hari', 10);
            $table->unique(['kelompok', 'hari']);
        });

        Schema::create('wfh_konfigurasi_histori', function (Blueprint $table) {
            $table->id();
            $table->date('berlaku_mulai')->unique();
            $table->boolean('aktif')->default(false);
            $table->date('minggu_acuan')->nullable();
            $table->string('kelompok_acuan', 10)->nullable();
            $table->string('grup', 100)->default('A,B');
            $table->json('pola')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        // Kelompok lama disalin sebagai keanggotaan terbuka. Tanggal mulai
        // sebenarnya tidak diketahui, jadi dipakai tanggal sangat awal agar
        // laporan lama tidak mendadak berubah.
        foreach (DB::table('pegawai')->get(['id', 'kelompok', 'kelompok_kedua']) as $pegawai) {
            foreach (array_filter([$pegawai->kelompok, $pegawai->kelompok_kedua]) as $kelompok) {
                DB::table('pegawai_wfh_kelompok')->insert([
                    'id_pegawai' => $pegawai->id,
                    'kelompok' => (string) $kelompok,
                    'mulai' => '2000-01-01',
                    'sampai' => null,
                ]);
            }
        }

        $grup = DB::table('pegawai_wfh_kelompok')
            ->distinct()
            ->orderBy('kelompok')
            ->pluck('kelompok')
            ->map(fn (mixed $kode): string => (string) $kode)
            ->all();

        $minggu = DB::table('pengaturan')->where('kunci', 'wfh_minggu_acuan')->value('nilai');
        $kelompokAcuan = DB::table('pengaturan')->where('kunci', 'wfh_kelompok_acuan')->value('nilai');

        DB::table('wfh_konfigurasi_histori')->insert([
            'berlaku_mulai' => '2000-01-01',
            'aktif' => DB::table('pengaturan')->where('kunci', 'wfh_aktif')->value('nilai') === '1',
            'minggu_acuan' => $minggu === null || $minggu === '' ? null : (string) $minggu,
            'kelompok_acuan' => $kelompokAcuan === null || $kelompokAcuan === '' ? null : (string) $kelompokAcuan,
            'grup' => $grup === [] ? 'A,B' : implode(',', $grup),
            'pola' => null,
            'created_at' => now(),
        ]);

        Schema::table('pegawai', function (Blueprint $table) {
            $table->dropColumn(['kelompok', 'kelompok_kedua']);
        });
    }

    public function down(): void
    {
        Schema::table('pegawai', function (Blueprint $table) {
            $table->char('kelompok', 1)->nullable()->after('jabatan');
            $table->char('kelompok_kedua', 1)->nullable()->after('kelompok');
        });

        foreach (DB::table('pegawai_wfh_kelompok')->whereNull('sampai')->orderBy('id')->get()->groupBy('id_pegawai') as $id => $baris) {
            $kode = $baris->pluck('kelompok')->take(2)->values();

            DB::table('pegawai')->where('id', $id)->update([
                'kelompok' => $kode[0] ?? null,
                'kelompok_kedua' => $kode[1] ?? null,
            ]);
        }

        Schema::dropIfExists('wfh_konfigurasi_histori');
        Schema::dropIfExists('wfh_hari');
        Schema::dropIfExists('pegawai_wfh_kelompok');
    }
};
