<?php

use App\Actions\Laporan\HitungPotonganCutiSakitAction;
use App\Actions\Laporan\HitungPotonganTunjanganKinerjaAction;
use App\Actions\Tukin\AmbilDetailTukinAction;
use App\Models\Cuti;
use App\Models\JamKerja;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\Presensi;
use App\Models\TukinNominal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00', 'Asia/Jakarta'));
    config(['presensi.zona_waktu' => 'Asia/Jakarta']);

    $this->cutiSakit = Cuti::factory()->create([
        'kode' => 'C05',
        'nama' => 'Cuti Sakit',
        'maks_hari' => null,
        'kuota' => null,
        'maks_bawa' => 0,
    ]);

    $this->pegawai = Pegawai::factory()->create(['nama' => 'Budi Santoso']);
    $this->hitung = app(HitungPotonganCutiSakitAction::class);
});

function buatPengajuanSakit(Pegawai $pegawai, Cuti $cuti, string $mulai, string $selesai, bool $rawatInap = false): Pengajuan
{
    return Pengajuan::factory()->create([
        'id_pegawai' => $pegawai->id,
        'id_cuti' => $cuti->id,
        'tanggal_mulai' => $mulai,
        'tanggal_berakhir' => $selesai,
        'jenis' => 'cuti',
        'rawat_inap' => $rawatInap,
        'status' => 'approved',
    ]);
}

it('does not deduct tukin for sick leave of 3 working days or less', function () {
    // Senin 2026-11-23 s.d. Rabu 2026-11-25 = 3 hari kerja
    buatPengajuanSakit($this->pegawai, $this->cutiSakit, '2026-11-23', '2026-11-25');

    $hasil = ($this->hitung)($this->pegawai, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));

    expect($hasil['persen'])->toBe(0.0)
        ->and($hasil['rincian'])->toHaveCount(1)
        ->and($hasil['rincian'][0]['hari_dihitung'])->toBe(0)
        ->and($hasil['rincian'][0]['batas_bebas'])->toBe(3);
});

it('deducts 2.5 percent starting from the 4th working day', function () {
    // Senin 2026-11-23 s.d. Kamis 2026-11-26 = 4 hari kerja
    buatPengajuanSakit($this->pegawai, $this->cutiSakit, '2026-11-23', '2026-11-26');

    $hasil = ($this->hitung)($this->pegawai, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));

    expect($hasil['persen'])->toBe(2.5)
        ->and($hasil['rincian'][0]['hari_dihitung'])->toBe(1);
});

it('deducts 7.5 percent for 6 working days of sick leave', function () {
    // Senin 2026-11-23 s.d. Sabtu 2026-11-28 = 6 hari kerja (Sen–Sab, Sab tidak dihitung)
    // Sebenarnya Sen–Jum = 5 hari, tapi kita pakai rentang yang menghasilkan 6 hari kerja.
    // Senin 2026-11-23 s.d. Selasa 2026-12-01 = 7 hari kerja? Tidak.
    // Mari kita pakai: Jumat 2026-11-20 s.d. Kamis 2026-11-26 = Jum, Sen, Sel, Rab, Kam = 5 hari.
    // Atau: Rabu 2026-11-18 s.d. Selasa 2026-11-24 = Rab, Kam, Jum, Sen, Sel = 5 hari.
    // Untuk 6 hari kerja: Senin 2026-11-16 s.d. Sabtu 2026-11-21 = Sen, Sel, Rab, Kam, Jum = 5 hari.
    // Senin 2026-11-16 s.d. Minggu 2026-11-22 = Sen, Sel, Rab, Kam, Jum = 5 hari.
    // Senin 2026-11-16 s.d. Senin 2026-11-23 = Sen, Sel, Rab, Kam, Jum, Sen = 6 hari kerja.
    buatPengajuanSakit($this->pegawai, $this->cutiSakit, '2026-11-16', '2026-11-23');

    $hasil = ($this->hitung)($this->pegawai, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));

    expect($hasil['persen'])->toBe(7.5)
        ->and($hasil['rincian'][0]['hari_dihitung'])->toBe(3);
});

