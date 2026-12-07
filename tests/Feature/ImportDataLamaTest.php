<?php

use App\Actions\Etl\ImportDataLamaAction;
use App\Models\Pegawai;
use App\Services\Etl\ImportReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

/**
 * Lewati test yang butuh skema ETL bila migration #8–#17 belum masuk.
 * Test yang tidak butuh skema (guard command) tetap berjalan.
 */
function lewatiBilaSkemaEtlBelumAda(mixed $test): void
{
    if (! Schema::hasTable('pegawai') || ! Schema::hasTable('saldo_cuti')) {
        $test->markTestSkipped('Skema ETL belum ada — aktif setelah migration #8–#17 merge.');
    }
}

function jalankanEtl(string $path, bool $dryRun = false, bool $skipJadwal = false): ImportReport
{
    return app(ImportDataLamaAction::class)->run($path, null, $dryRun, $skipJadwal);
}

test('command menolak dump yang berada di dalam direktori repo', function () {
    $this->artisan('presensi:import-lama', ['--path' => base_path('composer.json')])
        ->assertFailed()
        ->expectsOutputToContain('dalam direktori repo');
});

test('command menolak --path kosong dan file yang tidak ada', function () {
    $this->artisan('presensi:import-lama')
        ->assertFailed()
        ->expectsOutputToContain('--path wajib');

    $this->artisan('presensi:import-lama', ['--path' => '/lokasi/tidak/ada.sql'])
        ->assertFailed()
        ->expectsOutputToContain('tidak ditemukan');
});

test('command menolak --since dengan format yang salah', function () {
    $path = tulisDumpLama('-- kosong');

    try {
        $this->artisan('presensi:import-lama', ['--path' => $path, '--since' => '31-12-2026'])
            ->assertFailed()
            ->expectsOutputToContain('YYYY-MM-DD');
    } finally {
        unlink($path);
    }
});

test('dry-run menghitung rencana tanpa menulis satu baris pun', function () {
    lewatiBilaSkemaEtlBelumAda($this);

    $path = tulisDumpLama(sqlDumpLama());

    try {
        $laporan = jalankanEtl($path, dryRun: true);
    } finally {
        unlink($path);
    }

    expect($laporan->dryRun())->toBeTrue()
        ->and($laporan->jumlahTabel('pegawai', true))->toBe(2)
        ->and($laporan->jumlahTabel('user', true))->toBe(2)
        ->and($laporan->jumlahTabel('pengajuan', true))->toBe(8)
        ->and($laporan->jumlahTabel('presensi', true))->toBe(3)
        ->and($laporan->jumlahTabel('saldo_cuti', true))->toBe(4)
        ->and(DB::table('pegawai')->count())->toBe(0)
        ->and(DB::table('user')->count())->toBe(0)
        ->and(DB::table('pengajuan')->count())->toBe(0)
        ->and(DB::table('presensi')->count())->toBe(0);
});

