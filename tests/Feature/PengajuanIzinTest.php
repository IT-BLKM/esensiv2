<?php

use App\Actions\Cuti\HitungSisaCutiAction;
use App\Models\Cuti;
use App\Models\HariLibur;
use App\Models\JamKerja;
use App\Models\KonfigurasiJamKerja;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\Presensi;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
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
    $this->izin = Cuti::factory()->create([
        'kode' => 'C06',
        'nama' => 'Izin',
        'maks_hari' => 2,
        'kuota' => 2,
        'maks_bawa' => 0,
    ]);

    $this->user = User::factory()->create(['role' => 'pegawai']);
    $this->pegawai = Pegawai::factory()->create(['user_id' => $this->user->id]);

    $this->payload = fn (array $overrides = []) => array_merge([
        'jenis' => 'cuti',
        'id_cuti' => $this->izin->id,
        'tanggal_mulai' => '2026-11-20',
        'tanggal_berakhir' => '2026-11-23',
        'keterangan' => 'Keperluan keluarga',
    ], $overrides);
});

function shiftIzin(): JamKerja
{
    return JamKerja::factory()->create([
        'kode' => 'JK01',
        'nama' => 'Shift Pagi',
        'awal_masuk' => '07:00:00',
        'jam_masuk' => '07:30:00',
        'akhir_masuk' => '09:30:00',
        'jam_pulang' => '16:00:00',
    ]);
}

function jadwalkanIzin(Pegawai $pegawai, JamKerja $shift): void
{
    foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'] as $hari) {
        KonfigurasiJamKerja::factory()->create([
            'id_pegawai' => $pegawai->id,
            'id_jam_kerja' => $shift->id,
            'hari' => $hari,
        ]);
    }
}

it('shows izin with its two-day annual quota on the form', function () {
    $this->actingAs($this->user)->get(route('pengajuan.create'))
        ->assertOk()
        ->assertSee('C06 — Izin (tersedia 2 hari)')
        ->assertSee('Izin memiliki kuota 2 hari per tahun')
        ->assertSee('tidak dapat dibawa ke tahun berikutnya');
});

it('accepts izin of two working days across a weekend and reduces the quota after approval', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    jadwalkanIzin($this->pegawai, shiftIzin());

    $this->actingAs($this->user)
        ->post(route('pengajuan.store'), ($this->payload)())
        ->assertRedirect(route('pengajuan.index'))
        ->assertSessionHasNoErrors();

    $pengajuan = Pengajuan::query()->latest('id')->firstOrFail();

    expect($pengajuan->jenis)->toBe('cuti')
        ->and($pengajuan->id_cuti)->toBe($this->izin->id);

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.approve', $pengajuan))
        ->assertRedirect(route('admin.pengajuan.show', $pengajuan));

    $presensi = Presensi::query()->where('id_pengajuan', $pengajuan->id)->get();

    expect($presensi)->toHaveCount(2)
        ->and($presensi->pluck('status')->unique()->all())->toBe(['cuti']);

    $sisa = app(HitungSisaCutiAction::class)($this->pegawai, $this->izin, 2026);

    expect($sisa['terpakai'])->toBe(2)
        ->and($sisa['totalTersedia'])->toBe(0)
        ->and($sisa['maksBawaTahunDepan'])->toBe(0);
});

it('rejects izin that exceeds the remaining quota', function () {
    $this->actingAs($this->user)
        ->postJson(route('pengajuan.store'), ($this->payload)([
            'tanggal_mulai' => '2026-11-23',
            'tanggal_berakhir' => '2026-11-25',
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('tanggal_berakhir');

    $this->assertDatabaseCount('pengajuan', 0);
});

it('does not count weekends as izin days', function () {
    $this->actingAs($this->user)
        ->post(route('pengajuan.store'), ($this->payload)())
        ->assertRedirect(route('pengajuan.index'))
        ->assertSessionHasNoErrors();

    expect(Pengajuan::query()->count())->toBe(1);
});

it('does not count national holidays as izin days', function () {
    HariLibur::factory()->create([
        'tanggal' => '2026-11-23',
        'nama' => 'Hari libur uji',
    ]);

    $this->actingAs($this->user)
        ->post(route('pengajuan.store'), ($this->payload)([
            'tanggal_mulai' => '2026-11-20',
            'tanggal_berakhir' => '2026-11-24',
        ]))
        ->assertRedirect(route('pengajuan.index'))
        ->assertSessionHasNoErrors();

    expect(Pengajuan::query()->count())->toBe(1);
});

it('does not reduce the annual cuti quota', function () {
    $pengajuan = Pengajuan::factory()->create([
        'id_pegawai' => $this->pegawai->id,
        'id_cuti' => $this->izin->id,
        'tanggal_mulai' => '2026-11-23',
        'tanggal_berakhir' => '2026-11-24',
        'jenis' => 'cuti',
        'status' => 'approved',
    ]);

    Presensi::factory()->create([
        'id_pegawai' => $this->pegawai->id,
        'id_pengajuan' => $pengajuan->id,
        'tgl_presensi' => '2026-11-23',
        'status' => 'cuti',
    ]);

    $hitung = app(HitungSisaCutiAction::class);
    $tahunan = $hitung($this->pegawai, $this->cutiTahunan, 2026);

    expect($tahunan['terpakai'])->toBe(0)
        ->and($tahunan['totalTersedia'])->toBe(12);
});

it('labels approved izin rows in history and dashboard', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    jadwalkanIzin($this->pegawai, shiftIzin());

    $pengajuan = Pengajuan::factory()->create([
        'id_pegawai' => $this->pegawai->id,
        'id_cuti' => $this->izin->id,
        'tanggal_mulai' => '2026-11-20',
        'tanggal_berakhir' => '2026-11-23',
        'jenis' => 'cuti',
        'status' => 'pending',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.approve', $pengajuan))
        ->assertRedirect();

    $this->actingAs($this->user)->get(route('histori.index'))
        ->assertOk()
        ->assertSee('Izin');

    $this->actingAs($this->user)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Izin');
});
