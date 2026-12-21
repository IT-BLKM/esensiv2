<?php

use App\Actions\Pengajuan\DaftarHariKerjaAction;
use App\Actions\Wfh\CatatHistoriWfhAction;
use App\Actions\Wfh\TentukanShiftEfektifAction;
use App\Models\JamKerja;
use App\Models\KonfigurasiJamKerja;
use App\Models\Pegawai;
use App\Models\PegawaiWfhKelompok;
use App\Models\Pengaturan;
use App\Models\WfhHari;
use App\Models\WfhJadwal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    config([
        'presensi.zona_waktu' => 'Asia/Jakarta',
        'presensi.kode_jam_kerja_diabaikan' => ['JK03'],
    ]);
});

/**
 * @return array{JK01: JamKerja, JK02: JamKerja, JWFH: JamKerja, JK03: JamKerja}
 */
function shiftRollingUntukUji(): array
{
    return [
        'JK01' => JamKerja::factory()->create(['kode' => 'JK01', 'nama' => 'Senin-Kamis', 'jam_pulang' => '16:00:00']),
        'JK02' => JamKerja::factory()->create(['kode' => 'JK02', 'nama' => 'Kantor', 'jam_pulang' => '16:30:00']),
        'JWFH' => JamKerja::factory()->create(['kode' => 'JWFH', 'nama' => 'Work From Home', 'jam_pulang' => '16:30:00', 'wfh' => true]),
        'JK03' => JamKerja::factory()->create(['kode' => 'JK03', 'nama' => 'Akhir pekan']),
    ];
}

