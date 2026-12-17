<?php

use App\Models\Pengaturan;
use App\Models\User;
use App\Models\WfhJadwal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(fn () => $this->withoutVite());

function adminJadwalWfh(): User
{
    return User::factory()->create(['role' => 'admin']);
}

it('shows and stores a date-based wfh schedule', function () {
    $admin = adminJadwalWfh();
    WfhJadwal::query()->create(['tanggal' => '2026-12-23', 'kelompok' => 'A']);

    $this->actingAs($admin)->get(route('admin.konfigurasi.index'))
        ->assertOk()
        ->assertSee('Jadwal WFH per tanggal')
        ->assertSee('Rabu, 23 Desember 2026')
        ->assertSee('Kelompok A');

    $this->actingAs($admin)
        ->post(route('admin.konfigurasi.wfh-jadwal.store'), [
            'tanggal' => '2027-01-04',
            'kelompok' => 'B',
        ])
        ->assertRedirect(route('admin.konfigurasi.index'))
        ->assertSessionHas('success');

    $this->assertDatabaseHas('wfh_jadwal', [
        'tanggal' => '2027-01-04',
        'kelompok' => 'B',
    ]);
});

it('does not duplicate the same date and group', function () {
    $admin = adminJadwalWfh();
    $data = ['tanggal' => '2026-12-23', 'kelompok' => 'A'];

    $this->actingAs($admin)->post(route('admin.konfigurasi.wfh-jadwal.store'), $data);
    $this->actingAs($admin)->post(route('admin.konfigurasi.wfh-jadwal.store'), $data);

    expect(WfhJadwal::query()->count())->toBe(1);
});

it('rejects an invalid date or unknown group', function () {
    $this->actingAs(adminJadwalWfh())
        ->post(route('admin.konfigurasi.wfh-jadwal.store'), [
            'tanggal' => '23-12-2026',
            'kelompok' => 'Z',
        ])
        ->assertSessionHasErrors(['tanggal', 'kelompok']);

    expect(WfhJadwal::query()->count())->toBe(0);
});

it('deletes a date-based wfh schedule', function () {
    $jadwal = WfhJadwal::query()->create(['tanggal' => '2026-12-23', 'kelompok' => 'A']);

    $this->actingAs(adminJadwalWfh())
        ->delete(route('admin.konfigurasi.wfh-jadwal.destroy', $jadwal))
        ->assertRedirect(route('admin.konfigurasi.index'))
        ->assertSessionHas('success');

    expect(WfhJadwal::query()->count())->toBe(0);
});

it('forbids guests and pegawai from managing the schedule', function () {
    $jadwal = WfhJadwal::query()->create(['tanggal' => '2026-12-23', 'kelompok' => 'A']);

    $this->post(route('admin.konfigurasi.wfh-jadwal.store'), [
        'tanggal' => '2027-01-04',
        'kelompok' => 'B',
    ])->assertRedirect(route('login'));

    $this->actingAs(User::factory()->pegawai()->create())
        ->delete(route('admin.konfigurasi.wfh-jadwal.destroy', $jadwal))
        ->assertRedirect('/dashboard');

    expect(WfhJadwal::query()->count())->toBe(1);
});

it('accepts a schedule for an event group outside the rolling list', function () {
    $admin = adminJadwalWfh();
    Pengaturan::simpan('wfh_grup', 'A,B');
    Pengaturan::simpan('wfh_grup_acara', '23DES');

    $this->actingAs($admin)
        ->post(route('admin.konfigurasi.wfh-jadwal.store'), [
            'tanggal' => '2026-12-23',
            'kelompok' => '23DES',
        ])
        ->assertRedirect(route('admin.konfigurasi.index'))
        ->assertSessionHas('success');

    $this->assertDatabaseHas('wfh_jadwal', [
        'tanggal' => '2026-12-23',
        'kelompok' => '23DES',
    ]);
});

it('records an audit log when a schedule is added and deleted', function () {
    $admin = adminJadwalWfh();

    $this->actingAs($admin)
        ->post(route('admin.konfigurasi.wfh-jadwal.store'), [
            'tanggal' => '2026-12-23',
            'kelompok' => 'A',
        ])
        ->assertRedirect(route('admin.konfigurasi.index'));

    $this->assertDatabaseHas('wfh_jadwal_log', [
        'tanggal' => '2026-12-23',
        'kelompok' => 'A',
        'aksi' => 'tambah',
        'id_admin' => $admin->id,
    ]);

    $jadwal = WfhJadwal::query()->sole();

    $this->actingAs($admin)
        ->delete(route('admin.konfigurasi.wfh-jadwal.destroy', $jadwal))
        ->assertRedirect(route('admin.konfigurasi.index'));

    $this->assertDatabaseHas('wfh_jadwal_log', [
        'tanggal' => '2026-12-23',
        'kelompok' => 'A',
        'aksi' => 'hapus',
        'id_admin' => $admin->id,
    ]);
});

it('warns when a past schedule is changed', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 09:00:00', 'Asia/Jakarta'));
    $admin = adminJadwalWfh();

    $this->actingAs($admin)
        ->post(route('admin.konfigurasi.wfh-jadwal.store'), [
            'tanggal' => '2026-12-10',
            'kelompok' => 'A',
        ])
        ->assertSessionHas('warning');

    $jadwal = WfhJadwal::query()->sole();

    $this->actingAs($admin)
        ->delete(route('admin.konfigurasi.wfh-jadwal.destroy', $jadwal))
        ->assertSessionHas('warning');
});
