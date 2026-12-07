<?php

use App\Models\Cuti;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\Presensi;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-11-25 09:00:00', 'Asia/Jakarta'));
    config(['presensi.zona_waktu' => 'Asia/Jakarta']);
    Storage::fake('local');
});

/**
 * Akun ketua yang tertaut ke data pegawai (syarat wajib #177).
 *
 * @return array{User, Pegawai}
 */
function akunKetuaPersetujuan(): array
{
    $user = User::factory()->ketua()->create(['nama' => 'Ketua Persetujuan']);
    $pegawai = Pegawai::factory()->create(['user_id' => $user->id]);

    return [$user, $pegawai];
}

/**
 * @return array{User, Pegawai}
 */
function pemilikPengajuanPersetujuanKetua(): array
{
    $user = User::factory()->create(['nama' => 'Pemilik Pengajuan']);
    $pegawai = Pegawai::factory()->create(['user_id' => $user->id]);

    return [$user, $pegawai];
}

/**
 * @param  array<string, mixed>  $atribut
 */
function pengajuanPendingPersetujuanKetua(Pegawai $pegawai, array $atribut = []): Pengajuan
{
    return Pengajuan::factory()->sakit()->create(array_merge([
        'id_pegawai' => $pegawai->id,
        'tanggal_mulai' => '2026-11-20', // Jumat
        'tanggal_berakhir' => '2026-11-23', // Senin
        'status' => 'pending',
        'disetujui_oleh' => null,
        'disetujui_pada' => null,
        'catatan' => null,
    ], $atribut));
}

it('renders the ketua dashboard with the pengajuan waiting for a decision', function () {
    [$ketua] = akunKetuaPersetujuan();
    [, $pemilik] = pemilikPengajuanPersetujuanKetua();
    pengajuanPendingPersetujuanKetua($pemilik);

    $this->actingAs($ketua)->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Dashboard Ketua')
        ->assertSee($pemilik->nama)
        ->assertSee('Tinjau & putuskan')
        ->assertDontSee('Dashboard admin');
});

it('hides the admin master data menu from the ketua', function () {
    [$ketua] = akunKetuaPersetujuan();

    $this->actingAs($ketua)->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee(route('admin.pengajuan.index'), false)
        ->assertSee('Halaman Pegawai', false)
        ->assertSee(route('dashboard'), false)
        ->assertDontSee(route('admin.pegawai.index'), false)
        ->assertDontSee(route('admin.tukin.index'), false)
        ->assertDontSee('Departemen');
});

it('lets the ketua open the pengajuan list without the create button', function () {
    [$ketua] = akunKetuaPersetujuan();

    $this->actingAs($ketua)->get(route('admin.pengajuan.index'))
        ->assertOk()
        ->assertSee('Pengajuan')
        ->assertDontSee(route('admin.pengajuan.create'), false);
});

it('shows only the approve and reject forms to the ketua on a pending review page', function () {
    [$ketua] = akunKetuaPersetujuan();
    [, $pemilik] = pemilikPengajuanPersetujuanKetua();
    $pengajuan = pengajuanPendingPersetujuanKetua($pemilik);

    $this->actingAs($ketua)->get(route('admin.pengajuan.show', $pengajuan))
        ->assertOk()
        ->assertSee(route('admin.pengajuan.approve', $pengajuan), false)
        ->assertSee(route('admin.pengajuan.reject', $pengajuan), false);
});

it('hides the admin-only cancel and deferral actions from the ketua', function () {
    [$ketua] = akunKetuaPersetujuan();
    [, $pemilik] = pemilikPengajuanPersetujuanKetua();
    $cuti = Cuti::factory()->create([
        'kode' => 'C01',
        'nama' => 'Cuti Tahunan',
        'maks_hari' => 12,
        'kuota' => 12,
        'maks_bawa' => 6,
    ]);
    // Tanggal masih akan datang supaya kartu "Tangguhkan cuti" memang
    // dirender untuk admin — ketua harus menyembunyikannya lewat policy.
    $pengajuan = Pengajuan::factory()->approvedBy($ketua)->create([
        'id_pegawai' => $pemilik->id,
        'id_cuti' => $cuti->id,
        'jenis' => 'cuti',
        'tanggal_mulai' => '2026-12-28',
        'tanggal_berakhir' => '2026-12-31',
    ]);

    $this->actingAs($ketua)->get(route('admin.pengajuan.show', $pengajuan))
        ->assertOk()
        ->assertDontSee(route('admin.pengajuan.cancel', $pengajuan), false)
        ->assertDontSee(route('admin.pengajuan.tangguhkan', $pengajuan), false);
});

