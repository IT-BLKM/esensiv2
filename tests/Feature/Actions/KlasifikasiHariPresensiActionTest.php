<?php

use App\Actions\Laporan\KlasifikasiHariPresensiAction;
use App\Models\JamKerja;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\Presensi;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

/*
 * KlasifikasiHariPresensiAction (issue #159) mengunci agar laporan harian
 * mengeluarkan kode PSW4 pada kondisi yang sama dengan potongan TUKIN:
 * absen pulang melewati batas akhir atau hadir tanpa absen pulang setelah
 * shift berakhir.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 09:00:00', 'Asia/Jakarta'));
    config([
        'presensi.zona_waktu' => 'Asia/Jakarta',
        'presensi.kode_jam_kerja_diabaikan' => ['JK03'],
    ]);
});

function shiftKlasifikasiPsw(string $kode = 'JK01'): JamKerja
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

function presensiKlasifikasiPsw(
    JamKerja $shift,
    string $tanggal,
    ?string $jamMasuk = '07:30:00',
    ?string $jamKeluar = '16:00:00',
    ?Pengajuan $pengajuan = null,
): Presensi {
    return Presensi::factory()->create([
        'id_pegawai' => Pegawai::factory()->create()->id,
        'id_jam_kerja' => $shift->id,
        'id_pengajuan' => $pengajuan?->id,
        'tgl_presensi' => $tanggal,
        'jam_masuk' => $jamMasuk,
        'jam_keluar' => $jamKeluar,
        'status' => 'hadir',
    ]);
}

it('marks a check out past the late limit as PSW4', function () {
    $shift = shiftKlasifikasiPsw();

    // Batas akhir pulang = 16:00 + 60 menit = 17:00.
    $presensi = presensiKlasifikasiPsw($shift, '2026-11-24', jamKeluar: '17:01:00');

    $hasil = app(KlasifikasiHariPresensiAction::class)($presensi);

    expect($hasil['kodePsw'])->toBe('PSW4')
        ->and($hasil['levelPsw'])->toBe('PSW4')
        ->and($hasil['baris'])->toBe(['PSW4'])
        ->and($hasil['pulangCepat'])->toBeTrue();
});

it('marks a missing check out after the shift as PSW4', function () {
    $shift = shiftKlasifikasiPsw();

    $presensi = presensiKlasifikasiPsw($shift, '2026-11-24', jamKeluar: null);

    $hasil = app(KlasifikasiHariPresensiAction::class)($presensi);

    expect($hasil['kodePsw'])->toBe('PSW4')
        ->and($hasil['levelPsw'])->toBe('PSW4')
        ->and($hasil['baris'])->toBe(['PSW4']);
});

it('does not decide a missing check out before the shift ends today', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 15:00:00', 'Asia/Jakarta'));

    $shift = shiftKlasifikasiPsw();

    $presensi = presensiKlasifikasiPsw($shift, '2026-11-25', jamKeluar: null);

    $hasil = app(KlasifikasiHariPresensiAction::class)($presensi);

    expect($hasil['kodePsw'])->toBeNull()
        ->and($hasil['baris'])->toBe(['H']);
});

it('keeps a check out inside the late limit clean', function () {
    $shift = shiftKlasifikasiPsw();

    $presensi = presensiKlasifikasiPsw($shift, '2026-11-24', jamKeluar: '16:59:00');

    $hasil = app(KlasifikasiHariPresensiAction::class)($presensi);

    expect($hasil['kodePsw'])->toBeNull()
        ->and($hasil['pulangCepat'])->toBeFalse()
        ->and($hasil['baris'])->toBe(['H']);
});

it('keeps early leave as a tiered PSW code', function () {
    $shift = shiftKlasifikasiPsw();

    $presensi = presensiKlasifikasiPsw($shift, '2026-11-24', jamKeluar: '15:30:00');

    $hasil = app(KlasifikasiHariPresensiAction::class)($presensi);

    expect($hasil['kodePsw'])->toBe('PSW1')
        ->and($hasil['levelPsw'])->toBe('PSW1')
        ->and($hasil['pulangCepat'])->toBeTrue();
});

it('ignores excluded shifts and half-day dinas luar for PSW4', function () {
    $shiftDikecualikan = shiftKlasifikasiPsw('JK03');
    $shiftNormal = shiftKlasifikasiPsw('JK01');

    $dl = Pengajuan::factory()->dl(Pengajuan::MODE_DL_SETENGAH)->create(['status' => 'approved']);

    $presensiDikecualikan = presensiKlasifikasiPsw($shiftDikecualikan, '2026-11-24', jamKeluar: '17:30:00');
    $presensiDlSetengah = presensiKlasifikasiPsw($shiftNormal, '2026-11-24', jamKeluar: null, pengajuan: $dl);

    expect(app(KlasifikasiHariPresensiAction::class)($presensiDikecualikan)['baris'])->toBe(['H'])
        ->and(app(KlasifikasiHariPresensiAction::class)($presensiDlSetengah)['baris'])->toBe(['H']);
});
