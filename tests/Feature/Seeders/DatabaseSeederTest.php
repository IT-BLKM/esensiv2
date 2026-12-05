<?php

use App\Models\HariLibur;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

uses(LazilyRefreshDatabase::class);

test('seeds a known admin account with a hashed password', function () {
    $this->seed();

    $table = Schema::hasTable('user') ? 'user' : 'users';
    $namaColumn = Schema::hasColumn($table, 'nama') ? 'nama' : 'name';

    $this->assertDatabaseHas($table, [
        'email' => 'admin@esensi.test',
        $namaColumn => 'Administrator',
    ]);

    $admin = DB::table($table)->where('email', 'admin@esensi.test')->first();

    expect($admin)->not->toBeNull()
        ->and(Hash::check('password', $admin->password))->toBeTrue();
});

test('office location is configurable through config/presensi.php', function () {
    expect(config('presensi.latitude'))->toBeString()
        ->and(config('presensi.longitude'))->toBeString()
        ->and(config('presensi.radius'))->toBeInt()
        ->and(config('presensi.radius'))->toBeGreaterThan(0);
});

test('seeds the full development dataset when all migrations are available', function () {
    $this->seed();

    if (! Schema::hasTable('pegawai') || ! Schema::hasTable('cuti')) {
        $this->markTestSkipped('Migration tabel turunan belum tersedia di branch ini.');
    }

    $this->assertDatabaseCount('departemen', 5);
    $this->assertDatabaseCount('jam_kerja', 4);
    $this->assertDatabaseCount('hari_libur', 21);
    $this->assertDatabaseCount('tunjangan_tingkat', 7);
    $this->assertDatabaseCount('pegawai', 50);
    $this->assertDatabaseCount('cuti', 6);
    $this->assertDatabaseCount('user', 52);
    $this->assertDatabaseHas('jam_kerja', ['kode' => 'JWFH', 'wfh' => true]);
    $this->assertDatabaseCount('konfigurasi_jam_kerja', 254);
    $this->assertDatabaseCount('saldo_cuti', 350);
    // Jumlah baris mengikuti jendela riwayat seeder (awal bulan - 2 bulan s/d
    // kemarin), bukan angka tetap: pada tanggal 1 bulan berjalan isinya masih
    // dua bulan penuh sehingga angka tetap 3000 gagal di awal bulan.
    $zona = (string) config('presensi.zona_waktu', 'Asia/Jakarta');
    $riwayatMulai = CarbonImmutable::now($zona)->startOfDay()->startOfMonth()->subMonths(2);
    $riwayatAkhir = CarbonImmutable::now($zona)->startOfDay()->subDay();
    $libur = array_fill_keys(HariLibur::dalamRentang($riwayatMulai, $riwayatAkhir), true);
    $hariKerjaRiwayat = 0;

    for ($tanggal = $riwayatMulai; $tanggal->lte($riwayatAkhir); $tanggal = $tanggal->addDay()) {
        if (! $tanggal->isWeekend() && ! isset($libur[$tanggal->toDateString()])) {
            $hariKerjaRiwayat++;
        }
    }

    expect($hariKerjaRiwayat)->toBeGreaterThan(0)
        ->and(DB::table('presensi')->count())->toBeGreaterThanOrEqual(50 * $hariKerjaRiwayat)
        ->and(DB::table('pengajuan')->count())->toBeGreaterThanOrEqual(500)
        ->and(DB::table('penggantian_keterlambatan')->count())->toBeGreaterThanOrEqual(100);

    // Keputusan #7: 12/90/90, maks_bawa 6 hanya untuk C01. C03 berbatas
    // 5 hari per pengajuan tanpa kuota tahunan (#174).
    $this->assertDatabaseHas('cuti', ['kode' => 'C01', 'maks_hari' => 12, 'kuota' => 12, 'maks_bawa' => 6]);
    $this->assertDatabaseHas('cuti', ['kode' => 'C02', 'maks_hari' => 90, 'kuota' => 90, 'maks_bawa' => 0]);
    $this->assertDatabaseHas('cuti', ['kode' => 'C03', 'maks_hari' => 5, 'kuota' => null, 'maks_bawa' => 0]);
    $this->assertDatabaseHas('cuti', ['kode' => 'C04', 'maks_hari' => 90, 'kuota' => 90, 'maks_bawa' => 0]);
    $this->assertDatabaseHas('cuti', ['kode' => 'C05', 'nama' => 'Cuti Sakit', 'maks_hari' => null, 'kuota' => null, 'maks_bawa' => 0]);
    $this->assertDatabaseHas('cuti', ['kode' => 'C06', 'nama' => 'Izin', 'maks_hari' => 2, 'kuota' => 2, 'maks_bawa' => 0]);

    // Akun pegawai utama dan akun tanpa data pegawai untuk uji peringatan.
    $this->assertDatabaseHas('user', ['email' => 'pegawai@esensi.test', 'role' => 'pegawai']);
    $this->assertDatabaseHas('user', ['email' => 'tanpa-pegawai@esensi.test', 'role' => 'pegawai']);
    $this->assertDatabaseHas('pegawai', ['nip' => '199302032022031001', 'nama' => 'Budi Santoso']);
    $this->assertDatabaseHas('pengajuan', ['status' => 'pending', 'jenis' => 'cuti']);
    $this->assertDatabaseHas('pengajuan', ['status' => 'approved', 'jenis' => 'dl', 'mode_dl' => 'setengah']);

    $sekarang = CarbonImmutable::now((string) config('presensi.zona_waktu', 'Asia/Jakarta'))->startOfDay();
    $awalBulanLalu = $sekarang->startOfMonth()->subMonth();
    $akhirBulanLalu = $awalBulanLalu->endOfMonth();
    $hariKerjaBulanLalu = [];
    $hariLibur = array_fill_keys(HariLibur::dalamRentang($awalBulanLalu, $akhirBulanLalu), true);

    for ($tanggal = $awalBulanLalu; $tanggal->lte($akhirBulanLalu); $tanggal = $tanggal->addDay()) {
        if (! $tanggal->isWeekend() && ! isset($hariLibur[$tanggal->toDateString()])) {
            $hariKerjaBulanLalu[] = $tanggal->toDateString();
        }
    }

    // Bulan kalender sebelumnya penuh: setiap pegawai punya baris di semua hari kerja.
    expect($hariKerjaBulanLalu)->not->toBeEmpty();

    foreach ($hariKerjaBulanLalu as $tanggal) {
        expect(DB::table('presensi')->where('tgl_presensi', $tanggal)->count())->toBe(50);
    }

    // 'dl' penuh hanya muncul di bulan genap (pola seeder mengikat paritas
    // index+hariKe), jadi per bulan lalu hanya 'cuti'/'hadir'/'sakit' yang
    // dijamin ada. Empat status dituntut pada seluruh jendela riwayat, yang
    // selalu memuat satu bulan genap penuh.
    $statusBulanLalu = DB::table('presensi')
        ->whereBetween('tgl_presensi', [$awalBulanLalu->toDateString(), $akhirBulanLalu->toDateString()])
        ->pluck('status')
        ->unique()
        ->sort()
        ->values()
        ->all();

    expect($statusBulanLalu)
        ->toContain('cuti')
        ->toContain('hadir')
        ->toContain('sakit');

    $perPegawai = DB::table('presensi')
        ->whereBetween('tgl_presensi', [$awalBulanLalu->toDateString(), $akhirBulanLalu->toDateString()])
        ->get(['id_pegawai', 'status'])
        ->groupBy('id_pegawai');

    expect($perPegawai)->toHaveCount(50);

    foreach ($perPegawai as $baris) {
        $jenis = collect($baris)->pluck('status')->unique()->sort()->values()->all();

        expect($jenis)
            ->toContain('cuti')
            ->toContain('hadir')
            ->toContain('sakit');
    }

    $statusRiwayat = DB::table('presensi')
        ->pluck('status')
        ->unique()
        ->sort()
        ->values()
        ->all();

    expect($statusRiwayat)->toBe(['cuti', 'dl', 'hadir', 'sakit']);

    $perPegawaiRiwayat = DB::table('presensi')
        ->get(['id_pegawai', 'status'])
        ->groupBy('id_pegawai');

    expect($perPegawaiRiwayat)->toHaveCount(50);

    foreach ($perPegawaiRiwayat as $baris) {
        $jenis = collect($baris)->pluck('status')->unique()->sort()->values()->all();

        expect($jenis)->toBe(['cuti', 'dl', 'hadir', 'sakit']);
    }

    // Riwayat mencakup semua bulan yang sudah memiliki hari kerja lampau.
    $bulanTersedia = DB::table('presensi')
        ->pluck('tgl_presensi')
        ->map(fn (string $tanggal): string => substr($tanggal, 0, 7))
        ->unique();

    for ($mundur = 0; $mundur < 3; $mundur++) {
        $bulan = $sekarang->startOfMonth()->subMonths($mundur);

        if ($bulan->startOfMonth()->lte($sekarang->subDay())) {
            expect($bulanTersedia)->toContain($bulan->format('Y-m'));
        }
    }
});

