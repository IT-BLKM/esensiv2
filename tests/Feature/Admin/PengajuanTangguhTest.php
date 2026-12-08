<?php

use App\Actions\Cuti\HitungSisaCutiAction;
use App\Actions\Cuti\RolloverSaldoCutiAction;
use App\Models\Cuti;
use App\Models\JamKerja;
use App\Models\KonfigurasiJamKerja;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\Presensi;
use App\Models\SaldoCuti;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

/*
 * Penangguhan Cuti Tahunan (issue #176):
 * - hanya C01 induk yang approved dan belum melewati periode berjalan;
 * - hari ditangguhkan masuk saldo_cuti berflag ditangguhkan (tanpa batas
 *   maks_bawa) dan mengurangi sisa + rollover tahun asal supaya tidak dobel;
 * - pengembalian membuat ulang presensi dan mengosongkan saldo ditangguhkan.
 */
beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-11-09 09:00:00', 'Asia/Jakarta'));
    config(['presensi.zona_waktu' => 'Asia/Jakarta']);
});

function adminPenangguh(): User
{
    return User::factory()->create(['role' => 'admin']);
}

/**
 * @return array{User, Pegawai}
 */
function pegawaiPenangguh(): array
{
    $user = User::factory()->create(['role' => 'pegawai']);

    return [$user, Pegawai::factory()->create(['user_id' => $user->id])];
}

function cutiPenangguh(string $kode = 'C01'): Cuti
{
    return Cuti::factory()->create([
        'kode' => $kode,
        'nama' => $kode === 'C01' ? 'Cuti Tahunan' : 'Cuti '.$kode,
        'maks_hari' => $kode === 'C01' ? 12 : null,
        'kuota' => $kode === 'C01' ? 12 : null,
        'maks_bawa' => $kode === 'C01' ? 6 : 0,
    ]);
}

function jadwalkanPenangguh(Pegawai $pegawai): void
{
    $shift = JamKerja::factory()->create([
        'kode' => 'JK01',
        'nama' => 'Shift Pagi',
        'awal_masuk' => '07:00:00',
        'jam_masuk' => '07:30:00',
        'akhir_masuk' => '09:30:00',
        'jam_pulang' => '16:00:00',
    ]);

    foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'] as $hari) {
        KonfigurasiJamKerja::factory()->create([
            'id_pegawai' => $pegawai->id,
            'id_jam_kerja' => $shift->id,
            'hari' => $hari,
        ]);
    }
}

/**
 * @param  array<string, mixed>  $atribut
 */
function pengajuanPenangguh(Pegawai $pegawai, Cuti $cuti, array $atribut = []): Pengajuan
{
    return Pengajuan::factory()->create(array_merge([
        'id_pegawai' => $pegawai->id,
        'id_cuti' => $cuti->id,
        'tanggal_mulai' => '2026-11-09', // Senin
        'tanggal_berakhir' => '2026-11-20', // Jumat
        'jenis' => 'cuti',
        'keterangan' => 'Keperluan keluarga',
        'status' => 'pending',
        'disetujui_oleh' => null,
        'disetujui_pada' => null,
        'catatan' => null,
    ], $atribut));
}

/**
 * Setujui lewat panel admin (membuat 10 baris presensi) lalu tangguhkan.
 */
function setujuiLaluTangguhkan(
    User $admin,
    Pengajuan $pengajuan,
    string $alasan = 'Perjalanan dinas mendadak.',
): Pengajuan {
    test()->actingAs($admin)
        ->post(route('admin.pengajuan.approve', $pengajuan))
        ->assertSessionHas('success');

    test()->actingAs($admin)
        ->post(route('admin.pengajuan.tangguhkan', $pengajuan), ['alasan' => $alasan])
        ->assertSessionHasNoErrors();

    return $pengajuan->refresh();
}

