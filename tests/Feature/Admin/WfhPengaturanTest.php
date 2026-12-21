<?php

use App\Actions\Wfh\CatatHistoriWfhAction;
use App\Models\JamKerja;
use App\Models\Pegawai;
use App\Models\Pengaturan;
use App\Models\User;
use App\Models\WfhHari;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(fn () => $this->withoutVite());

/**
 * Rolling hanya boleh diaktifkan bila master shift WFH dan kantor tersedia.
 */
function siapkanShiftRolling(): void
{
    JamKerja::factory()->create(['kode' => 'JWFH', 'nama' => 'Work From Home', 'wfh' => true]);
    JamKerja::factory()->create(['kode' => 'JK02', 'nama' => 'Kantor']);
}

it('redirects guests and pegawai away from the WFH settings route', function () {
    $this->put(route('admin.konfigurasi.wfh.update'), [])->assertRedirect(route('login'));

    $pegawai = User::factory()->create(['role' => 'pegawai']);

    $this->actingAs($pegawai)
        ->put(route('admin.konfigurasi.wfh.update'), [])
        ->assertRedirect('/dashboard');
});

it('saves the rolling settings and normalizes the reference date to Monday', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    siapkanShiftRolling();

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.wfh.update'), [
            'wfh_aktif' => '1',
            'wfh_grup' => 'A,B',
            'wfh_minggu_acuan' => '2026-12-09',
            'wfh_kelompok_acuan' => 'B',
        ])
        ->assertRedirect(route('admin.konfigurasi.index'))
        ->assertSessionHas('success');

    expect(Pengaturan::nilai('wfh_aktif'))->toBe('1')
        ->and(Pengaturan::nilai('wfh_minggu_acuan'))->toBe('2026-12-07')
        ->and(Pengaturan::nilai('wfh_kelompok_acuan'))->toBe('B')
        ->and(Pengaturan::nilai('wfh_grup'))->toBe('A,B');
});

it('validates the rolling settings', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.wfh.update'), [
            'wfh_minggu_acuan' => 'bukan-tanggal',
            'wfh_kelompok_acuan' => 'C',
        ])
        ->assertSessionHasErrors(['wfh_minggu_acuan', 'wfh_kelompok_acuan', 'wfh_grup']);
});

it('shows the current WFH group on the configuration page', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    Pengaturan::simpan('wfh_aktif', '1');
    Pengaturan::simpan('wfh_minggu_acuan', '2026-12-07');
    Pengaturan::simpan('wfh_kelompok_acuan', 'A');
    app(CatatHistoriWfhAction::class)(CarbonImmutable::parse('2000-01-01'));

    $this->actingAs($admin)
        ->get(route('admin.konfigurasi.index'))
        ->assertOk()
        ->assertSee('Rolling WFH mingguan')
        ->assertSee('Master shift WFH belum lengkap')
        ->assertSee('Simpan pengaturan WFH');
});

it('saves the WFH day pattern per group', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.pola-wfh.update'), [
            'pola' => ['A' => ['Senin', 'Kamis']],
        ])
        ->assertRedirect(route('admin.konfigurasi.index'))
        ->assertSessionHas('success');

    expect(WfhHari::query()->where('kelompok', 'A')->pluck('hari')->all())
        ->toEqualCanonicalizing(['Senin', 'Kamis']);
});

it('saves event groups separately from the rolling list', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    siapkanShiftRolling();

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.wfh.update'), [
            'wfh_aktif' => '1',
            'wfh_grup' => 'A,B',
            'wfh_grup_acara' => '23Des, 4Jan',
            'wfh_minggu_acuan' => '2026-12-14',
            'wfh_kelompok_acuan' => 'A',
        ])
        ->assertRedirect(route('admin.konfigurasi.index'))
        ->assertSessionHas('success');

    expect(Pengaturan::nilai('wfh_grup'))->toBe('A,B')
        ->and(Pengaturan::nilai('wfh_grup_acara'))->toBe('23DES,4JAN');
});

it('rejects an invalid event group list', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.wfh.update'), [
            'wfh_grup' => 'A,B',
            'wfh_grup_acara' => '23 Des',
            'wfh_minggu_acuan' => '2026-12-14',
            'wfh_kelompok_acuan' => 'A',
        ])
        ->assertSessionHasErrors('wfh_grup_acara');
});

it('rejects activating the rolling without the wfh and office shifts', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.wfh.update'), [
            'wfh_aktif' => '1',
            'wfh_grup' => 'A,B',
            'wfh_minggu_acuan' => '2026-12-14',
            'wfh_kelompok_acuan' => 'A',
        ])
        ->assertSessionHasErrors('wfh_aktif');

    expect(Pengaturan::nilai('wfh_aktif'))->toBeNull();
});

it('rejects activating when the wfh shift is not marked as wfh', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    JamKerja::factory()->create(['kode' => 'JWFH', 'wfh' => false]);
    JamKerja::factory()->create(['kode' => 'JK02']);

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.wfh.update'), [
            'wfh_aktif' => '1',
            'wfh_grup' => 'A,B',
            'wfh_minggu_acuan' => '2026-12-14',
            'wfh_kelompok_acuan' => 'A',
        ])
        ->assertSessionHasErrors('wfh_aktif');
});

it('renders the group editors with the saved codes and their usage', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    Pengaturan::simpan('wfh_grup', 'A,B');
    Pengaturan::simpan('wfh_grup_acara', '23DES');

    $pegawai = Pegawai::factory()->create();
    $pegawai->kelompokWfh()->create(['kelompok' => 'A', 'mulai' => '2000-01-01']);

    $this->actingAs($admin)->get(route('admin.konfigurasi.index'))
        ->assertOk()
        ->assertSee('data-kelompok-input', false)
        ->assertSee('data-pemakaian=', false)
        ->assertSee('name="wfh_grup"', false)
        ->assertSee('value="A,B"', false)
        ->assertSee('name="wfh_grup_acara"', false)
        ->assertSee('value="23DES"', false)
        ->assertSee('Kelompok A:');
});
