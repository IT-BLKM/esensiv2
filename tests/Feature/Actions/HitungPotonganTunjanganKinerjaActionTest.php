<?php

use App\Actions\Laporan\HitungPotonganTunjanganKinerjaAction;
use App\Models\HariLibur;
use App\Models\JamKerja;
use App\Models\KonfigurasiJamKerja;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\Pengaturan;
use App\Models\Presensi;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 09:00:00', 'Asia/Jakarta'));
    config([
        'presensi.zona_waktu' => 'Asia/Jakarta',
        'presensi.kode_jam_kerja_diabaikan' => ['JK03'],
    ]);
});

function shiftTunjangan(string $kode = 'JK01'): JamKerja
{
    return JamKerja::factory()->create([
        'kode' => $kode,
        'nama' => 'Shift '.$kode,
        'awal_masuk' => '07:00:00',
        'jam_masuk' => '07:30:00',
        'akhir_masuk' => '09:30:00',
        'jam_pulang' => '16:00:00',
    ]);
}

function presensiTunjangan(
    Pegawai $pegawai,
    JamKerja $shift,
    string $tanggal,
    ?string $jamMasuk = '07:30:00',
    ?string $jamKeluar = '16:00:00',
    string $status = 'hadir',
    ?Pengajuan $pengajuan = null,
): Presensi {
    return Presensi::factory()->create([
        'id_pegawai' => $pegawai->id,
        'id_jam_kerja' => $shift->id,
        'id_pengajuan' => $pengajuan?->id,
        'tgl_presensi' => $tanggal,
        'jam_masuk' => $jamMasuk,
        'jam_keluar' => $jamKeluar,
        'status' => $status,
    ]);
}

it('classifies lateness tiers at their boundaries', function (string $jamMasuk, ?string $level, float $persen, int $menit) {
    $pegawai = Pegawai::factory()->create();
    $shift = shiftTunjangan();
    $tanggal = '2026-11-02';

    presensiTunjangan($pegawai, $shift, $tanggal, $jamMasuk);

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse($tanggal),
        CarbonImmutable::parse($tanggal),
    );

    expect($hasil['baris'][0]['levelTl'])->toBe($level)
        ->and($hasil['baris'][0]['persenTl'])->toBe($persen)
        ->and($hasil['baris'][0]['menitTerlambat'])->toBe($menit);
})->with([
    'tepat waktu' => ['07:30:00', null, 0.0, 0],
    'telat 56 detik' => ['07:30:56', null, 0.0, 0],
    'telat 1 menit' => ['07:31:00', 'TL1', 1.0, 1],
    'telat 30 menit' => ['08:00:00', 'TL1', 1.0, 30],
    'telat 30 menit 59 detik' => ['08:00:59', 'TL1', 1.0, 30],
    'telat 31 menit' => ['08:01:00', 'TL2', 1.25, 31],
    'telat 60 menit' => ['08:30:00', 'TL2', 1.25, 60],
    'telat 61 menit' => ['08:31:00', 'TL3', 2.5, 61],
    'telat 90 menit' => ['09:00:00', 'TL3', 2.5, 90],
]);

it('uses the shift snapshot when the master shift changes', function () {
    $pegawai = Pegawai::factory()->create();
    $shift = shiftTunjangan();
    $presensi = presensiTunjangan($pegawai, $shift, '2026-11-02', '07:50:00', '16:00:00');

    $presensi->update([
        'shift_jam_masuk' => '07:30:00',
        'shift_jam_pulang' => '16:00:00',
    ]);

    // Master shift diubah setelah absen: laporan historis tidak boleh ikut berubah.
    $shift->update([
        'jam_masuk' => '08:00:00',
        'jam_pulang' => '15:00:00',
    ]);

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse('2026-11-02'),
        CarbonImmutable::parse('2026-11-02'),
    );

    expect($hasil['baris'][0]['menitTerlambat'])->toBe(20)
        ->and($hasil['baris'][0]['levelTl'])->toBe('TL1')
        ->and($hasil['baris'][0]['levelPsw'])->toBeNull();
});