function jadwalkanHariKerja(Pegawai $pegawai, JamKerja $shift, array $hari = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat']): void
{
    foreach ($hari as $namaHari) {
        KonfigurasiJamKerja::factory()->create([
            'id_pegawai' => $pegawai->id,
            'id_jam_kerja' => $shift->id,
            'hari' => $namaHari,
        ]);
    }
}

function aktifkanRollingWfhUji(string $mingguAcuan = '2026-12-07', string $kelompokAcuan = 'A', ?string $grup = null): void
{
    Pengaturan::simpan('wfh_aktif', '1');
    Pengaturan::simpan('wfh_minggu_acuan', $mingguAcuan);
    Pengaturan::simpan('wfh_kelompok_acuan', $kelompokAcuan);

    if ($grup !== null) {
        Pengaturan::simpan('wfh_grup', $grup);
    }

    app(CatatHistoriWfhAction::class)(CarbonImmutable::parse('2000-01-01'));
}

it('keeps the scheduled shift when rolling is not active', function () {
    $shift = shiftRollingUntukUji();
    $pegawai = Pegawai::factory()->withKelompokWfh('A')->create();
    jadwalkanHariKerja($pegawai, $shift['JK01']);

    $hasil = app(TentukanShiftEfektifAction::class)($pegawai, CarbonImmutable::parse('2026-12-07', 'Asia/Jakarta'));

    expect($hasil?->kode)->toBe('JK01');
});

it('puts the reference group on JWFH during the reference week', function () {
    $shift = shiftRollingUntukUji();
    aktifkanRollingWfhUji('2026-12-07', 'A');

    $kelompokA = Pegawai::factory()->withKelompokWfh('A')->create();
    $kelompokB = Pegawai::factory()->withKelompokWfh('B')->create();
    jadwalkanHariKerja($kelompokA, $shift['JK01']);
    jadwalkanHariKerja($kelompokB, $shift['JK01']);

    $resolver = app(TentukanShiftEfektifAction::class);
    $rabu = CarbonImmutable::parse('2026-12-09', 'Asia/Jakarta');

    expect($resolver($kelompokA, $rabu)?->kode)->toBe('JWFH')
        ->and($resolver($kelompokB, $rabu)?->kode)->toBe('JK02');
});

it('swaps the WFH group on the following week', function () {
    $shift = shiftRollingUntukUji();
    aktifkanRollingWfhUji('2026-12-07', 'A');

    $kelompokA = Pegawai::factory()->withKelompokWfh('A')->create();
    $kelompokB = Pegawai::factory()->withKelompokWfh('B')->create();
    jadwalkanHariKerja($kelompokA, $shift['JK01']);
    jadwalkanHariKerja($kelompokB, $shift['JK01']);

    $resolver = app(TentukanShiftEfektifAction::class);
    $seninBerikutnya = CarbonImmutable::parse('2026-12-14', 'Asia/Jakarta');

    expect($resolver($kelompokA, $seninBerikutnya)?->kode)->toBe('JK02')
        ->and($resolver($kelompokB, $seninBerikutnya)?->kode)->toBe('JWFH');
});

it('uses the date schedule ahead of the weekly rotation', function () {
    $shift = shiftRollingUntukUji();
    aktifkanRollingWfhUji('2026-12-07', 'A');

    // Rotasi minggu itu menempatkan A WFH, jadwal tanggal menimpa ke B.
    WfhJadwal::query()->create(['tanggal' => '2026-12-09', 'kelompok' => 'B']);

    $kelompokA = Pegawai::factory()->withKelompokWfh('A')->create();
    $kelompokB = Pegawai::factory()->withKelompokWfh('B')->create();
    jadwalkanHariKerja($kelompokA, $shift['JK01']);
    jadwalkanHariKerja($kelompokB, $shift['JK01']);

    $resolver = app(TentukanShiftEfektifAction::class);
    $rabu = CarbonImmutable::parse('2026-12-09', 'Asia/Jakarta');

    expect($resolver($kelompokA, $rabu)?->kode)->toBe('JK01')
        ->and($resolver($kelompokB, $rabu)?->kode)->toBe('JWFH');
});

it('applies the date schedule even when rolling is off', function () {
    $shift = shiftRollingUntukUji();
    WfhJadwal::query()->create(['tanggal' => '2026-12-23', 'kelompok' => 'A']);

    $kelompokA = Pegawai::factory()->withKelompokWfh('A')->create();
    $kelompokB = Pegawai::factory()->withKelompokWfh('B')->create();
    jadwalkanHariKerja($kelompokA, $shift['JK01']);
    jadwalkanHariKerja($kelompokB, $shift['JK01']);

    $resolver = app(TentukanShiftEfektifAction::class);
    $tanggal = CarbonImmutable::parse('2026-12-23', 'Asia/Jakarta');

    expect($resolver($kelompokA, $tanggal)?->kode)->toBe('JWFH')
        ->and($resolver($kelompokB, $tanggal)?->kode)->toBe('JK01');
});

it('supports both groups wfh on one date and leaves other dates normal', function () {
    $shift = shiftRollingUntukUji();
    WfhJadwal::query()->create(['tanggal' => '2027-01-04', 'kelompok' => 'A']);
    WfhJadwal::query()->create(['tanggal' => '2027-01-04', 'kelompok' => 'B']);

    $pegawai = Pegawai::factory()->withKelompokWfh('A')->create();
    jadwalkanHariKerja($pegawai, $shift['JK01']);

    $resolver = app(TentukanShiftEfektifAction::class);

    expect($resolver($pegawai, CarbonImmutable::parse('2027-01-04', 'Asia/Jakarta'))?->kode)->toBe('JWFH')
        ->and($resolver($pegawai, CarbonImmutable::parse('2027-01-05', 'Asia/Jakarta'))?->kode)->toBe('JK01');
});

it('does not override an excluded shift on a scheduled date', function () {
    $shift = shiftRollingUntukUji();
    WfhJadwal::query()->create(['tanggal' => '2026-12-12', 'kelompok' => 'A']);

    $pegawai = Pegawai::factory()->withKelompokWfh('A')->create();
    jadwalkanHariKerja($pegawai, $shift['JK03'], ['Sabtu']);

    $hasil = app(TentukanShiftEfektifAction::class)($pegawai, CarbonImmutable::parse('2026-12-12', 'Asia/Jakarta'));

    expect($hasil?->kode)->toBe('JK03');
});

it('resolves the shift using the office date for a utc timestamp', function () {
    $shift = shiftRollingUntukUji();
    WfhJadwal::query()->create(['tanggal' => '2026-12-15', 'kelompok' => 'A']);

    $pegawai = Pegawai::factory()->withKelompokWfh('A')->create();
    jadwalkanHariKerja($pegawai, $shift['JK01']);

    // 14 Des 18:00 UTC = 15 Des 01:00 WIB.
    $hasil = app(TentukanShiftEfektifAction::class)(
        $pegawai,
        CarbonImmutable::parse('2026-12-14 18:00:00', 'UTC'),
    );

    expect($hasil?->kode)->toBe('JWFH');
});

it('applies group membership only within its date range', function () {
    $shift = shiftRollingUntukUji();
    aktifkanRollingWfhUji('2026-12-07', 'A');

    $pegawai = Pegawai::factory()->create();
    jadwalkanHariKerja($pegawai, $shift['JK01']);
    PegawaiWfhKelompok::query()->create([
        'id_pegawai' => $pegawai->id,
        'kelompok' => 'A',
        'mulai' => '2026-12-08',
        'sampai' => '2026-12-09',
    ]);

    $resolver = app(TentukanShiftEfektifAction::class);

    expect($resolver($pegawai, CarbonImmutable::parse('2026-12-07', 'Asia/Jakarta'))?->kode)->toBe('JK01')
        ->and($resolver($pegawai, CarbonImmutable::parse('2026-12-09', 'Asia/Jakarta'))?->kode)->toBe('JWFH')
        ->and($resolver($pegawai, CarbonImmutable::parse('2026-12-10', 'Asia/Jakarta'))?->kode)->toBe('JK01');
});

it('keeps the scheduled shift when the wfh shift is missing', function () {
    $jk01 = JamKerja::factory()->create(['kode' => 'JK01', 'nama' => 'Senin-Kamis']);
    WfhJadwal::query()->create(['tanggal' => '2026-12-23', 'kelompok' => 'A']);

    $pegawai = Pegawai::factory()->withKelompokWfh('A')->create();
    jadwalkanHariKerja($pegawai, $jk01);

    $hasil = app(TentukanShiftEfektifAction::class)($pegawai, CarbonImmutable::parse('2026-12-23', 'Asia/Jakarta'));

    expect($hasil?->kode)->toBe('JK01');
});

it('keeps the normal shift outside the WFH day pattern', function () {
    $shift = shiftRollingUntukUji();

    // Pola hanya Jumat: Senin harus kembali ke jadwal normal, bukan JK02.
    WfhHari::query()->create(['kelompok' => 'A', 'hari' => 'Jumat']);
    WfhHari::query()->create(['kelompok' => 'B', 'hari' => 'Jumat']);
    aktifkanRollingWfhUji('2026-12-07', 'A');

    $kelompokA = Pegawai::factory()->withKelompokWfh('A')->create();
    $kelompokB = Pegawai::factory()->withKelompokWfh('B')->create();
    jadwalkanHariKerja($kelompokA, $shift['JK01']);
    jadwalkanHariKerja($kelompokB, $shift['JK01']);

    $resolver = app(TentukanShiftEfektifAction::class);
    $senin = CarbonImmutable::parse('2026-12-07', 'Asia/Jakarta');
    $jumat = CarbonImmutable::parse('2026-12-11', 'Asia/Jakarta');

    expect($resolver($kelompokA, $senin)?->kode)->toBe('JK01')
        ->and($resolver($kelompokB, $senin)?->kode)->toBe('JK01')
        ->and($resolver($kelompokA, $jumat)?->kode)->toBe('JWFH')
        ->and($resolver($kelompokB, $jumat)?->kode)->toBe('JK02');
});

it('returns to the reference group two weeks later and keeps parity before the reference', function () {
    $shift = shiftRollingUntukUji();
    aktifkanRollingWfhUji('2026-12-07', 'B');

    $kelompokA = Pegawai::factory()->withKelompokWfh('A')->create();
    $kelompokB = Pegawai::factory()->withKelompokWfh('B')->create();
    jadwalkanHariKerja($kelompokA, $shift['JK01']);
    jadwalkanHariKerja($kelompokB, $shift['JK01']);

    $resolver = app(TentukanShiftEfektifAction::class);

    expect($resolver($kelompokB, CarbonImmutable::parse('2026-12-21', 'Asia/Jakarta'))?->kode)->toBe('JWFH')
        ->and($resolver($kelompokA, CarbonImmutable::parse('2026-12-21', 'Asia/Jakarta'))?->kode)->toBe('JK02')
        ->and($resolver($kelompokA, CarbonImmutable::parse('2026-11-30', 'Asia/Jakarta'))?->kode)->toBe('JWFH')
        ->and($resolver($kelompokB, CarbonImmutable::parse('2026-11-30', 'Asia/Jakarta'))?->kode)->toBe('JK02');
});

it('keeps the scheduled shift for a pegawai without a group', function () {
    $shift = shiftRollingUntukUji();
    aktifkanRollingWfhUji();

    $pegawai = Pegawai::factory()->create();
    jadwalkanHariKerja($pegawai, $shift['JK01']);

    $hasil = app(TentukanShiftEfektifAction::class)($pegawai, CarbonImmutable::parse('2026-12-07', 'Asia/Jakarta'));

    expect($hasil?->kode)->toBe('JK01');
});

it('does not override a shift that is excluded from rolling', function () {
    $shift = shiftRollingUntukUji();
    aktifkanRollingWfhUji('2026-12-07', 'A');

    $pegawai = Pegawai::factory()->withKelompokWfh('A')->create();
    jadwalkanHariKerja($pegawai, $shift['JK03'], ['Sabtu']);

    $hasil = app(TentukanShiftEfektifAction::class)($pegawai, CarbonImmutable::parse('2026-12-12', 'Asia/Jakarta'));

    expect($hasil?->kode)->toBe('JK03');
});

it('uses the effective shift when listing working days for approval', function () {
    $shift = shiftRollingUntukUji();
    aktifkanRollingWfhUji('2026-12-07', 'A');

    $kelompokA = Pegawai::factory()->withKelompokWfh('A')->create();
    $kelompokB = Pegawai::factory()->withKelompokWfh('B')->create();
    jadwalkanHariKerja($kelompokA, $shift['JK01']);
    jadwalkanHariKerja($kelompokB, $shift['JK01']);

    $mulai = CarbonImmutable::parse('2026-12-07', 'Asia/Jakarta');
    $selesai = CarbonImmutable::parse('2026-12-11', 'Asia/Jakarta');
    $daftarA = app(DaftarHariKerjaAction::class)($kelompokA, $mulai, $selesai);
    $daftarB = app(DaftarHariKerjaAction::class)($kelompokB, $mulai, $selesai);

    expect(array_column($daftarA, 'id_jam_kerja'))->each->toBe($shift['JWFH']->id)
        ->and(array_column($daftarB, 'id_jam_kerja'))->each->toBe($shift['JK02']->id);
});

it('keeps a pegawai in two groups on WFH every week', function () {
    $shift = shiftRollingUntukUji();
    aktifkanRollingWfhUji('2026-12-07', 'A');

    $pegawai = Pegawai::factory()->withKelompokWfh('A', 'B')->create();
    jadwalkanHariKerja($pegawai, $shift['JK01']);

    $resolver = app(TentukanShiftEfektifAction::class);

    expect($resolver($pegawai, CarbonImmutable::parse('2026-12-09', 'Asia/Jakarta'))?->kode)->toBe('JWFH')
        ->and($resolver($pegawai, CarbonImmutable::parse('2026-12-16', 'Asia/Jakarta'))?->kode)->toBe('JWFH');
});

it('keeps event groups out of the weekly rotation', function () {
    $shift = shiftRollingUntukUji();
    aktifkanRollingWfhUji('2026-12-07', 'A', 'A,B');
    Pengaturan::simpan('wfh_grup_acara', '23DES');

    $kelompokA = Pegawai::factory()->withKelompokWfh('A')->create();
    $acara = Pegawai::factory()->withKelompokWfh('23DES')->create();
    jadwalkanHariKerja($kelompokA, $shift['JK01']);
    jadwalkanHariKerja($acara, $shift['JK01']);

    $resolver = app(TentukanShiftEfektifAction::class);

    // Giliran tetap A -> B; kelompok acara tidak pernah dipilih rolling.
    expect($resolver->daftarGrup())->toBe(['A', 'B'])
        ->and($resolver->daftarGrupAcara())->toBe(['23DES'])
        ->and($resolver->semuaGrup())->toBe(['A', 'B', '23DES'])
        ->and($resolver->kelompokWfh(CarbonImmutable::parse('2026-12-14', 'Asia/Jakarta')))->toBe('B')
        ->and($resolver($acara, CarbonImmutable::parse('2026-12-09', 'Asia/Jakarta'))?->kode)->toBe('JK02');
});

it('applies a date schedule to an event group outside the rolling list', function () {
    $shift = shiftRollingUntukUji();
    Pengaturan::simpan('wfh_grup', 'A,B');
    Pengaturan::simpan('wfh_grup_acara', '23DES');
    WfhJadwal::query()->create(['tanggal' => '2026-12-23', 'kelompok' => '23DES']);

    $acara = Pegawai::factory()->withKelompokWfh('23DES')->create();
    $kelompokA = Pegawai::factory()->withKelompokWfh('A')->create();
    jadwalkanHariKerja($acara, $shift['JK01']);
    jadwalkanHariKerja($kelompokA, $shift['JK01']);

    $resolver = app(TentukanShiftEfektifAction::class);
    $rabu = CarbonImmutable::parse('2026-12-23', 'Asia/Jakarta');

    expect($resolver($acara, $rabu)?->kode)->toBe('JWFH')
        ->and($resolver($kelompokA, $rabu)?->kode)->toBe('JK01');
});

it('keeps an overnight shift but still treats the day as wfh', function () {
    shiftRollingUntukUji();
    $malam = JamKerja::factory()->create([
        'kode' => 'JMLM',
        'nama' => 'Shift Malam',
        'awal_masuk' => '21:00:00',
        'jam_masuk' => '22:00:00',
        'akhir_masuk' => '23:00:00',
        'jam_pulang' => '06:00:00',
    ]);
    aktifkanRollingWfhUji('2026-12-07', 'A');

    $pegawai = Pegawai::factory()->withKelompokWfh('A')->create();
    jadwalkanHariKerja($pegawai, $malam);

    $resolver = app(TentukanShiftEfektifAction::class);
    $rabu = CarbonImmutable::parse('2026-12-09', 'Asia/Jakarta');

    expect($resolver($pegawai, $rabu)?->kode)->toBe('JMLM')
        ->and($resolver->wfhPada($pegawai, $rabu))->toBeTrue();
});

it('does not postpone the opening time of an early shift', function () {
    shiftRollingUntukUji();
    $pagi = JamKerja::factory()->create([
        'kode' => 'PAGI',
        'nama' => 'Shift Pagi',
        'awal_masuk' => '05:30:00',
        'jam_masuk' => '06:00:00',
        'akhir_masuk' => '07:00:00',
        'jam_pulang' => '14:00:00',
    ]);
    aktifkanRollingWfhUji('2026-12-07', 'A');

    $pegawai = Pegawai::factory()->withKelompokWfh('A')->create();
    jadwalkanHariKerja($pegawai, $pagi);

    $resolver = app(TentukanShiftEfektifAction::class);
    $rabu = CarbonImmutable::parse('2026-12-09', 'Asia/Jakarta');

    expect($resolver($pegawai, $rabu)?->kode)->toBe('PAGI')
        ->and($resolver->wfhPada($pegawai, $rabu))->toBeTrue();
});

it('does not force the office shift onto an overnight shift of another group', function () {
    shiftRollingUntukUji();
    $malam = JamKerja::factory()->create([
        'kode' => 'JMLM',
        'nama' => 'Shift Malam',
        'awal_masuk' => '21:00:00',
        'jam_masuk' => '22:00:00',
        'akhir_masuk' => '23:00:00',
        'jam_pulang' => '06:00:00',
    ]);
    aktifkanRollingWfhUji('2026-12-07', 'A');

    $pegawai = Pegawai::factory()->withKelompokWfh('B')->create();
    jadwalkanHariKerja($pegawai, $malam);

    $resolver = app(TentukanShiftEfektifAction::class);
    $rabu = CarbonImmutable::parse('2026-12-09', 'Asia/Jakarta');

    expect($resolver($pegawai, $rabu)?->kode)->toBe('JMLM')
        ->and($resolver->wfhPada($pegawai, $rabu))->toBeFalse();
});

it('uses the weekday closing time when wfh on a wednesday', function () {
    $shift = shiftRollingUntukUji();
    WfhJadwal::query()->create(['tanggal' => '2026-12-23', 'kelompok' => 'A']);

    $kelompokA = Pegawai::factory()->withKelompokWfh('A')->create();
    $kelompokB = Pegawai::factory()->withKelompokWfh('B')->create();
    jadwalkanHariKerja($kelompokA, $shift['JK01']);
    jadwalkanHariKerja($kelompokB, $shift['JK01']);

    $resolver = app(TentukanShiftEfektifAction::class);
    $rabu = CarbonImmutable::parse('2026-12-23', 'Asia/Jakarta');

    expect($resolver($kelompokA, $rabu)?->kode)->toBe('JWFH')
        ->and($resolver($kelompokA, $rabu)?->jam_pulang)->toBe('16:00:00')
        ->and($resolver($kelompokB, $rabu)?->kode)->toBe('JK01')
        ->and($resolver($kelompokB, $rabu)?->jam_pulang)->toBe('16:00:00');
});

it('keeps the friday closing time when wfh on a friday', function () {
    $shift = shiftRollingUntukUji();
    WfhJadwal::query()->create(['tanggal' => '2026-12-25', 'kelompok' => 'A']);

    $pegawai = Pegawai::factory()->withKelompokWfh('A')->create();
    jadwalkanHariKerja($pegawai, $shift['JK02'], ['Jumat']);

    $hasil = app(TentukanShiftEfektifAction::class)($pegawai, CarbonImmutable::parse('2026-12-25', 'Asia/Jakarta'));

    expect($hasil?->kode)->toBe('JWFH')
        ->and($hasil?->jam_pulang)->toBe('16:30:00');
});

it('does not extend a custom shift when wfh', function () {
    shiftRollingUntukUji();
    $siang = JamKerja::factory()->create([
        'kode' => 'SIANG',
        'nama' => 'Shift Siang',
        'awal_masuk' => '08:00:00',
        'jam_masuk' => '08:30:00',
        'akhir_masuk' => '10:00:00',
        'jam_pulang' => '14:00:00',
    ]);
    aktifkanRollingWfhUji('2026-12-07', 'A');

    $pegawai = Pegawai::factory()->withKelompokWfh('A')->create();
    jadwalkanHariKerja($pegawai, $siang);

    $resolver = app(TentukanShiftEfektifAction::class);
    $rabu = CarbonImmutable::parse('2026-12-09', 'Asia/Jakarta');

    expect($resolver($pegawai, $rabu)?->kode)->toBe('JWFH')
        ->and($resolver($pegawai, $rabu)?->jam_pulang)->toBe('14:00:00');
});

it('keeps a shift that ends later than the wfh shift', function () {
    shiftRollingUntukUji();
    $sore = JamKerja::factory()->create([
        'kode' => 'SORE',
        'nama' => 'Shift Sore',
        'awal_masuk' => '08:00:00',
        'jam_masuk' => '08:30:00',
        'akhir_masuk' => '10:00:00',
        'jam_pulang' => '17:00:00',
    ]);
    aktifkanRollingWfhUji('2026-12-07', 'A');

    $pegawai = Pegawai::factory()->withKelompokWfh('A')->create();
    jadwalkanHariKerja($pegawai, $sore);

    $resolver = app(TentukanShiftEfektifAction::class);
    $rabu = CarbonImmutable::parse('2026-12-09', 'Asia/Jakarta');

    // JWFH pulang 16:30 lebih awal dari shift pegawai, jadi shift asli dipakai.
    expect($resolver($pegawai, $rabu)?->kode)->toBe('SORE')
        ->and($resolver($pegawai, $rabu)?->jam_pulang)->toBe('17:00:00')
        ->and($resolver->wfhPada($pegawai, $rabu))->toBeTrue();
});
