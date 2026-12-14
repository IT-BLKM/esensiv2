<?php

use App\Http\Middleware\PastikanKoreksiPresensiTerbuka;
use App\Models\JamKerja;
use App\Models\Pegawai;
use App\Models\Presensi;
use App\Models\PresensiKoreksiLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

function sesiKoreksi(): array
{
    return [
        PastikanKoreksiPresensiTerbuka::SESSION_KEY => now()->addMinutes(20)->getTimestamp(),
    ];
}

function shiftKoreksi(): JamKerja
{
    return JamKerja::factory()->create([
        'kode' => 'JK01',
        'nama' => 'Pagi',
        'awal_masuk' => '07:00:00',
        'jam_masuk' => '07:30:00',
        'akhir_masuk' => '09:30:00',
        'jam_pulang' => '16:00:00',
    ]);
}

it('redirects guests to login', function () {
    $this->get(route('admin.presensi-koreksi.index'))->assertRedirect(route('login'));
});

it('keeps non-admin roles out', function () {
    $this->actingAs(User::factory()->pegawai()->create())
        ->get(route('admin.presensi-koreksi.index'))
        ->assertRedirect('/dashboard');

    $this->actingAs(User::factory()->ketua()->create())
        ->get(route('admin.presensi-koreksi.index'))
        ->assertRedirect('/admin/dashboard');
});

it('requires the admin password before opening', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get(route('admin.presensi-koreksi.index'))
        ->assertRedirect(route('admin.presensi-koreksi.unlock'))
        ->assertSessionHas('warning');
});

it('rejects a wrong password', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.presensi-koreksi.unlock.store'), ['password' => 'salah'])
        ->assertSessionHasErrors('password');

    $this->get(route('admin.presensi-koreksi.index'))
        ->assertRedirect(route('admin.presensi-koreksi.unlock'));
});

it('opens with the admin password and can be locked again', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.presensi-koreksi.unlock.store'), ['password' => 'password'])
        ->assertRedirect(route('admin.presensi-koreksi.index'));

    $this->get(route('admin.presensi-koreksi.index'))
        ->assertOk()
        ->assertSee('Koreksi presensi');

    $this->post(route('admin.presensi-koreksi.lock'))
        ->assertRedirect(route('admin.dashboard'));

    $this->get(route('admin.presensi-koreksi.index'))
        ->assertRedirect(route('admin.presensi-koreksi.unlock'));
});

it('expires the unlock automatically', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->withSession([
            PastikanKoreksiPresensiTerbuka::SESSION_KEY => now()->subMinute()->getTimestamp(),
        ])
        ->get(route('admin.presensi-koreksi.index'))
        ->assertRedirect(route('admin.presensi-koreksi.unlock'));
});

it('adds a presensi and records the audit log', function () {
    $admin = User::factory()->admin()->create();
    $pegawai = Pegawai::factory()->create();
    $shift = shiftKoreksi();

    $this->actingAs($admin)
        ->withSession(sesiKoreksi())
        ->post(route('admin.presensi-koreksi.store'), [
            'id_pegawai' => $pegawai->id,
            'id_jam_kerja' => $shift->id,
            'tgl_presensi' => '2026-12-08',
            'jam_masuk' => '07:30',
            'jam_keluar' => '16:30',
            'status' => 'hadir',
        ])
        ->assertRedirect(route('admin.presensi-koreksi.index'));

    $this->assertDatabaseHas('presensi', [
        'id_pegawai' => $pegawai->id,
        'tgl_presensi' => '2026-12-08',
        'jam_masuk' => '07:30:00',
    ]);

    $log = PresensiKoreksiLog::query()->sole();

    expect($log->aksi)->toBe(PresensiKoreksiLog::AKSI_TAMBAH)
        ->and($log->admin_nama)->toBe($admin->nama)
        ->and($log->data_lama)->toBeNull()
        ->and($log->data_baru['tgl_presensi'])->toBe('2026-12-08');
});

it('shows the correction history time in the office time zone', function () {
    $admin = User::factory()->admin()->create();
    $pegawai = Pegawai::factory()->create();
    $shift = shiftKoreksi();

    // 03:00 UTC = 10:00 WIB.
    $this->travelTo(CarbonImmutable::parse('2026-12-10 03:00:00', 'UTC'));

    $this->actingAs($admin)
        ->withSession(sesiKoreksi())
        ->post(route('admin.presensi-koreksi.store'), [
            'id_pegawai' => $pegawai->id,
            'id_jam_kerja' => $shift->id,
            'tgl_presensi' => '2026-12-08',
            'jam_masuk' => '07:30',
            'jam_keluar' => '16:30',
            'status' => 'hadir',
        ]);

    $this->get(route('admin.presensi-koreksi.index'))
        ->assertOk()
        ->assertSee('10-12-2026 10:00 WIB');
});

