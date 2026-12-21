<?php

use App\Models\Departemen;
use App\Models\Pegawai;
use App\Models\Pengaturan;
use App\Models\User;
use Carbon\CarbonImmutable;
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

    $buat = function (string $nama, string ...$kelompok) use ($departemen): Pegawai {
        $pegawai = Pegawai::factory()->create([
            'user_id' => User::factory()->create(['role' => 'pegawai'])->id,
            'id_dept' => $departemen->id,
            'nama' => $nama,
        ]);

        foreach ($kelompok as $kode) {
            $pegawai->kelompokWfh()->create([
                'kelompok' => $kode,
                'mulai' => '2000-01-01',
                'sampai' => null,
            ]);
        }

        return $pegawai;
    };

    return [
        'admin' => $admin,
        'pegawaiA' => $buat('Pegawai Massal A', 'B'),
        'pegawaiB' => $buat('Pegawai Massal B'),
        'pegawaiC' => $buat('Pegawai Massal C'),
    ];
}

/**
 * @return list<string>
 */
function kelompokAktifMassal(Pegawai $pegawai): array
{
    return $pegawai->kelompokWfh()
        ->whereNull('sampai')
        ->orderBy('kelompok')
        ->pluck('kelompok')
        ->values()
        ->all();
}

it('assigns many pegawai to a WFH group in one action', function () {
    ['admin' => $admin, 'pegawaiA' => $pegawaiA, 'pegawaiB' => $pegawaiB] = siapkanKelompokMassal();

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.kelompok.update'), [
            'pegawai_ids' => [$pegawaiA->id, $pegawaiB->id],
            'kelompok' => ['A'],
        ])
        ->assertRedirect(route('admin.konfigurasi.index'))
        ->assertSessionHas('success');

    expect(kelompokAktifMassal($pegawaiA->fresh()))->toBe(['A'])
        ->and(kelompokAktifMassal($pegawaiB->fresh()))->toBe(['A']);
});

it('clears the WFH group of many pegawai in one action', function () {
    ['admin' => $admin, 'pegawaiA' => $pegawaiA] = siapkanKelompokMassal();

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.kelompok.update'), [
            'pegawai_ids' => [$pegawaiA->id],
            'mode' => 'lepas',
        ])
        ->assertRedirect(route('admin.konfigurasi.index'));

    expect(kelompokAktifMassal($pegawaiA->fresh()))->toBe([]);
});

it('keeps past group membership when reassigning', function () {
    ['admin' => $admin, 'pegawaiA' => $pegawaiA] = siapkanKelompokMassal();

    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Jakarta'));

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.kelompok.update'), [
            'pegawai_ids' => [$pegawaiA->id],
            'kelompok' => ['A'],
        ])
        ->assertRedirect(route('admin.konfigurasi.index'));

    expect(kelompokAktifMassal($pegawaiA->fresh()))->toBe(['A'])
        ->and($pegawaiA->kelompokWfh()->where('sampai', '2026-12-09')->pluck('kelompok')->all())
        ->toBe(['B']);
});

it('rejects the mass assignment without any selected pegawai', function () {
    ['admin' => $admin] = siapkanKelompokMassal();

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.kelompok.update'), [
            'pegawai_ids' => [],
            'kelompok' => ['A'],
        ])
        ->assertSessionHasErrors('pegawai_ids');
});

it('rejects a mass assignment destination outside the configured groups', function () {
    ['admin' => $admin, 'pegawaiA' => $pegawaiA] = siapkanKelompokMassal();

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.kelompok.update'), [
            'pegawai_ids' => [$pegawaiA->id],
            'kelompok' => ['C'],
        ])
        ->assertSessionHasErrors('kelompok.0');

    expect(kelompokAktifMassal($pegawaiA->fresh()))->toBe(['B']);
});

it('rejects a pegawai id that does not exist', function () {
    ['admin' => $admin] = siapkanKelompokMassal();

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.kelompok.update'), [
            'pegawai_ids' => [999999],
            'kelompok' => ['A'],
        ])
        ->assertSessionHasErrors('pegawai_ids.0');
});

it('forbids a pegawai from using the mass WFH grouping', function () {
    ['pegawaiA' => $pegawaiA] = siapkanKelompokMassal();

    $this->actingAs($pegawaiA->user)
        ->put(route('admin.konfigurasi.kelompok.update'), [
            'pegawai_ids' => [$pegawaiA->id],
            'kelompok' => ['A'],
        ])
        ->assertRedirect(route('dashboard'));

    expect(kelompokAktifMassal($pegawaiA->fresh()))->toBe(['B']);
});