test('eksekusi mengimpor data sesuai rancangan dan membersihkan data kotor', function () {
    lewatiBilaSkemaEtlBelumAda($this);

    $path = tulisDumpLama(sqlDumpLama());

    try {
        $laporan = jalankanEtl($path);
    } finally {
        unlink($path);
    }

    // Master: angka cuti dari keputusan #7 (12/90/30/90), bukan jml_hari legacy 24
    $c01 = DB::table('cuti')->where('kode', 'C01')->first();
    expect(DB::table('departemen')->count())->toBe(1)
        ->and(DB::table('jam_kerja')->count())->toBe(2)
        ->and(DB::table('cuti')->count())->toBe(6)
        ->and($c01->kuota)->toBe(12)
        ->and($c01->maks_hari)->toBe(12)
        ->and($c01->maks_bawa)->toBe(6);

    // User + pegawai: admin lama tidak diimpor; semua pegawai memakai password awal 123456.
    $userA = DB::table('user')->where('email', '199302032022032001@presensi.test')->first();
    $userB = DB::table('user')->where('email', '198009082003122003@presensi.test')->first();

    expect(DB::table('user')->count())->toBe(2)
        ->and(DB::table('user')->where('email', 'admin.lama@presensi.test')->exists())->toBeFalse()
        ->and($userA)->not->toBeNull()
        ->and(Hash::check('123456', $userA->password))->toBeTrue()
        ->and(Hash::check('rahasia-lama-a', $userA->password))->toBeFalse()
        ->and($userB)->not->toBeNull()
        ->and(Hash::check('123456', $userB->password))->toBeTrue()
        ->and(DB::table('pegawai')->count())->toBe(2)
        ->and(DB::table('pegawai')->where('nip', '198009082003122003')->value('foto'))->toBeNull();

    // Jadwal: 5 baris bersih (duplikat Senin + NIP asing dibuang)
    expect(DB::table('konfigurasi_jam_kerja')->count())->toBe(5);

    // Pengajuan: semua baris lolos, CHECK jenis ⇔ id_cuti terpenuhi, pending tetap pending
    expect(DB::table('pengajuan')->count())->toBe(8)
        ->and(DB::table('pengajuan')->where('jenis', 'cuti')->whereNull('id_cuti')->count())->toBe(0)
        ->and(DB::table('pengajuan')->where('jenis', '!=', 'cuti')->whereNotNull('id_cuti')->count())->toBe(0)
        ->and(DB::table('pengajuan')->where('status', 'pending')->count())->toBe(1);

    // Presensi: 10 dari 11 baris dibuang (1 duplikat, 1 yatim, 1 tanpa shift, 1 pending,
    // 1 tanggal 0000, 1 NIP asing, 1 NIP kosong, 1 di luar jendela) → 3 baris bersih
    expect(DB::table('presensi')->count())->toBe(3)
        ->and(DB::table('presensi')->pluck('status')->sort()->values()->all())->toBe(['cuti', 'dl', 'hadir']);

    // Penyelarasan: baris yang tadinya status 'c' menunjuk pengajuan DL → menjadi 'dl'
    $idPengajuanDl = DB::table('pengajuan')->where('keterangan', 'Dinas luar kantor')->value('id');
    expect(DB::table('presensi')->where('status', 'dl')->value('id_pengajuan'))->toBe($idPengajuanDl)
        ->and(DB::table('presensi')->where('status', 'hadir')->value('id_jam_kerja'))->not->toBeNull()
        ->and(DB::table('presensi')->where('status', 'cuti')->value('foto_masuk'))->toBeNull();

    // Alasan pembuangan sesuai runbook §3
    expect($laporan->jumlahBuang('duplikat presensi (nip,tgl)'))->toBe(1)
        ->and($laporan->jumlahBuang('kode pengajuan tidak ditemukan'))->toBe(1)
        ->and($laporan->jumlahBuang('non-hadir tanpa shift'))->toBe(1)
        ->and($laporan->jumlahBuang('pengajuan belum disetujui'))->toBe(1)
        ->and($laporan->jumlahBuang('di luar jendela'))->toBe(1)
        ->and($laporan->jumlahBuang('tanggal tidak valid'))->toBe(1)
        ->and($laporan->jumlahBuang('NIP tidak valid'))->toBe(1)
        ->and($laporan->jumlahBuang('NIP bukan pegawai'))->toBe(2) // 1 presensi + 1 jadwal
        ->and($laporan->jumlahBuang('duplikat jadwal (nip,hari)'))->toBe(1);

    // Lokasi kantor: radius keputusan QA 2,5 km masuk ke laporan sebagai saran .env
    expect(implode("\n", $laporan->barisLaporan()))
        ->toContain('PRESENSI_RADIUS=2500')
        ->toContain('PRESENSI_LAT=-2.91380858459444');
});

test('init saldo_cuti memakai rumus jendela 2 tahun dengan pemakaian hari kerja shift', function () {
    lewatiBilaSkemaEtlBelumAda($this);

    $tahun = CarbonImmutable::now((string) config('presensi.zona_waktu', 'Asia/Jakarta'))->year;
    $path = tulisDumpLama(sqlDumpLama());

    try {
        $laporan = jalankanEtl($path);
    } finally {
        unlink($path);
    }

    $saldo = DB::table('saldo_cuti')
        ->join('pegawai', 'pegawai.id', '=', 'saldo_cuti.id_pegawai')
        ->where('pegawai.nip', '199302032022032001')
        ->pluck('saldo_cuti.saldo', 'saldo_cuti.tahun_sumber');

    // Pemakaian C01 tahun lalu = 8 hari kerja shift → min(max(12-8, 0), 6) = 4
    expect($saldo[$tahun - 1])->toBe(4)
        ->and($saldo[$tahun - 2])->toBe(6);

    $saldoB = DB::table('saldo_cuti')
        ->join('pegawai', 'pegawai.id', '=', 'saldo_cuti.id_pegawai')
        ->where('pegawai.nip', '198009082003122003')
        ->pluck('saldo_cuti.saldo', 'saldo_cuti.tahun_sumber');

    expect($saldoB[$tahun - 1])->toBe(6)
        ->and($saldoB[$tahun - 2])->toBe(6)
        ->and(DB::table('saldo_cuti')->count())->toBe(4)
        ->and($laporan->jumlahSaldoHari($tahun - 1))->toBe(10)
        ->and($laporan->jumlahSaldoHari($tahun - 2))->toBe(12);
});

