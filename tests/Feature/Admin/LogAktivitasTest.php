<?php

use App\Models\LogAktivitas;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(fn () => $this->withoutVite());

function buatLogUji(array $atribut = []): LogAktivitas
{
    return LogAktivitas::factory()->create($atribut);
}

function aturWaktuLogUji(LogAktivitas $log, string $utc): void
{
    $log->forceFill(['created_at' => $utc])->save();
}

it('menampilkan daftar log untuk admin', function () {
    $admin = User::factory()->admin()->create();
    buatLogUji(['deskripsi' => 'Membuka halaman Pegawai uji']);

    $this->actingAs($admin)
        ->get(route('admin.log.index'))
        ->assertOk()
        ->assertSee('Log aktivitas')
        ->assertSee('Membuka halaman Pegawai uji')
        ->assertSee('WIB');
});

it('mengalihkan non-admin dari halaman log', function () {
    $this->actingAs(User::factory()->pegawai()->create())
        ->get(route('admin.log.index'))
        ->assertRedirect('/dashboard');

    $this->actingAs(User::factory()->ketua()->create())
        ->get(route('admin.log.index'))
        ->assertRedirect('/admin/dashboard');
});

it('menyaring log berdasarkan modul, akun, teks, dan perangkat', function () {
    $admin = User::factory()->admin()->create();
    $userA = User::factory()->pegawai()->create();
    $userB = User::factory()->pegawai()->create();

    buatLogUji([
        'id_user' => $userA->id,
        'nama_akun' => 'Akun Uji A',
        'modul' => 'Pegawai',
        'deskripsi' => 'Aktivitas unik alpha',
        'perangkat' => 'Desktop',
    ]);
    buatLogUji([
        'id_user' => $userB->id,
        'nama_akun' => 'Akun Uji B',
        'modul' => 'Presensi',
        'deskripsi' => 'Aktivitas unik beta',
        'perangkat' => 'Ponsel',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.log.index', ['modul' => 'Pegawai']))
        ->assertOk()
        ->assertSee('Aktivitas unik alpha')
        ->assertDontSee('Aktivitas unik beta');

    $this->actingAs($admin)
        ->get(route('admin.log.index', ['id_user' => $userA->id]))
        ->assertOk()
        ->assertSee('Aktivitas unik alpha')
        ->assertDontSee('Aktivitas unik beta');

    $this->actingAs($admin)
        ->get(route('admin.log.index', ['q' => 'beta']))
        ->assertOk()
        ->assertSee('Aktivitas unik beta')
        ->assertDontSee('Aktivitas unik alpha');

    $this->actingAs($admin)
        ->get(route('admin.log.index', ['perangkat' => 'Ponsel']))
        ->assertOk()
        ->assertSee('Aktivitas unik beta')
        ->assertDontSee('Aktivitas unik alpha');
});

it('menyaring rentang tanggal memakai batas hari WIB', function () {
    $admin = User::factory()->admin()->create();

    $sebelum = buatLogUji(['deskripsi' => 'Log batas sebelum hari']);
    aturWaktuLogUji($sebelum, '2026-01-09 16:30:00'); // 9 Jan 23.30 WIB

    $awal = buatLogUji(['deskripsi' => 'Log batas awal hari']);
    aturWaktuLogUji($awal, '2026-01-09 17:30:00'); // 10 Jan 00.30 WIB

    $akhir = buatLogUji(['deskripsi' => 'Log batas akhir hari']);
    aturWaktuLogUji($akhir, '2026-01-10 16:30:00'); // 10 Jan 23.30 WIB

    $sesudah = buatLogUji(['deskripsi' => 'Log batas sesudah hari']);
    aturWaktuLogUji($sesudah, '2026-01-10 17:30:00'); // 11 Jan 00.30 WIB

    $this->actingAs($admin)
        ->get(route('admin.log.index', ['dari' => '2026-01-10', 'sampai' => '2026-01-10']))
        ->assertOk()
        ->assertSee('Log batas awal hari')
        ->assertSee('Log batas akhir hari')
        ->assertDontSee('Log batas sebelum hari')
        ->assertDontSee('Log batas sesudah hari');
});

it('menampilkan detail log beserta perangkat dan data masukan', function () {
    $admin = User::factory()->admin()->create();
    $log = buatLogUji([
        'nama_akun' => 'Akun Detail',
        'deskripsi' => 'Mengubah data uji detail',
        'modul' => 'Pegawai',
        'aksi' => 'ubah',
        'metode' => 'PUT',
        'rute' => 'admin.pegawai.update',
        'url' => 'http://localhost/admin/pegawai/1',
        'ip' => '10.1.2.3',
        'perangkat' => 'Ponsel',
        'sistem_operasi' => 'Android',
        'peramban' => 'Chrome',
        'status_http' => 302,
        'properti' => ['nama' => 'Budi', 'password' => '[disembunyikan]'],
    ]);

    $this->actingAs($admin)
        ->get(route('admin.log.show', $log))
        ->assertOk()
        ->assertSee('Mengubah data uji detail')
        ->assertSee('Akun Detail')
        ->assertSee('Ponsel')
        ->assertSee('Android')
        ->assertSee('Chrome')
        ->assertSee('10.1.2.3')
        ->assertSee('Budi')
        ->assertSee('[disembunyikan]');
});