it('defers an approved annual leave and carries every day into the deferred balance', function () {
    $admin = adminPenangguh();
    [, $pegawai] = pegawaiPenangguh();
    jadwalkanPenangguh($pegawai);
    $c01 = cutiPenangguh();
    $pengajuan = pengajuanPenangguh($pegawai, $c01);

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.approve', $pengajuan))
        ->assertSessionHas('success');

    expect(Presensi::query()->where('id_pengajuan', $pengajuan->id)->count())->toBe(10);

    $this->actingAs($admin)
        ->get(route('admin.pengajuan.show', $pengajuan))
        ->assertOk()
        ->assertSee('Tangguhkan cuti');

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.tangguhkan', $pengajuan), [
            'alasan' => 'Perjalanan dinas mendadak.',
        ])
        ->assertRedirect(route('admin.pengajuan.show', $pengajuan))
        ->assertSessionHasNoErrors();

    $pengajuan->refresh();

    expect($pengajuan->status)->toBe('ditangguhkan')
        ->and($pengajuan->alasan_tangguh)->toBe('Perjalanan dinas mendadak.')
        ->and($pengajuan->ditangguhkan_pada)->not->toBeNull()
        ->and(Presensi::query()->where('id_pengajuan', $pengajuan->id)->count())->toBe(0);

    $saldo = SaldoCuti::query()
        ->where('id_pegawai', $pegawai->id)
        ->where('id_cuti', $c01->id)
        ->where('tahun_sumber', 2026)
        ->where('ditangguhkan', true)
        ->first();

    expect($saldo?->saldo)->toBe(10);

    // Sisa tahun berjalan sudah dikurangi hari ditangguhkan.
    $sisa2026 = app(HitungSisaCutiAction::class)($pegawai, $c01, 2026);

    expect($sisa2026['terpakai'])->toBe(0)
        ->and($sisa2026['ditangguhkan'])->toBe(10)
        ->and($sisa2026['sisaKuota'])->toBe(2)
        ->and($sisa2026['totalTersedia'])->toBe(2)
        ->and($sisa2026['maksBawaTahunDepan'])->toBe(2);

    // Rollover tidak dobel: 2 hari, sehingga 2027 = 12 + 2 + 10 = 24.
    $rollover = app(RolloverSaldoCutiAction::class)($pegawai, $c01, 2027);

    expect($rollover?->saldo)->toBe(2);

    $sisa2027 = app(HitungSisaCutiAction::class)($pegawai, $c01, 2027);

    expect($sisa2027['totalTersedia'])->toBe(24)
        ->and(collect($sisa2027['tabungan'])->where('ditangguhkan', true)->sum('saldo'))->toBe(10);

    $this->actingAs($admin)
        ->get(route('admin.pengajuan.show', $pengajuan))
        ->assertOk()
        ->assertSee('Ditangguhkan')
        ->assertSee('Perjalanan dinas mendadak.')
        ->assertSee('Kembalikan pengajuan');
});

it('restores the presensi and clears the deferred balance when the deferral is cancelled', function () {
    $admin = adminPenangguh();
    [, $pegawai] = pegawaiPenangguh();
    jadwalkanPenangguh($pegawai);
    $c01 = cutiPenangguh();
    $pengajuan = pengajuanPenangguh($pegawai, $c01);

    setujuiLaluTangguhkan($admin, $pengajuan);

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.batalTangguhan', $pengajuan))
        ->assertRedirect(route('admin.pengajuan.show', $pengajuan))
        ->assertSessionHasNoErrors();

    $pengajuan->refresh();

    expect($pengajuan->status)->toBe('approved')
        ->and($pengajuan->ditangguhkan_pada)->toBeNull()
        ->and($pengajuan->alasan_tangguh)->toBeNull()
        ->and(Presensi::query()->where('id_pengajuan', $pengajuan->id)->count())->toBe(10)
        ->and(SaldoCuti::query()->where('id_pegawai', $pegawai->id)->where('ditangguhkan', true)->exists())
        ->toBeFalse();

    $sisa = app(HitungSisaCutiAction::class)($pegawai, $c01, 2026);

    expect($sisa['terpakai'])->toBe(10)
        ->and($sisa['ditangguhkan'])->toBe(0)
        ->and($sisa['totalTersedia'])->toBe(2);
});

it('requires an alasan when deferring', function () {
    $admin = adminPenangguh();
    [, $pegawai] = pegawaiPenangguh();
    jadwalkanPenangguh($pegawai);
    $c01 = cutiPenangguh();
    $pengajuan = pengajuanPenangguh($pegawai, $c01, ['status' => 'approved']);

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.tangguhkan', $pengajuan))
        ->assertSessionHasErrors(['alasan' => 'Alasan penangguhan wajib diisi.']);

    expect($pengajuan->refresh()->status)->toBe('approved');
});

it('forbids pegawai from deferring a leave', function () {
    [$user, $pegawai] = pegawaiPenangguh();
    $c01 = cutiPenangguh();
    $pengajuan = pengajuanPenangguh($pegawai, $c01, ['status' => 'approved']);

    $this->actingAs($user)
        ->post(route('admin.pengajuan.tangguhkan', $pengajuan), ['alasan' => 'Saya mau sendiri.'])
        ->assertRedirect('/dashboard')
        ->assertSessionHas('warning', 'Halaman ini hanya untuk akun admin.');

    expect($pengajuan->refresh()->status)->toBe('approved');
});

it('rejects deferring a leave that is not yet approved', function () {
    $admin = adminPenangguh();
    [, $pegawai] = pegawaiPenangguh();
    $c01 = cutiPenangguh();
    $pengajuan = pengajuanPenangguh($pegawai, $c01);

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.tangguhkan', $pengajuan), ['alasan' => 'Mendadak.'])
        ->assertSessionHasErrors([
            'pengajuan' => 'Hanya pengajuan yang sudah disetujui yang dapat ditangguhkan.',
        ]);

    expect($pengajuan->refresh()->status)->toBe('pending');
});