test('run ulang tidak menggandakan baris (idempoten)', function () {
    lewatiBilaSkemaEtlBelumAda($this);

    $path = tulisDumpLama(sqlDumpLama());

    try {
        jalankanEtl($path);
        $kedua = jalankanEtl($path);
    } finally {
        unlink($path);
    }

    expect(DB::table('pegawai')->count())->toBe(2)
        ->and(DB::table('user')->count())->toBe(2)
        ->and(DB::table('konfigurasi_jam_kerja')->count())->toBe(5)
        ->and(DB::table('pengajuan')->count())->toBe(8)
        ->and(DB::table('presensi')->count())->toBe(3)
        ->and(DB::table('saldo_cuti')->count())->toBe(4)
        ->and($kedua->jumlahTabel('presensi', true))->toBe(0)
        ->and($kedua->jumlahTabel('presensi', false))->toBe(3)
        ->and($kedua->jumlahTabel('pengajuan', true))->toBe(0)
        ->and($kedua->jumlahTabel('pengajuan', false))->toBe(8)
        ->and($kedua->jumlahTabel('saldo_cuti', true))->toBe(0);
});

test('command meneruskan opsi --skip-jadwal ke ETL', function () {
    lewatiBilaSkemaEtlBelumAda($this);

    $path = tulisDumpLama(sqlDumpLama());

    try {
        $this->artisan('presensi:import-lama', [
            '--path' => $path,
            '--skip-jadwal' => true,
            '--force' => true,
        ])->assertSuccessful();
    } finally {
        unlink($path);
    }

    expect(DB::table('konfigurasi_jam_kerja')->count())->toBe(0)
        ->and(DB::table('pegawai')->count())->toBe(2);
});

test('NIP 16 digit diterima dan dibuatkan user seperti pegawai baru', function () {
    lewatiBilaSkemaEtlBelumAda($this);

    $nip16 = '1108041282227027';
    $path = tulisDumpLama(str_replace('198009082003122003', $nip16, sqlDumpLama()));

    try {
        $laporan = jalankanEtl($path);
    } finally {
        unlink($path);
    }

    expect(DB::table('pegawai')->where('nip', $nip16)->exists())->toBeTrue()
        ->and(DB::table('user')->where('email', $nip16.'@presensi.test')->exists())->toBeTrue()
        ->and(DB::table('pegawai')->count())->toBe(2)
        ->and(DB::table('user')->count())->toBe(2)
        ->and($laporan->jumlahBuang('NIP tidak valid'))->toBe(1); // baris header presensi
});

test('NIP di skip-list dilewati beserta seluruh riwayatnya', function () {
    lewatiBilaSkemaEtlBelumAda($this);

    $nipBlkm = '199302032022032010';
    $path = tulisDumpLama(str_replace('199302032022032001', $nipBlkm, sqlDumpLama()));

    try {
        $laporan = jalankanEtl($path);
    } finally {
        unlink($path);
    }

    expect($laporan->jumlahBuang('NIP dilewati'))->toBeGreaterThan(1) // pegawai + jadwal + pengajuan + presensi
        ->and($laporan->jumlahBuang('NIP bukan pegawai'))->toBe(2) // hanya NIP asing di fixture
        ->and(DB::table('pegawai')->where('nip', $nipBlkm)->exists())->toBeFalse()
        ->and(DB::table('user')->where('email', $nipBlkm.'@presensi.test')->exists())->toBeFalse()
        ->and(DB::table('presensi')->join('pegawai', 'pegawai.id', '=', 'presensi.id_pegawai')
            ->where('pegawai.nip', $nipBlkm)->count())->toBe(0)
        ->and(DB::table('pengajuan')->join('pegawai', 'pegawai.id', '=', 'pengajuan.id_pegawai')
            ->where('pegawai.nip', $nipBlkm)->count())->toBe(0)
        ->and(DB::table('konfigurasi_jam_kerja')->join('pegawai', 'pegawai.id', '=', 'konfigurasi_jam_kerja.id_pegawai')
            ->where('pegawai.nip', $nipBlkm)->count())->toBe(0)
        ->and(DB::table('pegawai')->count())->toBe(1)
        ->and(DB::table('user')->count())->toBe(1);
});