it('shows the mass WFH grouping section on the konfigurasi page', function () {
    ['admin' => $admin] = siapkanKelompokMassal();

    $this->actingAs($admin)
        ->get(route('admin.konfigurasi.index'))
        ->assertOk()
        ->assertSee('Kelompok WFH pegawai')
        ->assertSee('Pilih semua yang tampil')
        ->assertSee('Tambah ke kelompok')
        ->assertSee('Lepas semua kelompok');
});

it('assigns a pegawai to two WFH groups at once', function () {
    ['admin' => $admin, 'pegawaiA' => $pegawaiA] = siapkanKelompokMassal();

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.kelompok.update'), [
            'pegawai_ids' => [$pegawaiA->id],
            'kelompok' => ['A', 'B'],
        ])
        ->assertRedirect(route('admin.konfigurasi.index'))
        ->assertSessionHas('success');

    expect(kelompokAktifMassal($pegawaiA->fresh()))->toBe(['A', 'B']);
});

it('assigns an event group outside the rolling list', function () {
    ['admin' => $admin, 'pegawaiA' => $pegawaiA] = siapkanKelompokMassal();
    Pengaturan::simpan('wfh_grup', 'A,B');
    Pengaturan::simpan('wfh_grup_acara', '23DES');

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.kelompok.update'), [
            'pegawai_ids' => [$pegawaiA->id],
            'kelompok' => ['23DES'],
        ])
        ->assertRedirect(route('admin.konfigurasi.index'))
        ->assertSessionHas('success');

    expect(kelompokAktifMassal($pegawaiA->fresh()))->toBe(['23DES']);
});

it('shows groups that are still assigned but no longer listed', function () {
    ['admin' => $admin, 'pegawaiA' => $pegawaiA] = siapkanKelompokMassal();
    Pengaturan::simpan('wfh_grup', 'A');
    Pengaturan::simpan('wfh_grup_acara', '');

    $this->actingAs($admin)->get(route('admin.konfigurasi.index'))
        ->assertOk()
        ->assertSee('Kelompok B:')
        ->assertSee('tidak terdaftar')
        ->assertSee('data-filter-kelompok="B"', false);
});

it('adds a group without losing the existing ones', function () {
    ['admin' => $admin, 'pegawaiA' => $pegawaiA] = siapkanKelompokMassal();

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.kelompok.update'), [
            'pegawai_ids' => [$pegawaiA->id],
            'mode' => 'tambah',
            'kelompok' => ['A'],
        ])
        ->assertRedirect(route('admin.konfigurasi.index'))
        ->assertSessionHas('success');

    // pegawaiA semula di B; A ditambahkan tanpa menghapus B.
    expect(kelompokAktifMassal($pegawaiA->fresh()))->toBe(['A', 'B']);
});

it('does not duplicate a group that is already assigned', function () {
    ['admin' => $admin, 'pegawaiA' => $pegawaiA] = siapkanKelompokMassal();

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.kelompok.update'), [
            'pegawai_ids' => [$pegawaiA->id],
            'mode' => 'tambah',
            'kelompok' => ['B'],
        ])
        ->assertRedirect(route('admin.konfigurasi.index'));

    expect(kelompokAktifMassal($pegawaiA->fresh()))->toBe(['B']);
});

it('rejects replacing groups without a destination', function () {
    ['admin' => $admin, 'pegawaiA' => $pegawaiA] = siapkanKelompokMassal();

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.kelompok.update'), [
            'pegawai_ids' => [$pegawaiA->id],
            'mode' => 'ganti',
            'kelompok' => [],
        ])
        ->assertSessionHasErrors('kelompok');

    expect(kelompokAktifMassal($pegawaiA->fresh()))->toBe(['B']);
});

it('rejects an unknown assignment mode', function () {
    ['admin' => $admin, 'pegawaiA' => $pegawaiA] = siapkanKelompokMassal();

    $this->actingAs($admin)
        ->put(route('admin.konfigurasi.kelompok.update'), [
            'pegawai_ids' => [$pegawaiA->id],
            'mode' => 'hapus',
            'kelompok' => ['A'],
        ])
        ->assertSessionHasErrors('mode');

    expect(kelompokAktifMassal($pegawaiA->fresh()))->toBe(['B']);
});