it('rejects deferring a leave type other than annual leave', function () {
    $admin = adminPenangguh();
    [, $pegawai] = pegawaiPenangguh();
    $c05 = cutiPenangguh('C05');
    $pengajuan = pengajuanPenangguh($pegawai, $c05, ['status' => 'approved']);

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.tangguhkan', $pengajuan), ['alasan' => 'Sakit.'])
        ->assertSessionHasErrors([
            'pengajuan' => 'Hanya pengajuan Cuti Tahunan (C01) yang dapat ditangguhkan.',
        ]);

    expect($pengajuan->refresh()->status)->toBe('approved');
});

it('rejects deferring an annual leave whose period has passed', function () {
    $admin = adminPenangguh();
    [, $pegawai] = pegawaiPenangguh();
    $c01 = cutiPenangguh();
    $pengajuan = pengajuanPenangguh($pegawai, $c01, [
        'tanggal_mulai' => '2026-11-02',
        'tanggal_berakhir' => '2026-11-06',
        'status' => 'approved',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.tangguhkan', $pengajuan), ['alasan' => 'Terlambat.'])
        ->assertSessionHasErrors([
            'pengajuan' => 'Tidak bisa ditangguhkan: periode cuti sudah berlalu. '
                .'Penangguhan hanya berlaku sebelum atau selama periode berjalan.',
        ]);

    expect($pengajuan->refresh()->status)->toBe('approved');
});

it('rejects deferring the C03 deduction row on its own', function () {
    $admin = adminPenangguh();
    [, $pegawai] = pegawaiPenangguh();
    $c01 = cutiPenangguh();
    $induk = pengajuanPenangguh($pegawai, $c01, ['status' => 'approved']);
    $potongan = pengajuanPenangguh($pegawai, $c01, [
        'id_pengajuan_induk' => $induk->id,
        'status' => 'approved',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.tangguhkan', $potongan), ['alasan' => 'Mendadak.'])
        ->assertSessionHasErrors([
            'pengajuan' => 'Pengajuan ini bagian dari pemotongan Cuti Tahunan pada pengajuan C03. '
                .'Tidak dapat ditangguhkan sendirian.',
        ]);

    expect($potongan->refresh()->status)->toBe('approved');
});

it('keeps the deferral when restoring is blocked by new attendance', function () {
    $admin = adminPenangguh();
    [, $pegawai] = pegawaiPenangguh();
    jadwalkanPenangguh($pegawai);
    $c01 = cutiPenangguh();
    $pengajuan = pengajuanPenangguh($pegawai, $c01);

    setujuiLaluTangguhkan($admin, $pengajuan);

    Presensi::factory()->create([
        'id_pegawai' => $pegawai->id,
        'id_jam_kerja' => null,
        'id_pengajuan' => null,
        'tgl_presensi' => '2026-11-10',
        'jam_masuk' => '07:31:00',
        'jam_keluar' => '16:00:00',
        'foto_masuk' => null,
        'foto_keluar' => null,
        'koordinat_masuk' => null,
        'koordinat_keluar' => null,
        'status' => 'hadir',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.batalTangguhan', $pengajuan))
        ->assertSessionHasErrors([
            'pengajuan' => 'Tidak bisa dikembalikan: sudah ada presensi hadir pada 10/11/2026. '
                .'Perbaiki data presensi tersebut terlebih dahulu.',
        ]);

    expect($pengajuan->refresh()->status)->toBe('ditangguhkan');
});

it('rejects restoring a leave that is not deferred', function () {
    $admin = adminPenangguh();
    [, $pegawai] = pegawaiPenangguh();
    $c01 = cutiPenangguh();
    $pengajuan = pengajuanPenangguh($pegawai, $c01, ['status' => 'approved']);

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.batalTangguhan', $pengajuan))
        ->assertSessionHasErrors([
            'pengajuan' => 'Hanya pengajuan yang sedang ditangguhkan yang dapat dikembalikan.',
        ]);
});

it('filters the admin list by deferred status', function () {
    $admin = adminPenangguh();
    [, $pegawai] = pegawaiPenangguh();
    jadwalkanPenangguh($pegawai);
    $c01 = cutiPenangguh();
    $pengajuan = pengajuanPenangguh($pegawai, $c01);

    setujuiLaluTangguhkan($admin, $pengajuan);

    $respons = $this->actingAs($admin)
        ->get(route('admin.pengajuan.index', ['status' => 'ditangguhkan']))
        ->assertOk()
        ->assertSee('Ditangguhkan');

    expect($respons->viewData('pengajuan')->pluck('id')->all())->toBe([$pengajuan->id]);

    $menunggu = $this->actingAs($admin)
        ->get(route('admin.pengajuan.index'));

    expect($menunggu->viewData('pengajuan')->pluck('id')->all())->toBe([]);
});

it('shows the deferral status, reason, and deferred balance to the employee', function () {
    $admin = adminPenangguh();
    [$user, $pegawai] = pegawaiPenangguh();
    jadwalkanPenangguh($pegawai);
    $c01 = cutiPenangguh();
    $pengajuan = pengajuanPenangguh($pegawai, $c01);

    setujuiLaluTangguhkan($admin, $pengajuan);

    $this->actingAs($user)
        ->get(route('pengajuan.show', $pengajuan))
        ->assertOk()
        ->assertSee('Ditangguhkan')
        ->assertSee('Perjalanan dinas mendadak.')
        ->assertSee('dibawa penuh ke tahun berikutnya');

    $this->actingAs($user)
        ->get(route('pengajuan.index'))
        ->assertOk()
        ->assertSeeText('Ditangguhkan tahun N (dibawa penuh ke 2027)');
});

it('splits a deferral that crosses the year boundary per calendar year', function () {
    $this->travelTo(CarbonImmutable::parse('2025-12-01 09:00:00', 'Asia/Jakarta'));

    $admin = adminPenangguh();
    [, $pegawai] = pegawaiPenangguh();
    jadwalkanPenangguh($pegawai);
    $c01 = cutiPenangguh();
    $pengajuan = pengajuanPenangguh($pegawai, $c01, [
        'tanggal_mulai' => '2025-12-29', // Senin
        'tanggal_berakhir' => '2026-01-05', // Senin
    ]);

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.approve', $pengajuan))
        ->assertSessionHas('success');

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.tangguhkan', $pengajuan), ['alasan' => 'Perpanjangan cuti'])
        ->assertSessionHasNoErrors();

    // 3 hari kerja di Desember 2025, 3 hari kerja di Januari 2026.
    expect(
        SaldoCuti::query()
            ->where('ditangguhkan', true)
            ->orderBy('tahun_sumber')
            ->pluck('saldo', 'tahun_sumber')
            ->all()
    )->toBe([2025 => 3, 2026 => 3]);

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.batalTangguhan', $pengajuan))
        ->assertSessionHasNoErrors();

    expect(SaldoCuti::query()->where('ditangguhkan', true)->exists())->toBeFalse();
});

it('does not overwrite an admin-entered balance when syncing a deferral', function () {
    $admin = adminPenangguh();
    [, $pegawai] = pegawaiPenangguh();
    jadwalkanPenangguh($pegawai);
    $c01 = cutiPenangguh();

    SaldoCuti::factory()->create([
        'id_pegawai' => $pegawai->id,
        'id_cuti' => $c01->id,
        'tahun_sumber' => 2026,
        'saldo' => 5,
        'ditangguhkan' => false,
        'sumber' => SaldoCuti::SUMBER_ADMIN,
    ]);

    $pengajuan = pengajuanPenangguh($pegawai, $c01);
    setujuiLaluTangguhkan($admin, $pengajuan);

    $baris = SaldoCuti::query()
        ->where('id_pegawai', $pegawai->id)
        ->where('id_cuti', $c01->id)
        ->where('tahun_sumber', 2026)
        ->where('ditangguhkan', false)
        ->first();

    expect($baris?->saldo)->toBe(5)
        ->and($baris?->sumber)->toBe(SaldoCuti::SUMBER_ADMIN);
});

it('recalculates only a system rollover row when a deferral is synced', function () {
    $admin = adminPenangguh();
    [, $pegawai] = pegawaiPenangguh();
    jadwalkanPenangguh($pegawai);
    $c01 = cutiPenangguh();

    SaldoCuti::factory()->create([
        'id_pegawai' => $pegawai->id,
        'id_cuti' => $c01->id,
        'tahun_sumber' => 2026,
        'saldo' => 6,
        'ditangguhkan' => false,
        'sumber' => SaldoCuti::SUMBER_ROLLOVER,
    ]);

    $pengajuan = pengajuanPenangguh($pegawai, $c01);
    setujuiLaluTangguhkan($admin, $pengajuan);

    $baris = SaldoCuti::query()
        ->where('id_pegawai', $pegawai->id)
        ->where('id_cuti', $c01->id)
        ->where('tahun_sumber', 2026)
        ->where('ditangguhkan', false)
        ->first();

    // 10 hari ditangguhkan → sisa kuota 2 → rollover dibetulkan jadi 2.
    expect($baris?->saldo)->toBe(2)
        ->and($baris?->sumber)->toBe(SaldoCuti::SUMBER_ROLLOVER);
});