it('handles a night shift that crosses midnight', function () {
    $pegawai = Pegawai::factory()->create();
    $shift = JamKerja::factory()->create([
        'kode' => 'JMLM',
        'nama' => 'Shift Malam',
        'awal_masuk' => '21:00:00',
        'jam_masuk' => '22:00:00',
        'akhir_masuk' => '23:00:00',
        'jam_pulang' => '06:00:00',
    ]);

    presensiTunjangan($pegawai, $shift, '2026-11-02', '22:00:00', '06:00:00');
    presensiTunjangan($pegawai, $shift, '2026-11-03', '22:30:00', '05:00:00');

    $action = app(HitungPotonganTunjanganKinerjaAction::class);
    $tepat = $action($pegawai, CarbonImmutable::parse('2026-11-02'), CarbonImmutable::parse('2026-11-02'));
    $cepat = $action($pegawai, CarbonImmutable::parse('2026-11-03'), CarbonImmutable::parse('2026-11-03'));

    expect($tepat['baris'][0]['levelTl'])->toBeNull()
        ->and($tepat['baris'][0]['levelPsw'])->toBeNull()
        ->and($cepat['baris'][0]['levelPsw'])->toBe('PSW2');
});

it('classifies early leave tiers at their boundaries', function (string $jamKeluar, ?string $level, float $persen, int $menit) {
    $pegawai = Pegawai::factory()->create();
    $shift = shiftTunjangan();
    $tanggal = '2026-11-03';

    presensiTunjangan($pegawai, $shift, $tanggal, '07:30:00', $jamKeluar);

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse($tanggal),
        CarbonImmutable::parse($tanggal),
    );

    expect($hasil['baris'][0]['levelPsw'])->toBe($level)
        ->and($hasil['baris'][0]['persenPsw'])->toBe($persen)
        ->and($hasil['baris'][0]['menitPulangCepat'])->toBe($menit);
})->with([
    'tepat pulang' => ['16:00:00', null, 0.0, 0],
    'pulang 30 detik cepat' => ['15:59:30', null, 0.0, 0],
    'pulang 1 menit cepat' => ['15:59:00', 'PSW1', 0.5, 1],
    'pulang 30 menit cepat' => ['15:30:00', 'PSW1', 0.5, 30],
    'pulang 31 menit cepat' => ['15:29:00', 'PSW2', 1.0, 31],
    'pulang 60 menit cepat' => ['15:00:00', 'PSW2', 1.0, 60],
    'pulang 61 menit cepat' => ['14:59:00', 'PSW3', 1.25, 61],
    'pulang 90 menit cepat' => ['14:30:00', 'PSW3', 1.25, 90],
    'pulang 91 menit cepat' => ['14:29:00', 'PSW4', 2.5, 91],
]);

it('classifies a check out past the late limit as PSW4', function () {
    $pegawai = Pegawai::factory()->create();
    $shift = shiftTunjangan();
    $tanggal = '2026-11-05';

    // Batas akhir pulang = 16:00 + 60 menit = 17:00; 17:01 sudah lewat.
    presensiTunjangan($pegawai, $shift, $tanggal, '07:30:00', '17:01:00');

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse($tanggal),
        CarbonImmutable::parse($tanggal),
    );

    expect($hasil['baris'][0]['levelPsw'])->toBe('PSW4')
        ->and($hasil['baris'][0]['persenPsw'])->toBe(2.5)
        ->and($hasil['baris'][0]['menitPulangCepat'])->toBeNull();
});

it('keeps a check out inside the late limit clean', function () {
    $pegawai = Pegawai::factory()->create();
    $shift = shiftTunjangan();
    $tanggal = '2026-11-06';

    // Menit sebelum batas 17:00: bukan pulang cepat dan bukan PSW4.
    presensiTunjangan($pegawai, $shift, $tanggal, '07:30:00', '16:59:00');

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse($tanggal),
        CarbonImmutable::parse($tanggal),
    );

    expect($hasil['baris'][0]['levelPsw'])->toBeNull()
        ->and($hasil['baris'][0]['persenPsw'])->toBe(0.0)
        ->and($hasil['baris'][0]['menitPulangCepat'])->toBe(0);
});