test('pegawai yang sudah ada tidak dibuatkan user baru dan departemennya tidak dibuat ulang', function () {
    lewatiBilaSkemaEtlBelumAda($this);

    $nipA = '199302032022032001';
    Pegawai::factory()->create(['nip' => $nipA]);

    // Pegawai A (sudah ada) di dump memakai departemen D999 yang tidak ada di database baru.
    $sql = str_replace(
        "INSERT INTO `departemen` (`kode_dept`, `nama_dept`) VALUES\n('D001', 'Umum');",
        "INSERT INTO `departemen` (`kode_dept`, `nama_dept`) VALUES\n('D001', 'Umum'),\n('D999', 'Departemen Lama');",
        sqlDumpLama()
    );
    $sql = str_replace(
        "('{$nipA}', 'Budi Santoso', 'Staf', 'budi.jpg', 'D001', '08123456789'",
        "('{$nipA}', 'Budi Santoso', 'Staf', 'budi.jpg', 'D999', '08123456789'",
        $sql
    );
    $path = tulisDumpLama($sql);

    try {
        $laporan = jalankanEtl($path);
    } finally {
        unlink($path);
    }

    expect(DB::table('departemen')->where('kode', 'D999')->exists())->toBeFalse()
        ->and(DB::table('departemen')->where('kode', 'D001')->exists())->toBeTrue()
        ->and($laporan->jumlahBuang('departemen tidak dipakai pegawai baru'))->toBe(1)
        ->and(DB::table('user')->where('email', $nipA.'@presensi.test')->exists())->toBeFalse()
        ->and(DB::table('pegawai')->where('nip', $nipA)->count())->toBe(1)
        ->and(DB::table('pegawai')->count())->toBe(2); // A existing + B baru
});

test('skip jadwal tidak menulis jadwal baru tetapi tetap memakai jadwal dump untuk validasi shift', function () {
    lewatiBilaSkemaEtlBelumAda($this);

    $nip = '111111111111111111';
    $senin = now()->startOfWeek()->toDateString();

    $sql = <<<SQL
INSERT INTO `departemen` (`kode_dept`, `nama_dept`) VALUES
('D001', 'Umum');

INSERT INTO `jam_kerja` (`kode_jam_kerja`, `nama_jam_kerja`, `awal_jam_masuk`, `jam_masuk`, `akhir_jam_masuk`, `jam_pulang`) VALUES
('JK01', 'Pagi', '07:30:00', '08:00:00', '08:30:00', '17:00:00');

INSERT INTO `pegawai` (`nip`, `nama_lengkap`, `jabatan`, `foto`, `kode_dept`, `no_hp`, `password`, `remember_token`) VALUES
('{$nip}', 'Pegawai Sabtu', 'Staf', NULL, 'D001', '08123456789', NULL, NULL);

INSERT INTO `konfigurasi_jamkerja` (`nip`, `hari`, `kode_jam_kerja`) VALUES
('{$nip}', 'Sabtu', 'JK01');

INSERT INTO `pengajuan_cuti` (`kode_cuti`, `nip`, `tgl_cuti_dari`, `tgl_cuti_sampai`, `status`, `kode_cutii`, `keterangan`, `doc_sid`, `status_approved`) VALUES
('CU-1', '{$nip}', '{$senin}', '{$senin}', 'c', 'C01', 'Cuti Senin', NULL, '1');

INSERT INTO `presensi` (`id`, `nip`, `tgl_presensi`, `jam_in`, `jam_out`, `foto_in`, `foto_out`, `lokasi_in`, `lokasi_out`, `kode_jam_kerja`, `status`, `kode_cuti`) VALUES
(1, '{$nip}', '{$senin}', NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'c', 'CU-1');
SQL;
    $path = tulisDumpLama($sql);

    try {
        $laporan = jalankanEtl($path, skipJadwal: true);
    } finally {
        unlink($path);
    }

    expect(DB::table('konfigurasi_jam_kerja')->count())->toBe(0)
        ->and($laporan->jumlahTabel('konfigurasi_jam_kerja', true))->toBe(0)
        ->and($laporan->jumlahBuang('jadwal baru dilewati'))->toBe(1)
        // Jadwal dump (hanya Sabtu) tetap dipakai: Senin tanpa shift → baris cuti dibuang.
        ->and($laporan->jumlahBuang('non-hadir tanpa shift'))->toBe(1)
        ->and(DB::table('presensi')->count())->toBe(0);
});

