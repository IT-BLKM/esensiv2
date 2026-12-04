<?php

use App\Models\Departemen;
use App\Models\Pegawai;
use App\Models\Pengaturan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(fn () => $this->withoutVite());

function dataPegawaiKelompok(Departemen $departemen, array $tambahan = []): array
{
    return [
        'nip' => '199302032022099001',
        'email' => 'kelompok@example.test',
        'nama' => 'Pegawai Kelompok',
        'jabatan' => 'Staf',
        'id_dept' => $departemen->id,
        'no_hp' => '081234567890',
        ...$tambahan,
    ];
}

it('stores and displays the WFH group of a new pegawai', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $departemen = Departemen::factory()->create();

    $this->actingAs($admin)
        ->post(route('admin.pegawai.store'), dataPegawaiKelompok($departemen, ['kelompok' => 'A']))
        ->assertRedirect(route('admin.pegawai.index'));

    $pegawai = Pegawai::query()->where('nip', '199302032022099001')->sole();

    expect($pegawai->kelompok)->toBe('A');

    $this->actingAs($admin)
        ->get(route('admin.pegawai.index'))
        ->assertOk()
        ->assertSee('Kelompok A');
});

it('rejects a group other than A or B', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $departemen = Departemen::factory()->create();

    $this->actingAs($admin)
        ->post(route('admin.pegawai.store'), dataPegawaiKelompok($departemen, ['kelompok' => 'C']))
        ->assertSessionHasErrors('kelompok');

    expect(Pegawai::query()->count())->toBe(0);
});

it('updates the WFH group and can clear it', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $departemen = Departemen::factory()->create();
    $user = User::factory()->create(['role' => 'pegawai']);
    $pegawai = Pegawai::factory()->create([
        'user_id' => $user->id,
        'id_dept' => $departemen->id,
        'nip' => '199302032022099001',
        'kelompok' => 'A',
    ]);

    $this->actingAs($admin)
        ->put(route('admin.pegawai.update', $pegawai), dataPegawaiKelompok($departemen, ['kelompok' => 'B']))
        ->assertRedirect(route('admin.pegawai.index'));

    expect($pegawai->fresh()->kelompok)->toBe('B');

    $this->actingAs($admin)
        ->put(route('admin.pegawai.update', $pegawai), dataPegawaiKelompok($departemen, ['kelompok' => '']))
        ->assertRedirect(route('admin.pegawai.index'));

    expect($pegawai->fresh()->kelompok)->toBeNull();
});

it('marks only the group on WFH this week in the pegawai list', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 09:00:00', 'Asia/Jakarta'));

    $admin = User::factory()->create(['role' => 'admin']);
    $departemen = Departemen::factory()->create();

    $pegawaiA = Pegawai::factory()->create([
        'user_id' => User::factory()->create(['role' => 'pegawai'])->id,
        'id_dept' => $departemen->id,
        'nama' => 'Pegawai Kelompok A',
        'kelompok' => 'A',
    ]);
    $pegawaiB = Pegawai::factory()->create([
        'user_id' => User::factory()->create(['role' => 'pegawai'])->id,
        'id_dept' => $departemen->id,
        'nama' => 'Pegawai Kelompok B',
        'kelompok' => 'B',
    ]);

    Pengaturan::simpan('wfh_aktif', '1');
    Pengaturan::simpan('wfh_minggu_acuan', '2026-12-07');
    Pengaturan::simpan('wfh_kelompok_acuan', 'A');

    $response = $this->actingAs($admin)->get(route('admin.pegawai.index'))->assertOk();

    expect(substr_count($response->getContent(), 'WFH minggu ini'))->toBe(1);

    $response->assertSee('Pegawai Kelompok A')
        ->assertSee('Pegawai Kelompok B');

    expect($pegawaiA->fresh()->kelompok)->toBe('A')
        ->and($pegawaiB->fresh()->kelompok)->toBe('B');
});