it('accepts a late check out until the configured last checkout time', function () {
    Pengaturan::simpan('batas_akhir_pulang', '21:00');

    $pegawai = Pegawai::factory()->create();
    $shift = shiftTunjangan();

    // Target pulang 16:00: batas bawaan 17:00, batas admin 21:00.
    presensiTunjangan($pegawai, $shift, '2026-11-10', '07:30:00', '20:59:00');
    presensiTunjangan($pegawai, $shift, '2026-11-11', '07:30:00', '21:00:00');
    presensiTunjangan($pegawai, $shift, '2026-11-12', '07:30:00', '21:01:00');

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse('2026-11-10'),
        CarbonImmutable::parse('2026-11-12'),
    );

    expect($hasil['baris'][0]['levelPsw'])->toBeNull()
        ->and($hasil['baris'][1]['levelPsw'])->toBeNull()
        ->and($hasil['baris'][2]['levelPsw'])->toBe('PSW4');
});

it('anchors the configured checkout limit to the shift check-out date', function () {
    Pengaturan::simpan('batas_akhir_pulang', '08:00');

    $pegawai = Pegawai::factory()->create();
    $shift = JamKerja::factory()->create([
        'kode' => 'JKM',
        'nama' => 'Malam',
        'awal_masuk' => '21:00:00',
        'jam_masuk' => '22:00:00',
        'akhir_masuk' => '23:59:00',
        'jam_pulang' => '06:00:00',
    ]);

    // Shift malam pulang 06:00 H+1; batas admin 08:00 H+1 (bukan 08:00 hari presensi).
    presensiTunjangan($pegawai, $shift, '2026-11-10', '22:00:00', '07:59:00');
    presensiTunjangan($pegawai, $shift, '2026-11-11', '22:00:00', '08:01:00');

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse('2026-11-10'),
        CarbonImmutable::parse('2026-11-11'),
    );

    expect($hasil['baris'][0]['levelPsw'])->toBeNull()
        ->and($hasil['baris'][1]['levelPsw'])->toBe('PSW4');
});

it('extends the late limit by the lateness', function () {
    $pegawai = Pegawai::factory()->create();
    $shift = shiftTunjangan();

    // Telat 30 menit: batas akhir pulang = 16:00 + 30 + 60 = 17:30.
    presensiTunjangan($pegawai, $shift, '2026-11-07', '08:00:00', '17:20:00');
    presensiTunjangan($pegawai, $shift, '2026-11-08', '08:00:00', '17:31:00');

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse('2026-11-07'),
        CarbonImmutable::parse('2026-11-08'),
    );

    expect($hasil['baris'][0]['levelPsw'])->toBeNull()
        ->and($hasil['baris'][0]['penggantianTerpenuhi'])->toBeTrue()
        ->and($hasil['baris'][1]['levelPsw'])->toBe('PSW4')
        ->and($hasil['baris'][1]['levelTl'])->toBeNull();
});

it('does not treat the replacement window as PSW4', function () {
    $pegawai = Pegawai::factory()->create();
    $shift = shiftTunjangan();
    $tanggal = '2026-11-09';

    // Telat 20 menit: jendela penggantian 16:20–16:25, batas PSW4 17:20.
    presensiTunjangan($pegawai, $shift, $tanggal, '07:50:00', '16:22:00');

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse($tanggal),
        CarbonImmutable::parse($tanggal),
    );

    expect($hasil['baris'][0]['levelPsw'])->toBeNull()
        ->and($hasil['baris'][0]['levelTl'])->toBeNull()
        ->and($hasil['baris'][0]['penggantianTerpenuhi'])->toBeTrue();
});

it('treats hadir without check-in as TL3', function () {
    $pegawai = Pegawai::factory()->create();
    $shift = shiftTunjangan();
    $tanggal = '2026-11-04';

    presensiTunjangan($pegawai, $shift, $tanggal, null, '16:00:00');

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse($tanggal),
        CarbonImmutable::parse($tanggal),
    );

    expect($hasil['baris'][0]['levelTl'])->toBe('TL3')
        ->and($hasil['baris'][0]['persenTl'])->toBe(2.5)
        ->and($hasil['baris'][0]['menitTerlambat'])->toBeNull();
});

it('treats a missing check-out after the shift as PSW4', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 17:00:00', 'Asia/Jakarta'));

    $pegawai = Pegawai::factory()->create();
    $shift = shiftTunjangan();
    $tanggal = '2026-11-24';

    presensiTunjangan($pegawai, $shift, $tanggal, '07:30:00', null);

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse($tanggal),
        CarbonImmutable::parse($tanggal),
    );

    expect($hasil['baris'][0]['levelPsw'])->toBe('PSW4')
        ->and($hasil['baris'][0]['persenPsw'])->toBe(2.5)
        ->and($hasil['baris'][0]['menitPulangCepat'])->toBeNull();
});

