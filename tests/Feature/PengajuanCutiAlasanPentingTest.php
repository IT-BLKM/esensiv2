<?php

use App\Actions\Cuti\HitungSisaCutiAction;
use App\Models\Cuti;
use App\Models\JamKerja;
use App\Models\KonfigurasiJamKerja;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\Presensi;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 09:00:00', 'Asia/Jakarta'));
    config(['presensi.zona_waktu' => 'Asia/Jakarta']);
    $this->withoutVite();
    Storage::fake('local');

    $this->cutiTahunan = Cuti::factory()->create([
        'kode' => 'C01',
        'nama' => 'Cuti Tahunan',
        'maks_hari' => 12,
        'kuota' => 12,
        'maks_bawa' => 6,
    ]);
    $this->cutiAlasanPenting = Cuti::factory()->create([
        'kode' => 'C03',
        'nama' => 'Cuti Alasan Penting',
        'maks_hari' => 5,
        'kuota' => null,
        'maks_bawa' => 0,
    ]);

    $this->user = User::factory()->create(['role' => 'pegawai']);
    $this->pegawai = Pegawai::factory()->create(['user_id' => $this->user->id]);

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
            'id_pegawai' => $this->pegawai->id,
            'id_jam_kerja' => $shift->id,
            'hari' => $hari,
        ]);
    }

    // 5 hari kerja: 23–27 November 2026.
    $this->payloadLimaHari = fn (array $overrides = []) => array_merge([
        'jenis' => 'cuti',
        'id_cuti' => $this->cutiAlasanPenting->id,
        'tanggal_mulai' => '2026-11-23',
        'tanggal_berakhir' => '2026-11-27',
        'keterangan' => 'Keperluan keluarga mendesak',
        'lampiran' => UploadedFile::fake()->create('surat.pdf', 50, 'application/pdf'),
    ], $overrides);

    // 7 hari kerja: 23 November – 1 Desember 2026.
    $this->payloadTujuhHari = fn (array $overrides = []) => array_merge([
        'jenis' => 'cuti',
        'id_cuti' => $this->cutiAlasanPenting->id,
        'tanggal_mulai' => '2026-11-23',
        'tanggal_berakhir' => '2026-12-01',
        'keterangan' => 'Keperluan keluarga mendesak',
        'lampiran' => UploadedFile::fake()->create('surat.pdf', 50, 'application/pdf'),
    ], $overrides);
});

it('explains the five day limit and the annual cuti deduction on the form', function () {
    $this->actingAs($this->user)->get(route('pengajuan.create'))
        ->assertOk()
        ->assertSee('id="blok-alasan-penting"', false)
        ->assertSee('Lebih dari 5 hari memotong Cuti Tahunan')
        ->assertSee('Cuti Alasan Penting maksimal 5 hari kerja per pengajuan');
});

it('accepts a five working day request without touching the annual quota', function () {
    $this->actingAs($this->user)
        ->post(route('pengajuan.store'), ($this->payloadLimaHari)())
        ->assertRedirect(route('pengajuan.index'))
        ->assertSessionHasNoErrors();

    $pengajuan = Pengajuan::query()->latest('id')->firstOrFail();

    expect($pengajuan->status)->toBe('pending')
        ->and($pengajuan->id_cuti)->toBe($this->cutiAlasanPenting->id);

    $hitung = app(HitungSisaCutiAction::class);

    expect($hitung($this->pegawai, $this->cutiTahunan, 2026)['totalTersedia'])->toBe(12)
        ->and($hitung($this->pegawai, $this->cutiAlasanPenting, 2026)['totalTersedia'])->toBe(5);
});

it('accepts a seven working day request when the annual quota covers the excess', function () {
    $this->actingAs($this->user)
        ->post(route('pengajuan.store'), ($this->payloadTujuhHari)())
        ->assertRedirect(route('pengajuan.index'))
        ->assertSessionHasNoErrors();

    expect(Pengajuan::query()->latest('id')->firstOrFail()->status)->toBe('pending');
});