test('dry-run setelah eksekusi tidak menghitung saldo yang sudah ada', function () {
    lewatiBilaSkemaEtlBelumAda($this);

    $tahun = CarbonImmutable::now((string) config('presensi.zona_waktu', 'Asia/Jakarta'))->year;
    $path = tulisDumpLama(sqlDumpLama());

    try {
        jalankanEtl($path);
        $ulang = jalankanEtl($path, dryRun: true);
    } finally {
        unlink($path);
    }

    expect($ulang->jumlahTabel('saldo_cuti', true))->toBe(0)
        ->and($ulang->jumlahSaldoBaris($tahun - 1))->toBe(0)
        ->and($ulang->jumlahSaldoBaris($tahun - 2))->toBe(0);
});

test('init saldo memakai kuota dan maks bawa C01 dari database', function () {
    lewatiBilaSkemaEtlBelumAda($this);

    $tahun = CarbonImmutable::now((string) config('presensi.zona_waktu', 'Asia/Jakarta'))->year;
    DB::table('cuti')->insert([
        'kode' => 'C01',
        'nama' => 'Cuti Tahunan',
        'maks_hari' => 12,
        'kuota' => 10,
        'maks_bawa' => 4,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $path = tulisDumpLama(sqlDumpLama());

    try {
        jalankanEtl($path);
    } finally {
        unlink($path);
    }

    $saldo = DB::table('saldo_cuti')
        ->join('pegawai', 'pegawai.id', '=', 'saldo_cuti.id_pegawai')
        ->join('cuti', 'cuti.id', '=', 'saldo_cuti.id_cuti')
        ->where('pegawai.nip', '199302032022032001')
        ->where('cuti.kode', 'C01')
        ->pluck('saldo_cuti.saldo', 'saldo_cuti.tahun_sumber');

    // Pemakaian 8 hari: Y-1 = min(10-8, 4) = 2; Y-2 = min(10, 4) = 4.
    expect($saldo[$tahun - 1])->toBe(2)
        ->and($saldo[$tahun - 2])->toBe(4);
});

test('pemakaian cuti lintas tahun dibagi per tahun kalender', function () {
    lewatiBilaSkemaEtlBelumAda($this);

    $tahun = CarbonImmutable::now((string) config('presensi.zona_waktu', 'Asia/Jakarta'))->year;
    $nip = '111111111111111111';
    $dari = ($tahun - 1).'-12-30';
    $sampai = $tahun.'-01-15';

    $sql = <<<SQL
INSERT INTO `departemen` (`kode_dept`, `nama_dept`) VALUES ('D001', 'Umum');
INSERT INTO `jam_kerja` (`kode_jam_kerja`, `nama_jam_kerja`, `awal_jam_masuk`, `jam_masuk`, `akhir_jam_masuk`, `jam_pulang`) VALUES
('JK01', 'Pagi', '07:30:00', '08:00:00', '08:30:00', '17:00:00');
INSERT INTO `pegawai` (`nip`, `nama_lengkap`, `jabatan`, `foto`, `kode_dept`, `no_hp`, `password`, `remember_token`) VALUES
('{$nip}', 'Pegawai Lintas Tahun', 'Staf', NULL, 'D001', '08123456789', NULL, NULL);
INSERT INTO `konfigurasi_jamkerja` (`nip`, `hari`, `kode_jam_kerja`) VALUES
('{$nip}', 'Senin', 'JK01'), ('{$nip}', 'Selasa', 'JK01'), ('{$nip}', 'Rabu', 'JK01'),
('{$nip}', 'Kamis', 'JK01'), ('{$nip}', 'Jumat', 'JK01');
INSERT INTO `pengajuan_cuti` (`kode_cuti`, `nip`, `tgl_cuti_dari`, `tgl_cuti_sampai`, `status`, `kode_cutii`, `keterangan`, `doc_sid`, `status_approved`) VALUES
('CU-1', '{$nip}', '{$dari}', '{$sampai}', 'c', 'C01', 'Lintas tahun', NULL, '1');
SQL;
    $path = tulisDumpLama($sql);

    try {
        jalankanEtl($path);
    } finally {
        unlink($path);
    }

    $saldo = DB::table('saldo_cuti')
        ->join('pegawai', 'pegawai.id', '=', 'saldo_cuti.id_pegawai')
        ->where('pegawai.nip', $nip)
        ->where('saldo_cuti.tahun_sumber', $tahun - 1)
        ->value('saldo_cuti.saldo');

    // Hanya 2 hari kerja di tahun mulai (30–31 Des) → min(12-2, 6) = 6.
    // Bila seluruh rentang dibebankan ke tahun mulai (13 hari), saldo = 0 dan baris tidak dibuat.
    expect($saldo)->toBe(6);
});

test('tahun saldo memakai zona waktu kantor, bukan UTC', function () {
    lewatiBilaSkemaEtlBelumAda($this);

    // 31 Des 2026 18:00 UTC = 1 Jan 2027 01:00 WIB.
    $this->travelTo(CarbonImmutable::parse('2026-12-31 18:00:00', 'UTC'));

    $path = tulisDumpLama(sqlDumpLama());

    try {
        jalankanEtl($path);
    } finally {
        unlink($path);
    }

    $tahun = DB::table('saldo_cuti')->distinct()->orderBy('tahun_sumber')->pluck('tahun_sumber')->all();

    expect($tahun)->toContain(2025, 2026)
        ->and($tahun)->not->toContain(2024);
});

test('hari libur tidak dihitung sebagai pemakaian saldo cuti', function () {
    lewatiBilaSkemaEtlBelumAda($this);

    $libur = now()->subYears(1)->month(6)->day(15)->next('Wednesday')->addDay();
    DB::table('hari_libur')->insert([
        'tanggal' => $libur->toDateString(),
        'nama' => 'Libur uji',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $path = tulisDumpLama(sqlDumpLama());

    try {
        jalankanEtl($path);
    } finally {
        unlink($path);
    }

    $tahun = CarbonImmutable::now((string) config('presensi.zona_waktu', 'Asia/Jakarta'))->year;
    $saldo = DB::table('saldo_cuti')
        ->join('pegawai', 'pegawai.id', '=', 'saldo_cuti.id_pegawai')
        ->where('pegawai.nip', '199302032022032001')
        ->where('saldo_cuti.tahun_sumber', $tahun - 1)
        ->value('saldo_cuti.saldo');

    // Pemakaian 8 hari kerja − 1 hari libur = 7 → min(12-7, 6) = 5.
    expect($saldo)->toBe(5);
});

test('baris saldo ditangguhkan tidak menutupi init saldo normal', function () {
    lewatiBilaSkemaEtlBelumAda($this);

    $tahun = CarbonImmutable::now((string) config('presensi.zona_waktu', 'Asia/Jakarta'))->year;
    $path = tulisDumpLama(sqlDumpLama());

    try {
        jalankanEtl($path);

        $pegawai = DB::table('pegawai')->where('nip', '199302032022032001')->first();
        $cuti = DB::table('cuti')->where('kode', 'C01')->first();

        DB::table('saldo_cuti')->where([
            'id_pegawai' => $pegawai->id,
            'id_cuti' => $cuti->id,
            'tahun_sumber' => $tahun - 1,
            'ditangguhkan' => false,
        ])->delete();
        DB::table('saldo_cuti')->insert([
            'id_pegawai' => $pegawai->id,
            'id_cuti' => $cuti->id,
            'tahun_sumber' => $tahun - 1,
            'saldo' => 3,
            'ditangguhkan' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        jalankanEtl($path);
    } finally {
        unlink($path);
    }

    expect(DB::table('saldo_cuti')->where([
        'id_pegawai' => $pegawai->id,
        'id_cuti' => $cuti->id,
        'tahun_sumber' => $tahun - 1,
        'ditangguhkan' => false,
    ])->exists())->toBeTrue()
        ->and(DB::table('saldo_cuti')->where([
            'id_pegawai' => $pegawai->id,
            'id_cuti' => $cuti->id,
            'tahun_sumber' => $tahun - 1,
            'ditangguhkan' => true,
        ])->value('saldo'))->toBe(3);
});

test('baris pegawai rusak tidak meracuni duplikat berikutnya', function () {
    lewatiBilaSkemaEtlBelumAda($this);

    $nip = '222222222222222222';
    $sql = <<<SQL
INSERT INTO `departemen` (`kode_dept`, `nama_dept`) VALUES ('D001', 'Umum');
INSERT INTO `pegawai` (`nip`, `nama_lengkap`, `jabatan`, `foto`, `kode_dept`, `no_hp`, `password`, `remember_token`) VALUES
('{$nip}', 'Pegawai Uji', 'Staf', NULL, 'D001', '', NULL, NULL),
('{$nip}', 'Pegawai Uji', 'Staf', NULL, 'D001', '08123456789', NULL, NULL);
SQL;
    $path = tulisDumpLama($sql);

    try {
        $laporan = jalankanEtl($path);
    } finally {
        unlink($path);
    }

    expect($laporan->jumlahBuang('data pegawai tidak lengkap'))->toBe(1)
        ->and($laporan->jumlahBuang('duplikat pegawai (nip)'))->toBe(0)
        ->and(DB::table('pegawai')->where('nip', $nip)->count())->toBe(1)
        ->and(DB::table('user')->count())->toBe(1);
});

test('kode jam kerja campuran huruf tetap cocok saat impor', function () {
    lewatiBilaSkemaEtlBelumAda($this);

    $path = tulisDumpLama(str_replace('JK01', 'Jk01', sqlDumpLama()));

    try {
        jalankanEtl($path);
    } finally {
        unlink($path);
    }

    expect(DB::table('jam_kerja')->where('kode', 'JK01')->exists())->toBeTrue()
        ->and(DB::table('konfigurasi_jam_kerja')->count())->toBe(5)
        ->and(DB::table('presensi')->where('status', 'hadir')->whereNotNull('id_jam_kerja')->count())->toBe(1);
});

test('baris non-hadir tidak menyimpan id_jam_kerja', function () {
    lewatiBilaSkemaEtlBelumAda($this);

    $nip = '333333333333333333';
    $senin = now()->startOfWeek()->toDateString();

    $sql = <<<SQL
INSERT INTO `departemen` (`kode_dept`, `nama_dept`) VALUES ('D001', 'Umum');
INSERT INTO `jam_kerja` (`kode_jam_kerja`, `nama_jam_kerja`, `awal_jam_masuk`, `jam_masuk`, `akhir_jam_masuk`, `jam_pulang`) VALUES
('JK01', 'Pagi', '07:30:00', '08:00:00', '08:30:00', '17:00:00');
INSERT INTO `pegawai` (`nip`, `nama_lengkap`, `jabatan`, `foto`, `kode_dept`, `no_hp`, `password`, `remember_token`) VALUES
('{$nip}', 'Pegawai Cuti', 'Staf', NULL, 'D001', '08123456789', NULL, NULL);
INSERT INTO `konfigurasi_jamkerja` (`nip`, `hari`, `kode_jam_kerja`) VALUES ('{$nip}', 'Senin', 'JK01');
INSERT INTO `pengajuan_cuti` (`kode_cuti`, `nip`, `tgl_cuti_dari`, `tgl_cuti_sampai`, `status`, `kode_cutii`, `keterangan`, `doc_sid`, `status_approved`) VALUES
('CU-1', '{$nip}', '{$senin}', '{$senin}', 'c', 'C01', 'Cuti', NULL, '1');
INSERT INTO `presensi` (`id`, `nip`, `tgl_presensi`, `jam_in`, `jam_out`, `foto_in`, `foto_out`, `lokasi_in`, `lokasi_out`, `kode_jam_kerja`, `status`, `kode_cuti`) VALUES
(1, '{$nip}', '{$senin}', NULL, NULL, NULL, NULL, NULL, NULL, 'JK01', 'c', 'CU-1');
SQL;
    $path = tulisDumpLama($sql);

    try {
        jalankanEtl($path);
    } finally {
        unlink($path);
    }

    expect(DB::table('presensi')->where('status', 'cuti')->value('id_jam_kerja'))->toBeNull();
});

test('dump tanpa INSERT yang dikenali ditolak', function () {
    lewatiBilaSkemaEtlBelumAda($this);

    $path = tulisDumpLama('-- hanya komentar');

    try {
        expect(fn () => jalankanEtl($path))
            ->toThrow(RuntimeException::class, 'tidak berisi statement INSERT');
    } finally {
        unlink($path);
    }
});

test('command menolak --until dengan format yang salah', function () {
    $path = tulisDumpLama('-- kosong');

    try {
        $this->artisan('presensi:import-lama', ['--path' => $path, '--until' => '31-12-2026'])
            ->assertFailed()
            ->expectsOutputToContain('YYYY-MM-DD');
    } finally {
        unlink($path);
    }
});

test('command menolak --until yang lebih awal dari --since', function () {
    $path = tulisDumpLama('-- kosong');

    try {
        $this->artisan('presensi:import-lama', [
            '--path' => $path,
            '--since' => '2026-02-01',
            '--until' => '2026-01-01',
            '--dry-run' => true,
        ])->assertFailed()
            ->expectsOutputToContain('tidak boleh lebih awal');
    } finally {
        unlink($path);
    }
});

test('presensi setelah --until tidak diimpor', function () {
    lewatiBilaSkemaEtlBelumAda($this);

    $nip = '111111111111111111';
    $senin = now()->startOfWeek();
    $selasa = $senin->copy()->addDay();
    $rabu = $senin->copy()->addDays(2);

    $sql = <<<SQL
INSERT INTO `departemen` (`kode_dept`, `nama_dept`) VALUES ('D001', 'Umum');
INSERT INTO `jam_kerja` (`kode_jam_kerja`, `nama_jam_kerja`, `awal_jam_masuk`, `jam_masuk`, `akhir_jam_masuk`, `jam_pulang`) VALUES
('JK01', 'Pagi', '07:30:00', '08:00:00', '08:30:00', '17:00:00');
INSERT INTO `pegawai` (`nip`, `nama_lengkap`, `jabatan`, `foto`, `kode_dept`, `no_hp`, `password`, `remember_token`) VALUES
('{$nip}', 'Pegawai Jendela', 'Staf', NULL, 'D001', '08123456789', NULL, NULL);
INSERT INTO `konfigurasi_jamkerja` (`nip`, `hari`, `kode_jam_kerja`) VALUES
('{$nip}', 'Senin', 'JK01'), ('{$nip}', 'Selasa', 'JK01'), ('{$nip}', 'Rabu', 'JK01');
INSERT INTO `presensi` (`id`, `nip`, `tgl_presensi`, `jam_in`, `jam_out`, `foto_in`, `foto_out`, `lokasi_in`, `lokasi_out`, `kode_jam_kerja`, `status`, `kode_cuti`) VALUES
(1, '{$nip}', '{$senin->toDateString()}', '08:00:00', '17:00:00', NULL, NULL, NULL, NULL, 'JK01', 'h', NULL),
(2, '{$nip}', '{$selasa->toDateString()}', '08:00:00', '17:00:00', NULL, NULL, NULL, NULL, 'JK01', 'h', NULL),
(3, '{$nip}', '{$rabu->toDateString()}', '08:00:00', '17:00:00', NULL, NULL, NULL, NULL, 'JK01', 'h', NULL);
SQL;
    $path = tulisDumpLama($sql);

    try {
        $laporan = app(ImportDataLamaAction::class)->run(
            $path,
            $senin->toDateString(),
            false,
            false,
            $selasa->toDateString(),
        );
    } finally {
        unlink($path);
    }

    expect(DB::table('presensi')->count())->toBe(2)
        ->and($laporan->jumlahBuang('di luar jendela'))->toBe(1);
});

test('jendela --since/--until menyaring pengajuan dengan aturan tumpang tindih', function () {
    lewatiBilaSkemaEtlBelumAda($this);

    $nip = '222222222222222222';
    $sejak = now()->subMonths(2)->startOfMonth()->toDateString();
    $sampai = now()->subMonth()->endOfMonth()->toDateString();
    $sebelum = CarbonImmutable::parse($sejak)->subDays(10);
    $melewati = CarbonImmutable::parse($sejak)->addDays(3);
    $dalam = CarbonImmutable::parse($sejak)->addDays(10);
    $setelah = CarbonImmutable::parse($sampai)->addDays(5);

    $sql = <<<SQL
INSERT INTO `departemen` (`kode_dept`, `nama_dept`) VALUES ('D001', 'Umum');
INSERT INTO `pegawai` (`nip`, `nama_lengkap`, `jabatan`, `foto`, `kode_dept`, `no_hp`, `password`, `remember_token`) VALUES
('{$nip}', 'Pegawai Pengajuan', 'Staf', NULL, 'D001', '08123456789', NULL, NULL);
INSERT INTO `pengajuan_cuti` (`kode_cuti`, `nip`, `tgl_cuti_dari`, `tgl_cuti_sampai`, `status`, `kode_cutii`, `keterangan`, `doc_sid`, `status_approved`) VALUES
('CU-1', '{$nip}', '{$sebelum->subDays(2)->toDateString()}', '{$sebelum->toDateString()}', 'c', 'C01', 'Sebelum jendela', NULL, '1'),
('CU-2', '{$nip}', '{$sebelum->toDateString()}', '{$melewati->toDateString()}', 'c', 'C01', 'Melewati batas', NULL, '1'),
('CU-3', '{$nip}', '{$dalam->toDateString()}', '{$dalam->addDays(2)->toDateString()}', 'c', 'C01', 'Dalam jendela', NULL, '1'),
('CU-4', '{$nip}', '{$setelah->toDateString()}', '{$setelah->addDays(2)->toDateString()}', 'c', 'C01', 'Setelah jendela', NULL, '1');
SQL;
    $path = tulisDumpLama($sql);

    try {
        $laporan = app(ImportDataLamaAction::class)->run($path, $sejak, false, false, $sampai);
    } finally {
        unlink($path);
    }

    expect(DB::table('pengajuan')->pluck('keterangan')->sort()->values()->all())
        ->toBe(['Dalam jendela', 'Melewati batas'])
        ->and($laporan->jumlahBuang('di luar jendela pengajuan'))->toBe(2);
});
