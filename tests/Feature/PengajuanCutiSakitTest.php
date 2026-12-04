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
    $this->cutiSakit = Cuti::factory()->create([
        'kode' => 'C05',
        'nama' => 'Cuti Sakit',
        'maks_hari' => null,
        'kuota' => null,
        'maks_bawa' => 0,
    ]);

    $this->user = User::factory()->create(['role' => 'pegawai']);
    $this->pegawai = Pegawai::factory()->create(['user_id' => $this->user->id]);

    $this->payload = fn (array $overrides = []) => array_merge([
        'jenis' => 'cuti',
        'id_cuti' => $this->cutiSakit->id,
        'tanggal_mulai' => '2026-11-23',
        'tanggal_berakhir' => '2026-11-24',
        'keterangan' => 'Demam dan perlu istirahat',
        'rawat_inap' => '1',
    ], $overrides);
});

function shiftCutiSakit(): JamKerja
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

function jadwalkanCutiSakit(Pegawai $pegawai, JamKerja $shift): void
{
    foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'] as $hari) {
        KonfigurasiJamKerja::factory()->create([
            'id_pegawai' => $pegawai->id,
            'id_jam_kerja' => $shift->id,
            'hari' => $hari,
        ]);
    }
}

it('shows cuti sakit and the rawat inap checkbox on the form', function () {
    $this->actingAs($this->user)->get(route('pengajuan.create'))
        ->assertOk()
        ->assertSee('C05 — Cuti Sakit')
        ->assertSee('name="rawat_inap"', false)
        ->assertSee('id="blok-rawat-inap"', false)
        ->assertSee('Dirawat inap/rumah sakit')
        ->assertDontSee('>Sakit</option>', false);
});

it('stores cuti sakit as a cuti with the rawat inap flag', function () {
    $this->actingAs($this->user)
        ->post(route('pengajuan.store'), ($this->payload)())
        ->assertRedirect(route('pengajuan.index'))
        ->assertSessionHasNoErrors();

    $pengajuan = Pengajuan::query()->latest('id')->firstOrFail();

    expect($pengajuan->jenis)->toBe('cuti')
        ->and($pengajuan->id_cuti)->toBe($this->cutiSakit->id)
        ->and($pengajuan->rawat_inap)->toBeTrue()
        ->and($pengajuan->status)->toBe('pending');
});

it('rejects rawat inap for another cuti type', function () {
    $this->actingAs($this->user)
        ->postJson(route('pengajuan.store'), ($this->payload)([
            'id_cuti' => $this->cutiTahunan->id,
            'tanggal_mulai' => '2026-11-23',
            'tanggal_berakhir' => '2026-11-24',
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('rawat_inap');

    $this->assertDatabaseCount('pengajuan', 0);
});

it('requires a lampiran for cuti sakit longer than three working days', function () {
    $this->actingAs($this->user)
        ->postJson(route('pengajuan.store'), ($this->payload)([
            'tanggal_mulai' => '2026-11-23',
            'tanggal_berakhir' => '2026-11-26',
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('lampiran');
});

it('does not reduce the annual cuti quota', function () {
    $pengajuan = Pengajuan::factory()->create([
        'id_pegawai' => $this->pegawai->id,
        'id_cuti' => $this->cutiSakit->id,
        'tanggal_mulai' => '2026-11-23',
        'tanggal_berakhir' => '2026-11-24',
        'jenis' => 'cuti',
        'rawat_inap' => true,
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
    $sakit = $hitung($this->pegawai, $this->cutiSakit, 2026);

    expect($tahunan['terpakai'])->toBe(0)
        ->and($tahunan['totalTersedia'])->toBe(12)
        ->and($sakit['terpakai'])->toBe(1)
        ->and($sakit['totalTersedia'])->toBeNull();
});

it('approves cuti sakit into cuti presensi rows and labels them in history', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $shift = shiftCutiSakit();
    jadwalkanCutiSakit($this->pegawai, $shift);

    $pengajuan = Pengajuan::factory()->create([
        'id_pegawai' => $this->pegawai->id,
        'id_cuti' => $this->cutiSakit->id,
        'tanggal_mulai' => '2026-11-20',
        'tanggal_berakhir' => '2026-11-23',
        'jenis' => 'cuti',
        'rawat_inap' => true,
        'status' => 'pending',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.approve', $pengajuan))
        ->assertRedirect(route('admin.pengajuan.show', $pengajuan));

    $presensi = Presensi::query()
        ->where('id_pengajuan', $pengajuan->id)
        ->orderBy('tgl_presensi')
        ->get();

    expect($presensi)->toHaveCount(2)
        ->and($presensi->pluck('status')->unique()->all())->toBe(['cuti']);

    $this->actingAs($this->user)->get(route('histori.index'))
        ->assertOk()
        ->assertSee('Cuti Sakit');

    $this->actingAs($this->user)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Cuti Sakit');
});

it('keeps legacy sakit rows working and labelled as sakit', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $shift = shiftCutiSakit();
    jadwalkanCutiSakit($this->pegawai, $shift);

    $pengajuan = Pengajuan::factory()->sakit()->create([
        'id_pegawai' => $this->pegawai->id,
        'tanggal_mulai' => '2026-11-20',
        'tanggal_berakhir' => '2026-11-20',
        'status' => 'pending',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.pengajuan.approve', $pengajuan))
        ->assertRedirect();

    $presensi = Presensi::query()->where('id_pengajuan', $pengajuan->id)->firstOrFail();

    expect($presensi->status)->toBe('sakit')
        ->and($presensi->labelStatus())->toBe('Sakit');

    $this->actingAs($this->user)->get(route('pengajuan.show', $pengajuan))
        ->assertOk()
        ->assertSee('Sakit');
});

it('clears rawat inap when an edited pengajuan moves away from cuti sakit', function () {
    $pengajuan = Pengajuan::factory()->create([
        'id_pegawai' => $this->pegawai->id,
        'id_cuti' => $this->cutiSakit->id,
        'tanggal_mulai' => '2026-11-23',
        'tanggal_berakhir' => '2026-11-24',
        'jenis' => 'cuti',
        'rawat_inap' => true,
        'status' => 'pending',
    ]);

    $this->actingAs($this->user)
        ->put(route('pengajuan.update', $pengajuan), [
            'jenis' => 'cuti',
            'id_cuti' => $this->cutiTahunan->id,
            'tanggal_mulai' => '2026-11-23',
            'tanggal_berakhir' => '2026-11-24',
            'keterangan' => 'Berubah ke cuti tahunan',
        ])
        ->assertRedirect(route('pengajuan.show', $pengajuan))
        ->assertSessionHasNoErrors();

    expect($pengajuan->fresh()->rawat_inap)->toBeFalse();
});