it('rejects a seven working day request when the annual quota does not cover the excess', function () {
    $this->cutiTahunan->update(['kuota' => 1]);

    $this->actingAs($this->user)
        ->postJson(route('pengajuan.store'), ($this->payloadTujuhHari)())
        ->assertUnprocessable()
        ->assertJsonValidationErrors('tanggal_berakhir');

    $this->assertDatabaseCount('pengajuan', 0);
});

it('splits the excess into an approved annual cuti request on approval', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $pengajuan = Pengajuan::factory()->create([
        'id_pegawai' => $this->pegawai->id,
        'id_cuti' => $this->cutiAlasanPenting->id,
        'tanggal_mulai' => '2026-11-23',
        'tanggal_berakhir' => '2026-12-01',
        'jenis' => 'cuti',
        'keterangan' => 'Keperluan keluarga mendesak',
        'status' => 'pending',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.approve', $pengajuan))
        ->assertRedirect(route('admin.pengajuan.show', $pengajuan))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    expect((string) session('success'))->toContain('Pemotongan Cuti Tahunan dicatat');

    $induk = $pengajuan->fresh();
    $anak = Pengajuan::query()->where('id_pengajuan_induk', $induk->id)->firstOrFail();

    expect($induk->status)->toBe('approved')
        ->and($anak->status)->toBe('approved')
        ->and($anak->id_cuti)->toBe($this->cutiTahunan->id)
        ->and($anak->jenis)->toBe('cuti')
        ->and($anak->tanggal_mulai)->toBe('2026-11-30')
        ->and($anak->tanggal_berakhir)->toBe('2026-12-01');

    $presensiInduk = Presensi::query()->where('id_pengajuan', $induk->id)->orderBy('tgl_presensi')->get();
    $presensiAnak = Presensi::query()->where('id_pengajuan', $anak->id)->orderBy('tgl_presensi')->get();

    expect($presensiInduk)->toHaveCount(5)
        ->and($presensiAnak)->toHaveCount(2)
        ->and($presensiAnak->pluck('tgl_presensi')->all())->toBe(['2026-11-30', '2026-12-01'])
        ->and($presensiAnak->pluck('status')->unique()->all())->toBe(['cuti']);

    $hitung = app(HitungSisaCutiAction::class);
    $tahunan = $hitung($this->pegawai, $this->cutiTahunan, 2026);

    expect($tahunan['terpakai'])->toBe(2)
        ->and($tahunan['totalTersedia'])->toBe(10);
});

it('keeps a five working day approval in a single request', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $pengajuan = Pengajuan::factory()->create([
        'id_pegawai' => $this->pegawai->id,
        'id_cuti' => $this->cutiAlasanPenting->id,
        'tanggal_mulai' => '2026-11-23',
        'tanggal_berakhir' => '2026-11-27',
        'jenis' => 'cuti',
        'status' => 'pending',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.approve', $pengajuan))
        ->assertRedirect(route('admin.pengajuan.show', $pengajuan))
        ->assertSessionHasNoErrors();

    expect(Presensi::query()->where('id_pengajuan', $pengajuan->id)->count())->toBe(5)
        ->and(Pengajuan::query()->where('id_pengajuan_induk', $pengajuan->id)->count())->toBe(0)
        ->and(app(HitungSisaCutiAction::class)($this->pegawai, $this->cutiTahunan, 2026)['terpakai'])->toBe(0);
});

it('refuses approval when the annual quota shrank after the request was sent', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $pengajuan = Pengajuan::factory()->create([
        'id_pegawai' => $this->pegawai->id,
        'id_cuti' => $this->cutiAlasanPenting->id,
        'tanggal_mulai' => '2026-11-23',
        'tanggal_berakhir' => '2026-12-01',
        'jenis' => 'cuti',
        'status' => 'pending',
    ]);

    $this->cutiTahunan->update(['kuota' => 1]);

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.approve', $pengajuan))
        ->assertRedirect()
        ->assertSessionHasErrors('pengajuan');

    $pengajuan->refresh();

    expect($pengajuan->status)->toBe('pending')
        ->and(Presensi::query()->where('id_pengajuan', $pengajuan->id)->count())->toBe(0)
        ->and(Pengajuan::query()->where('id_pengajuan_induk', $pengajuan->id)->count())->toBe(0);
});

it('warns the admin on the detail page before approval', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $pengajuan = Pengajuan::factory()->create([
        'id_pegawai' => $this->pegawai->id,
        'id_cuti' => $this->cutiAlasanPenting->id,
        'tanggal_mulai' => '2026-11-23',
        'tanggal_berakhir' => '2026-12-01',
        'jenis' => 'cuti',
        'status' => 'pending',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.pengajuan.show', $pengajuan))
        ->assertOk()
        ->assertSee('Melebihi batas Cuti Alasan Penting')
        ->assertSee('5 hari pertama memakai Cuti Alasan Penting');
});

it('deletes the annual cuti request and its presensi when the parent approval is cancelled', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $pengajuan = Pengajuan::factory()->create([
        'id_pegawai' => $this->pegawai->id,
        'id_cuti' => $this->cutiAlasanPenting->id,
        'tanggal_mulai' => '2026-11-23',
        'tanggal_berakhir' => '2026-12-01',
        'jenis' => 'cuti',
        'status' => 'pending',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.approve', $pengajuan))
        ->assertSessionHasNoErrors();

    $anak = Pengajuan::query()->where('id_pengajuan_induk', $pengajuan->id)->firstOrFail();

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.cancel', $pengajuan))
        ->assertRedirect(route('admin.pengajuan.show', $pengajuan))
        ->assertSessionHasNoErrors();

    expect($pengajuan->fresh()->status)->toBe('pending')
        ->and(Pengajuan::query()->whereKey($anak->id)->exists())->toBeFalse()
        ->and(Presensi::query()->where('id_pengajuan', $pengajuan->id)->count())->toBe(0)
        ->and(Presensi::query()->where('id_pengajuan', $anak->id)->count())->toBe(0)
        ->and(app(HitungSisaCutiAction::class)($this->pegawai, $this->cutiTahunan, 2026)['terpakai'])->toBe(0);
});

it('refuses to cancel the annual cuti request on its own', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $pengajuan = Pengajuan::factory()->create([
        'id_pegawai' => $this->pegawai->id,
        'id_cuti' => $this->cutiAlasanPenting->id,
        'tanggal_mulai' => '2026-11-23',
        'tanggal_berakhir' => '2026-12-01',
        'jenis' => 'cuti',
        'status' => 'pending',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.approve', $pengajuan))
        ->assertSessionHasNoErrors();

    $anak = Pengajuan::query()->where('id_pengajuan_induk', $pengajuan->id)->firstOrFail();

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.cancel', $anak))
        ->assertSessionHasErrors('pengajuan');

    expect($anak->fresh()->status)->toBe('approved')
        ->and(Presensi::query()->where('id_pengajuan', $anak->id)->count())->toBe(2);
});

it('labels the annual cuti request as a c03 deduction in both lists and details', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $pengajuan = Pengajuan::factory()->create([
        'id_pegawai' => $this->pegawai->id,
        'id_cuti' => $this->cutiAlasanPenting->id,
        'tanggal_mulai' => '2026-11-23',
        'tanggal_berakhir' => '2026-12-01',
        'jenis' => 'cuti',
        'status' => 'pending',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.approve', $pengajuan))
        ->assertSessionHasNoErrors();

    $anak = Pengajuan::query()->where('id_pengajuan_induk', $pengajuan->id)->firstOrFail();

    $this->actingAs($admin)
        ->get(route('admin.pengajuan.index', ['status' => '']))
        ->assertOk()
        ->assertSee('Potongan C03');

    $this->actingAs($this->user)
        ->get(route('pengajuan.index', ['status' => '']))
        ->assertOk()
        ->assertSee('Potongan C03');

    $this->actingAs($admin)
        ->get(route('admin.pengajuan.show', $anak))
        ->assertOk()
        ->assertSee('Pemotongan Cuti Tahunan');

    $this->actingAs($this->user)
        ->get(route('pengajuan.show', $anak))
        ->assertOk()
        ->assertSee('Pemotongan Cuti Tahunan');
});