it('lets the ketua approve a pengajuan and records the ketua as the approver', function () {
    [$ketua] = akunKetuaPersetujuan();
    [$pemilikUser, $pemilik] = pemilikPengajuanPersetujuanKetua();
    $cuti = Cuti::factory()->create([
        'kode' => 'C01',
        'nama' => 'Cuti Tahunan',
        'maks_hari' => 12,
        'kuota' => 12,
        'maks_bawa' => 6,
    ]);
    $pengajuan = pengajuanPendingPersetujuanKetua($pemilik, [
        'jenis' => 'cuti',
        'id_cuti' => $cuti->id,
        'keterangan' => 'Keperluan keluarga',
    ]);

    $this->actingAs($ketua)
        ->post(route('admin.pengajuan.approve', $pengajuan), [
            'catatan_setujui' => 'Disetujui oleh ketua.',
        ])
        ->assertRedirect(route('admin.pengajuan.show', $pengajuan))
        ->assertSessionHas('success');

    $pengajuan->refresh();

    expect($pengajuan->status)->toBe('approved')
        ->and($pengajuan->disetujui_oleh)->toBe($ketua->id)
        ->and($pengajuan->disetujui_pada)->toBe('2026-11-25 09:00:00')
        ->and($pengajuan->catatan)->toBe('Disetujui oleh ketua.');

    // Nama penyetuju tampil di halaman pengajuan milik pegawai (histori).
    $this->actingAs($pemilikUser)
        ->get(route('pengajuan.show', $pengajuan))
        ->assertOk()
        ->assertSee('oleh Ketua Persetujuan');

    expect(Presensi::query()->where('id_pengajuan', $pengajuan->id)->count())->toBe(2);
});

it('does not let the ketua approve their own pengajuan', function () {
    [$ketua, $pegawaiKetua] = akunKetuaPersetujuan();
    $pengajuan = pengajuanPendingPersetujuanKetua($pegawaiKetua);

    $this->actingAs($ketua)
        ->post(route('admin.pengajuan.approve', $pengajuan))
        ->assertForbidden();

    expect($pengajuan->refresh()->status)->toBe('pending')
        ->and($pengajuan->disetujui_oleh)->toBeNull();
});

it('lets the ketua reject a pengajuan with the reason recorded', function () {
    [$ketua] = akunKetuaPersetujuan();
    [, $pemilik] = pemilikPengajuanPersetujuanKetua();
    $pengajuan = pengajuanPendingPersetujuanKetua($pemilik);

    $this->actingAs($ketua)
        ->post(route('admin.pengajuan.reject', $pengajuan), [
            'catatan_tolak' => 'Jadwal kegiatan bertabrakan.',
        ])
        ->assertRedirect(route('admin.pengajuan.show', $pengajuan))
        ->assertSessionHas('success');

    $pengajuan->refresh();

    expect($pengajuan->status)->toBe('rejected')
        ->and($pengajuan->disetujui_oleh)->toBe($ketua->id)
        ->and($pengajuan->catatan)->toBe('Jadwal kegiatan bertabrakan.')
        ->and(Presensi::query()->where('id_pengajuan', $pengajuan->id)->count())->toBe(0);
});

it('refuses pengajuan decisions from a pegawai', function () {
    [, $pemilik] = pemilikPengajuanPersetujuanKetua();
    $pengajuan = pengajuanPendingPersetujuanKetua($pemilik);

    $this->actingAs(User::factory()->create())
        ->post(route('admin.pengajuan.approve', $pengajuan))
        ->assertRedirect('/dashboard')
        ->assertSessionHas('warning');

    expect($pengajuan->fresh()->status)->toBe('pending');
});

it('forbids a ketua without a pegawai record from deciding a pengajuan', function () {
    $ketuaTanpaPegawai = User::factory()->ketua()->create();
    [, $pemilik] = pemilikPengajuanPersetujuanKetua();
    $pengajuan = pengajuanPendingPersetujuanKetua($pemilik);

    $this->actingAs($ketuaTanpaPegawai)
        ->post(route('admin.pengajuan.approve', $pengajuan))
        ->assertForbidden();

    expect($pengajuan->fresh()->status)->toBe('pending');
});