it('does not decide a missing check-out before the shift ends today', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 15:00:00', 'Asia/Jakarta'));

    $pegawai = Pegawai::factory()->create();
    $shift = shiftTunjangan();
    $tanggal = '2026-11-25';

    presensiTunjangan($pegawai, $shift, $tanggal, '07:30:00', null);

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse($tanggal),
        CarbonImmutable::parse($tanggal),
    );

    expect($hasil['baris'][0]['levelPsw'])->toBeNull()
        ->and($hasil['baris'][0]['persenPsw'])->toBe(0.0);
});

it('ignores excluded shifts and half-day dinas luar', function () {
    $pegawai = Pegawai::factory()->create();
    $shiftDikecualikan = shiftTunjangan('JK03');
    $shiftNormal = shiftTunjangan('JK01');

    $dl = Pengajuan::factory()->create([
        'id_pegawai' => $pegawai->id,
        'id_cuti' => null,
        'tanggal_mulai' => '2026-11-05',
        'tanggal_berakhir' => '2026-11-05',
        'jenis' => 'dl',
        'mode_dl' => 'setengah',
        'keterangan' => 'Dinas luar setengah hari',
        'status' => 'approved',
    ]);

    presensiTunjangan($pegawai, $shiftDikecualikan, '2026-11-04', '08:00:00', '15:00:00');
    presensiTunjangan($pegawai, $shiftNormal, '2026-11-05', '08:00:00', null, 'hadir', $dl);

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse('2026-11-04'),
        CarbonImmutable::parse('2026-11-05'),
    );

    expect($hasil['baris'])->toBe([])
        ->and($hasil['ringkasan']['totalPersen'])->toBe(0.0);
});

it('aggregates monthly levels and percentages', function () {
    $pegawai = Pegawai::factory()->create();
    $shift = shiftTunjangan();

    presensiTunjangan($pegawai, $shift, '2026-11-02', '08:00:00', '15:30:00');
    presensiTunjangan($pegawai, $shift, '2026-11-03', '08:30:00', '14:30:00');
    presensiTunjangan($pegawai, $shift, '2026-11-04', '08:31:00', '16:00:00');

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)
        ->bulanan($pegawai, 2026, 11);

    expect($hasil['tahun'])->toBe(2026)
        ->and($hasil['bulan'])->toBe(11)
        ->and($hasil['ringkasan'])->toMatchArray([
            'jumlahHari' => 3,
            'jumlahTl1' => 1,
            'jumlahTl2' => 1,
            'jumlahTl3' => 1,
            'jumlahPsw1' => 1,
            'jumlahPsw2' => 0,
            'jumlahPsw3' => 1,
            'jumlahPsw4' => 0,
            'totalMenitTerlambat' => 30 + 60 + 61,
            'totalMenitPulangCepat' => 30 + 90,
            'totalPersenTl' => 1.0 + 1.25 + 2.5,
            'totalPersenPsw' => 0.5 + 1.25,
            'totalPersen' => 1.0 + 1.25 + 2.5 + 0.5 + 1.25,
        ]);
});

it('ignores rows outside the requested year', function () {
    $pegawai = Pegawai::factory()->create();
    $shift = shiftTunjangan();

    presensiTunjangan($pegawai, $shift, '2025-12-31', '08:00:00');
    presensiTunjangan($pegawai, $shift, '2026-01-02', '08:00:00');

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)->tahunan($pegawai, 2026);

    expect($hasil['tahun'])->toBe(2026)
        ->and($hasil['ringkasan']['jumlahHari'])->toBe(1)
        ->and($hasil['ringkasan']['totalPersen'])->toBe(1.0);
});

