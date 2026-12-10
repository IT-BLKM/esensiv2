<?php

use App\Models\Departemen;
use App\Models\Pegawai;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(fn () => $this->withoutVite());

/**
 * @return array{admin: User, pegawaiA: Pegawai, pegawaiB: Pegawai, pegawaiC: Pegawai}
 */
function siapkanKelompokMassal(): array
{
    $admin = User::factory()->create(['role' => 'admin']);
    $departemen = Departemen::factory()->create();

    $pegawaiA = Pegawai::factory()->create([
        'user_id' => User::factory()->create(['role' => 'pegawai'])->id,
        'id_dept' => $departemen->id,
        'nama' => 'Pegawai Massal A',
        'kelompok' => 'B',
    ]);
    $pegawaiB = Pegawai::factory()->create([
        'user_id' => User::factory()->create(['role' => 'pegawai'])->id,
        'id_dept' => $departemen->id,
        'nama' => 'Pegawai Massal B',
        'kelompok' => null,
    ]);
    $pegawaiC = Pegawai::factory()->create([
        'user_id' => User::factory()->create(['role' => 'pegawai'])->id,
        'id_dept' => $departemen->id,
        'nama' => 'Pegawai Massal C',
        'kelompok' => null,
    ]);

    return compact('admin', 'pegawaiA', 'pegawaiB', 'pegawaiC');
}

it('assigns many pegawai to a WFH group in one action', function () {
    ['admin' => $admin, 'pegawaiA' => $pegawaiA, 'pegawaiB' => $pegawaiB] = siapkanKelompokMassal();

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.kelompok.update'), [
            'pegawai_ids' => [$pegawaiA->id, $pegawaiB->id],
            'kelompok' => 'A',
        ])
        ->assertRedirect(route('admin.konfigurasi.index'))
        ->assertSessionHas('success');

    expect($pegawaiA->fresh()->kelompok)->toBe('A')
        ->and($pegawaiB->fresh()->kelompok)->toBe('A');
});

it('clears the WFH group of many pegawai in one action', function () {
    ['admin' => $admin, 'pegawaiA' => $pegawaiA] = siapkanKelompokMassal();

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.kelompok.update'), [
            'pegawai_ids' => [$pegawaiA->id],
            'kelompok' => '',
        ])
        ->assertRedirect(route('admin.konfigurasi.index'));

    expect($pegawaiA->fresh()->kelompok)->toBeNull();
});

it('rejects the mass assignment without any selected pegawai', function () {
    ['admin' => $admin] = siapkanKelompokMassal();

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.kelompok.update'), [
            'pegawai_ids' => [],
            'kelompok' => 'A',
        ])
        ->assertSessionHasErrors('pegawai_ids');
});

it('rejects a mass assignment destination other than A, B, or empty', function () {
    ['admin' => $admin, 'pegawaiA' => $pegawaiA] = siapkanKelompokMassal();

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.kelompok.update'), [
            'pegawai_ids' => [$pegawaiA->id],
            'kelompok' => 'C',
        ])
        ->assertSessionHasErrors('kelompok');

    expect($pegawaiA->fresh()->kelompok)->toBe('B');
});

it('rejects a pegawai id that does not exist', function () {
    ['admin' => $admin] = siapkanKelompokMassal();

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.kelompok.update'), [
            'pegawai_ids' => [999999],
            'kelompok' => 'A',
        ])
        ->assertSessionHasErrors('pegawai_ids.0');
});

it('forbids a pegawai from using the mass WFH grouping', function () {
    ['pegawaiA' => $pegawaiA] = siapkanKelompokMassal();

    $this->actingAs($pegawaiA->user)
        ->put(route('admin.konfigurasi.kelompok.update'), [
            'pegawai_ids' => [$pegawaiA->id],
            'kelompok' => 'A',
        ])
        ->assertRedirect(route('dashboard'));

    expect($pegawaiA->fresh()->kelompok)->toBe('B');
});

it('shows the mass WFH grouping section on the konfigurasi page', function () {
    ['admin' => $admin] = siapkanKelompokMassal();

    $this->actingAs($admin)
        ->get(route('admin.konfigurasi.index'))
        ->assertOk()
        ->assertSee('Kelompok WFH pegawai')
        ->assertSee('Pilih semua pegawai');
});

it('assigns a pegawai to two WFH groups at once', function () {
    ['admin' => $admin, 'pegawaiA' => $pegawaiA] = siapkanKelompokMassal();

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.kelompok.update'), [
            'pegawai_ids' => [$pegawaiA->id],
            'kelompok' => 'AB',
        ])
        ->assertRedirect(route('admin.konfigurasi.index'))
        ->assertSessionHas('success');

    expect($pegawaiA->fresh()->kelompok)->toBe('A')
        ->and($pegawaiA->fresh()->kelompok_kedua)->toBe('B');
});