it('rejects a duplicate presensi for the same pegawai and date', function () {
    $admin = User::factory()->admin()->create();
    $shift = shiftKoreksi();
    $pegawai = Pegawai::factory()->create();

    Presensi::factory()->create([
        'id_pegawai' => $pegawai->id,
        'id_jam_kerja' => $shift->id,
        'tgl_presensi' => '2026-12-08',
    ]);

    $this->actingAs($admin)
        ->withSession(sesiKoreksi())
        ->post(route('admin.presensi-koreksi.store'), [
            'id_pegawai' => $pegawai->id,
            'id_jam_kerja' => $shift->id,
            'tgl_presensi' => '2026-12-08',
            'status' => 'hadir',
        ])
        ->assertSessionHasErrors('tgl_presensi');
});

it('updates a presensi and keeps the old value in the audit log', function () {
    $admin = User::factory()->admin()->create();
    $shift = shiftKoreksi();
    $presensi = Presensi::factory()->create([
        'id_jam_kerja' => $shift->id,
        'tgl_presensi' => '2026-12-08',
        'jam_masuk' => '08:00:00',
        'jam_keluar' => '17:00:00',
    ]);

    $this->actingAs($admin)
        ->withSession(sesiKoreksi())
        ->put(route('admin.presensi-koreksi.update', $presensi), [
            'id_pegawai' => $presensi->id_pegawai,
            'id_jam_kerja' => $shift->id,
            'tgl_presensi' => '2026-12-08',
            'jam_masuk' => '07:30',
            'jam_keluar' => '16:00',
            'status' => 'hadir',
        ])
        ->assertRedirect(route('admin.presensi-koreksi.index'));

    expect($presensi->fresh()->jam_masuk)->toBe('07:30:00');

    $log = PresensiKoreksiLog::query()->sole();

    expect($log->aksi)->toBe(PresensiKoreksiLog::AKSI_UBAH)
        ->and($log->data_lama['jam_masuk'])->toBe('08:00:00')
        ->and($log->data_baru['jam_masuk'])->toBe('07:30:00');
});

it('deletes a presensi and keeps the audit log', function () {
    $admin = User::factory()->admin()->create();
    $presensi = Presensi::factory()->create();

    $this->actingAs($admin)
        ->withSession(sesiKoreksi())
        ->delete(route('admin.presensi-koreksi.destroy', $presensi))
        ->assertRedirect(route('admin.presensi-koreksi.index'));

    $this->assertDatabaseMissing('presensi', ['id' => $presensi->id]);

    $log = PresensiKoreksiLog::query()->sole();

    expect($log->aksi)->toBe(PresensiKoreksiLog::AKSI_HAPUS)
        ->and($log->data_lama['id'])->toBe($presensi->id);
});

it('accepts a night shift correction whose check out is after midnight', function () {
    $admin = User::factory()->admin()->create();
    $pegawai = Pegawai::factory()->create();
    $shift = JamKerja::factory()->create([
        'kode' => 'JKM',
        'nama' => 'Malam',
        'awal_masuk' => '21:00:00',
        'jam_masuk' => '22:00:00',
        'akhir_masuk' => '23:59:00',
        'jam_pulang' => '06:00:00',
    ]);

    $this->actingAs($admin)
        ->withSession(sesiKoreksi())
        ->post(route('admin.presensi-koreksi.store'), [
            'id_pegawai' => $pegawai->id,
            'id_jam_kerja' => $shift->id,
            'tgl_presensi' => '2026-12-08',
            'jam_masuk' => '22:00',
            'jam_keluar' => '06:00',
            'status' => 'hadir',
        ])
        ->assertRedirect(route('admin.presensi-koreksi.index'))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('presensi', [
        'id_pegawai' => $pegawai->id,
        'tgl_presensi' => '2026-12-08',
        'jam_masuk' => '22:00:00',
        'jam_keluar' => '06:00:00',
    ]);
});

it('still rejects a check out earlier than check in on a normal shift', function () {
    $admin = User::factory()->admin()->create();
    $pegawai = Pegawai::factory()->create();
    $shift = shiftKoreksi();

    $this->actingAs($admin)
        ->withSession(sesiKoreksi())
        ->post(route('admin.presensi-koreksi.store'), [
            'id_pegawai' => $pegawai->id,
            'id_jam_kerja' => $shift->id,
            'tgl_presensi' => '2026-12-08',
            'jam_masuk' => '08:00',
            'jam_keluar' => '07:00',
            'status' => 'hadir',
        ])
        ->assertSessionHasErrors('jam_keluar');

    $this->assertDatabaseCount('presensi', 0);
});