it('removes the lateness deduction when the same-day replacement window is met', function () {
    $pegawai = Pegawai::factory()->create();
    $shift = shiftTunjangan();
    $tanggal = '2026-11-02';

    presensiTunjangan($pegawai, $shift, $tanggal, '07:50:00', '16:22:00');

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse($tanggal),
        CarbonImmutable::parse($tanggal),
    );

    expect($hasil['baris'][0]['levelTl'])->toBeNull()
        ->and($hasil['baris'][0]['persenTl'])->toBe(0.0)
        ->and($hasil['baris'][0]['penggantianTerpenuhi'])->toBeTrue()
        ->and($hasil['baris'][0]['menitDiganti'])->toBe(22)
        ->and($hasil['ringkasan']['jumlahPenggantian'])->toBe(1)
        ->and($hasil['ringkasan']['totalMenitDiganti'])->toBe(22);
});

it('keeps the lateness deduction when checkout misses the replacement window', function () {
    $pegawai = Pegawai::factory()->create();
    $shift = shiftTunjangan();
    $tanggal = '2026-11-03';

    presensiTunjangan($pegawai, $shift, $tanggal, '07:50:00', '16:19:00');

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse($tanggal),
        CarbonImmutable::parse($tanggal),
    );

    expect($hasil['baris'][0]['levelTl'])->toBe('TL1')
        ->and($hasil['baris'][0]['persenTl'])->toBe(1.0)
        ->and($hasil['baris'][0]['penggantianTerpenuhi'])->toBeFalse()
        ->and($hasil['ringkasan']['jumlahPenggantian'])->toBe(0);
});

it('does not replace lateness over thirty minutes', function () {
    $pegawai = Pegawai::factory()->create();
    $shift = shiftTunjangan();
    $tanggal = '2026-11-04';

    presensiTunjangan($pegawai, $shift, $tanggal, '08:01:00', '16:40:00');

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse($tanggal),
        CarbonImmutable::parse($tanggal),
    );

    expect($hasil['baris'][0]['levelTl'])->toBe('TL2')
        ->and($hasil['baris'][0]['bisaDiganti'])->toBeFalse()
        ->and($hasil['baris'][0]['penggantianTerpenuhi'])->toBeFalse();
});

it('accumulates only unreplaced lateness in the monthly percentage', function () {
    $pegawai = Pegawai::factory()->create();
    $shift = shiftTunjangan();

    presensiTunjangan($pegawai, $shift, '2026-11-02', '07:50:00', '16:22:00');
    presensiTunjangan($pegawai, $shift, '2026-11-03', '07:50:00', '16:19:00');

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)->bulanan($pegawai, 2026, 11);

    expect($hasil['ringkasan']['jumlahPenggantian'])->toBe(1)
        ->and($hasil['ringkasan']['totalMenitDiganti'])->toBe(22)
        ->and($hasil['ringkasan']['totalPersenTl'])->toBe(1.0)
        ->and($hasil['ringkasan']['totalPersen'])->toBe(1.0);
});

/**
 * Pegawai dengan tanggal dibuat lebih awal supaya potongan hari kerja lama
 * tidak terlewat hanya karena data pegawai baru dibuat hari ini.
 */
function pegawaiTunjanganTerjadwal(): Pegawai
{
    $pegawai = Pegawai::factory()->create();
    $pegawai->forceFill([
        'created_at' => CarbonImmutable::parse('2026-01-01 00:00:00', 'Asia/Jakarta'),
    ])->save();

    return $pegawai;
}

/**
 * @param  list<string>  $hari
 */
function jadwalkanTunjangan(Pegawai $pegawai, JamKerja $shift, array $hari): void
{
    foreach ($hari as $namaHari) {
        KonfigurasiJamKerja::factory()->create([
            'id_pegawai' => $pegawai->id,
            'id_jam_kerja' => $shift->id,
            'hari' => $namaHari,
        ]);
    }
}

it('applies TL3 to a scheduled day without attendance after the check-in limit', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00', 'Asia/Jakarta'));

    $pegawai = pegawaiTunjanganTerjadwal();
    $shift = shiftTunjangan();
    jadwalkanTunjangan($pegawai, $shift, ['Rabu']);

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse('2026-11-25'),
        CarbonImmutable::parse('2026-11-25'),
    );

    expect($hasil['baris'])->toHaveCount(1)
        ->and($hasil['baris'][0]['tanggal'])->toBe('2026-11-25')
        ->and($hasil['baris'][0]['jamMasuk'])->toBeNull()
        ->and($hasil['baris'][0]['jamKeluar'])->toBeNull()
        ->and($hasil['baris'][0]['levelTl'])->toBe('TL3')
        ->and($hasil['baris'][0]['persenTl'])->toBe(2.5)
        ->and($hasil['baris'][0]['levelPsw'])->toBeNull();
});