test('seeder can be run twice without creating duplicate demo data', function () {
    $this->seed();

    $jumlahPresensi = DB::table('presensi')->count();
    $jumlahPengajuan = DB::table('pengajuan')->count();
    $jumlahPenggantian = DB::table('penggantian_keterlambatan')->count();

    $this->seed();

    $this->assertDatabaseCount('departemen', 5);
    $this->assertDatabaseCount('jam_kerja', 4);
    $this->assertDatabaseCount('hari_libur', 21);
    $this->assertDatabaseCount('tunjangan_tingkat', 7);
    $this->assertDatabaseCount('pegawai', 50);
    $this->assertDatabaseCount('user', 52);
    $this->assertDatabaseCount('konfigurasi_jam_kerja', 254);
    $this->assertDatabaseCount('saldo_cuti', 350);

    expect(DB::table('presensi')->count())->toBe($jumlahPresensi)
        ->and(DB::table('pengajuan')->count())->toBe($jumlahPengajuan)
        ->and(DB::table('penggantian_keterlambatan')->count())->toBe($jumlahPenggantian);
});

test('seeded pegawai uses the known demo password', function () {
    $this->seed();

    $pegawai = DB::table('user')->where('email', 'pegawai@esensi.test')->first();

    expect($pegawai)->not->toBeNull()
        ->and(Hash::check('password', $pegawai->password))->toBeTrue();
});

test('production seeding only creates master data without demo accounts', function () {
    $this->app['env'] = 'production';

    (new DatabaseSeeder)->run();

    $this->assertDatabaseCount('departemen', 5);
    $this->assertDatabaseCount('cuti', 6);
    $this->assertDatabaseCount('hari_libur', 21);
    $this->assertDatabaseCount('tunjangan_tingkat', 7);
    $this->assertDatabaseCount('user', 0);
    $this->assertDatabaseCount('pegawai', 0);
    $this->assertDatabaseCount('pengajuan', 0);
});