it('does not deduct tukin for hospitalized sick leave of 25 working days or less', function () {
    // Senin 2026-01-05 s.d. Jumat 2026-02-06 = 25 hari kerja
    buatPengajuanSakit($this->pegawai, $this->cutiSakit, '2026-01-05', '2026-02-06', rawatInap: true);

    $hasil = ($this->hitung)($this->pegawai, CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-12-31'));

    expect($hasil['persen'])->toBe(0.0)
        ->and($hasil['rincian'][0]['batas_bebas'])->toBe(25)
        ->and($hasil['rincian'][0]['hari_dihitung'])->toBe(0);
});

it('deducts 2.5 percent starting from the 26th working day for hospitalized sick leave', function () {
    // Senin 2026-01-05 s.d. Senin 2026-02-09 = 26 hari kerja
    buatPengajuanSakit($this->pegawai, $this->cutiSakit, '2026-01-05', '2026-02-09', rawatInap: true);

    $hasil = ($this->hitung)($this->pegawai, CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-12-31'));

    expect($hasil['persen'])->toBe(2.5)
        ->and($hasil['rincian'][0]['hari_dihitung'])->toBe(1);
});

it('keeps position correct when the episode crosses a month boundary', function () {
    // Jumat 2026-11-27 s.d. Rabu 2026-12-02 = Jum, Sen, Sel, Rab = 4 hari kerja
    // Posisi: Jum=1, Sen=2, Sel=3, Rab=4 → hari ke-4 kena 2,5%
    buatPengajuanSakit($this->pegawai, $this->cutiSakit, '2026-11-27', '2026-12-02');

    // Hitung untuk Desember saja
    $hasilDesember = ($this->hitung)($this->pegawai, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'));

    // Desember: Sen=2, Sel=3, Rab=4 → hanya Rab yang kena (posisi 4 > 3)
    expect($hasilDesember['persen'])->toBe(2.5)
        ->and($hasilDesember['rincian'][0]['hari_dihitung'])->toBe(1);

    // Hitung untuk November saja
    $hasilNovember = ($this->hitung)($this->pegawai, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));

    // November: Jum=1 → tidak kena
    expect($hasilNovember['persen'])->toBe(0.0)
        ->and($hasilNovember['rincian'][0]['hari_dihitung'])->toBe(0);
});

it('supports legacy sick leave rows with jenis=sakit', function () {
    $pengajuan = Pengajuan::factory()->sakit()->create([
        'id_pegawai' => $this->pegawai->id,
        'tanggal_mulai' => '2026-11-23',
        'tanggal_berakhir' => '2026-11-26',
        'status' => 'approved',
    ]);

    $hasil = ($this->hitung)($this->pegawai, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));

    expect($hasil['persen'])->toBe(2.5)
        ->and($hasil['rincian'])->toHaveCount(1)
        ->and($hasil['rincian'][0]['pengajuan_id'])->toBe($pengajuan->id)
        ->and($hasil['rincian'][0]['rawat_inap'])->toBeFalse();
});

it('includes sick leave deduction in totalPersen of HitungPotonganTunjanganKinerjaAction', function () {
    $shift = JamKerja::factory()->create([
        'kode' => 'JK01',
        'nama' => 'Shift Pagi',
        'jam_masuk' => '07:30:00',
        'jam_pulang' => '16:00:00',
    ]);

    Presensi::factory()->create([
        'id_pegawai' => $this->pegawai->id,
        'id_jam_kerja' => $shift->id,
        'tgl_presensi' => '2026-11-02',
        'jam_masuk' => '08:00:00',
        'jam_keluar' => '16:00:00',
        'status' => 'hadir',
    ]);

    // 4 hari kerja → 2,5%
    buatPengajuanSakit($this->pegawai, $this->cutiSakit, '2026-11-23', '2026-11-26');

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $this->pegawai,
        CarbonImmutable::parse('2026-11-01'),
        CarbonImmutable::parse('2026-11-30'),
    );

    // TL1 = 1,00% (30 menit terlambat), PSW = 0, Cuti Sakit = 2,50%
    expect($hasil['ringkasan']['totalPersenTl'])->toBe(1.0)
        ->and($hasil['ringkasan']['totalPersenPsw'])->toBe(0.0)
        ->and($hasil['ringkasan']['persenCutiSakit'])->toBe(2.5)
        ->and($hasil['ringkasan']['totalPersen'])->toBe(3.5);
});

it('shows cuti sakit deduction on the admin tukin page', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    buatPengajuanSakit($this->pegawai, $this->cutiSakit, '2026-11-23', '2026-11-26');

    $this->actingAs($admin)->get(route('admin.tukin.index', [
        'id_pegawai' => $this->pegawai->id,
        'bulan' => 11,
        'tahun' => 2026,
    ]))
        ->assertOk()
        ->assertSee('Cuti Sakit')
        ->assertSee('2,50%');
});

it('shows cuti sakit deduction on the pegawai tukin page', function () {
    $user = User::factory()->create(['role' => 'pegawai']);
    $pegawai = Pegawai::factory()->create(['user_id' => $user->id, 'nama' => 'Budi Santoso']);

    buatPengajuanSakit($pegawai, $this->cutiSakit, '2026-11-23', '2026-11-26');

    $this->actingAs($user)->get(route('tukin.index', ['bulan' => 11, 'tahun' => 2026]))
        ->assertOk()
        ->assertSee('Cuti Sakit')
        ->assertSee('2,50%');
});

it('includes cuti sakit in tukin nominal calculation', function () {
    $pegawai = Pegawai::factory()->create([
        'nama' => 'Budi Santoso',
        'jabatan' => 'Staf Program',
    ]);
    TukinNominal::query()->create(['jabatan' => 'Staf Program', 'nominal' => 10000000]);

    // TL1 = 1,00% via presensi
    $shift = JamKerja::factory()->create([
        'kode' => 'JK01',
        'nama' => 'Shift Pagi',
        'jam_masuk' => '07:30:00',
        'jam_pulang' => '16:00:00',
    ]);
    Presensi::factory()->create([
        'id_pegawai' => $pegawai->id,
        'id_jam_kerja' => $shift->id,
        'tgl_presensi' => '2026-11-02',
        'jam_masuk' => '08:00:00',
        'jam_keluar' => '16:00:00',
        'status' => 'hadir',
    ]);

    // Cuti sakit 4 hari = 2,5%
    buatPengajuanSakit($pegawai, $this->cutiSakit, '2026-11-23', '2026-11-26');

    $detail = app(AmbilDetailTukinAction::class)($pegawai, 2026, 11);

    // Total: 1,00% (TL) + 2,50% (sakit) = 3,50%
    // Potongan: 10.000.000 * 3,50 / 100 = 350.000
    expect($detail['ringkasan']['totalPersenAkhir'])->toBe(3.5)
        ->and($detail['ringkasan']['potonganNominal'])->toBe(350000);
});