it('does not evaluate a scheduled day before the check-in limit', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 09:00:00', 'Asia/Jakarta'));

    $pegawai = pegawaiTunjanganTerjadwal();
    $shift = shiftTunjangan();
    jadwalkanTunjangan($pegawai, $shift, ['Rabu']);

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse('2026-11-25'),
        CarbonImmutable::parse('2026-11-25'),
    );

    expect($hasil['baris'])->toBe([])
        ->and($hasil['ringkasan']['totalPersen'])->toBe(0.0);
});

it('applies TL3 and PSW4 to a scheduled day with no attendance at all', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 17:01:00', 'Asia/Jakarta'));

    $pegawai = pegawaiTunjanganTerjadwal();
    $shift = shiftTunjangan();
    jadwalkanTunjangan($pegawai, $shift, ['Rabu']);

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse('2026-11-25'),
        CarbonImmutable::parse('2026-11-25'),
    );

    expect($hasil['baris'])->toHaveCount(1)
        ->and($hasil['baris'][0]['levelTl'])->toBe('TL3')
        ->and($hasil['baris'][0]['levelPsw'])->toBe('PSW4')
        ->and($hasil['baris'][0]['persenTotal'])->toBe(5.0)
        ->and($hasil['ringkasan']['jumlahTl3'])->toBe(1)
        ->and($hasil['ringkasan']['jumlahPsw4'])->toBe(1)
        ->and($hasil['ringkasan']['totalPersen'])->toBe(5.0);
});

it('does not apply PSW4 at the exact check-out limit', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 17:00:00', 'Asia/Jakarta'));

    $pegawai = pegawaiTunjanganTerjadwal();
    $shift = shiftTunjangan();
    jadwalkanTunjangan($pegawai, $shift, ['Rabu']);

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse('2026-11-25'),
        CarbonImmutable::parse('2026-11-25'),
    );

    expect($hasil['baris'][0]['levelTl'])->toBe('TL3')
        ->and($hasil['baris'][0]['levelPsw'])->toBeNull();
});

it('does not decide a missing check-out until the check-out limit', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 16:30:00', 'Asia/Jakarta'));

    $pegawai = pegawaiTunjanganTerjadwal();
    $shift = shiftTunjangan();

    presensiTunjangan($pegawai, $shift, '2026-11-25', '07:30:00', null);

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse('2026-11-25'),
        CarbonImmutable::parse('2026-11-25'),
    );

    expect($hasil['baris'][0]['levelPsw'])->toBeNull();
});

it('does not evaluate days without an explicit schedule', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00', 'Asia/Jakarta'));

    $pegawai = pegawaiTunjanganTerjadwal();
    shiftTunjangan();

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse('2026-11-25'),
        CarbonImmutable::parse('2026-11-25'),
    );

    expect($hasil['baris'])->toBe([]);
});

it('skips holidays and approved leave without attendance rows', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00', 'Asia/Jakarta'));

    $pegawai = pegawaiTunjanganTerjadwal();
    $shift = shiftTunjangan();
    jadwalkanTunjangan($pegawai, $shift, ['Rabu', 'Kamis']);

    HariLibur::factory()->create(['tanggal' => '2026-11-25']);
    Pengajuan::factory()->create([
        'id_pegawai' => $pegawai->id,
        'id_cuti' => null,
        'tanggal_mulai' => '2026-11-26',
        'tanggal_berakhir' => '2026-11-26',
        'jenis' => 'dl',
        'mode_dl' => 'setengah',
        'keterangan' => 'Dinas luar setengah hari',
        'status' => 'approved',
    ]);

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse('2026-11-25'),
        CarbonImmutable::parse('2026-11-26'),
    );

    expect($hasil['baris'])->toBe([]);
});

it('skips pending leave without attendance rows', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00', 'Asia/Jakarta'));

    $pegawai = pegawaiTunjanganTerjadwal();
    $shift = shiftTunjangan();
    jadwalkanTunjangan($pegawai, $shift, ['Rabu']);

    Pengajuan::factory()->create([
        'id_pegawai' => $pegawai->id,
        'id_cuti' => null,
        'tanggal_mulai' => '2026-11-25',
        'tanggal_berakhir' => '2026-11-25',
        'jenis' => 'dl',
        'mode_dl' => 'setengah',
        'keterangan' => 'Menunggu persetujuan',
        'status' => 'pending',
    ]);

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse('2026-11-25'),
        CarbonImmutable::parse('2026-11-25'),
    );

    expect($hasil['baris'])->toBe([]);
});

it('keeps evaluating days whose leave was rejected', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00', 'Asia/Jakarta'));

    $pegawai = pegawaiTunjanganTerjadwal();
    $shift = shiftTunjangan();
    jadwalkanTunjangan($pegawai, $shift, ['Rabu']);

    Pengajuan::factory()->create([
        'id_pegawai' => $pegawai->id,
        'id_cuti' => null,
        'tanggal_mulai' => '2026-11-25',
        'tanggal_berakhir' => '2026-11-25',
        'jenis' => 'dl',
        'mode_dl' => 'setengah',
        'keterangan' => 'Ditolak',
        'status' => 'rejected',
    ]);

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse('2026-11-25'),
        CarbonImmutable::parse('2026-11-25'),
    );

    expect($hasil['baris'])->toHaveCount(1)
        ->and($hasil['baris'][0]['levelTl'])->toBe('TL3');
});

it('skips excluded shifts for days without attendance', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00', 'Asia/Jakarta'));

    $pegawai = pegawaiTunjanganTerjadwal();
    $shift = shiftTunjangan('JK03');
    jadwalkanTunjangan($pegawai, $shift, ['Rabu']);

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse('2026-11-25'),
        CarbonImmutable::parse('2026-11-25'),
    );

    expect($hasil['baris'])->toBe([]);
});

it('skips scheduled days before the employee record was created', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00', 'Asia/Jakarta'));

    $pegawai = Pegawai::factory()->create();
    $pegawai->forceFill([
        'created_at' => CarbonImmutable::parse('2026-11-20 00:00:00', 'Asia/Jakarta'),
    ])->save();
    $shift = shiftTunjangan();
    jadwalkanTunjangan($pegawai, $shift, ['Rabu']);

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse('2026-11-18'),
        CarbonImmutable::parse('2026-11-18'),
    );

    expect($hasil['baris'])->toBe([]);
});

it('does not create rows for scheduled days in the future', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00', 'Asia/Jakarta'));

    $pegawai = pegawaiTunjanganTerjadwal();
    $shift = shiftTunjangan();
    jadwalkanTunjangan($pegawai, $shift, ['Rabu', 'Kamis']);

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse('2026-11-25'),
        CarbonImmutable::parse('2026-11-26'),
    );

    expect($hasil['baris'])->toHaveCount(1)
        ->and($hasil['baris'][0]['tanggal'])->toBe('2026-11-25');
});

it('does not duplicate a scheduled day that already has an attendance row', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00', 'Asia/Jakarta'));

    $pegawai = pegawaiTunjanganTerjadwal();
    $shift = shiftTunjangan();
    jadwalkanTunjangan($pegawai, $shift, ['Rabu']);
    presensiTunjangan($pegawai, $shift, '2026-11-25', '07:30:00', null);

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)(
        $pegawai,
        CarbonImmutable::parse('2026-11-25'),
        CarbonImmutable::parse('2026-11-25'),
    );

    expect($hasil['baris'])->toHaveCount(1)
        ->and($hasil['baris'][0]['levelTl'])->toBeNull();
});

it('includes missing scheduled days when calculating from a preloaded collection', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00', 'Asia/Jakarta'));

    $pegawai = pegawaiTunjanganTerjadwal();
    $shift = shiftTunjangan();
    jadwalkanTunjangan($pegawai, $shift, ['Rabu']);

    $hasil = app(HitungPotonganTunjanganKinerjaAction::class)->dariPresensi(
        $pegawai,
        collect(),
        CarbonImmutable::parse('2026-11-25'),
        CarbonImmutable::parse('2026-11-25'),
    );

    expect($hasil['baris'])->toHaveCount(1)
        ->and($hasil['baris'][0]['levelTl'])->toBe('TL3');
});
