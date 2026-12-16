<?php

use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\PenggantianKeterlambatan;
use App\Models\Presensi;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

/*
 * Migrasi data 2026_12_16 menautkan presensi lama ke DL setengah yang sudah
 * approved agar keterlambatan/PSW-nya tidak lagi dinilai.
 */
it('links old presensi to an approved half day dinas luar and drops its replacement snapshot', function () {
    $pegawai = Pegawai::factory()->create();

    $dl = Pengajuan::factory()->create([
        'id_pegawai' => $pegawai->id,
        'id_cuti' => null,
        'jenis' => 'dl',
        'mode_dl' => 'setengah',
        'status' => 'approved',
        'tanggal_mulai' => '2026-12-01',
        'tanggal_berakhir' => '2026-12-01',
    ]);

    $presensi = Presensi::factory()->create([
        'id_pegawai' => $pegawai->id,
        'tgl_presensi' => '2026-12-01',
        'status' => 'hadir',
        'id_pengajuan' => null,
    ]);

    PenggantianKeterlambatan::factory()->create(['id_presensi' => $presensi->id]);

    // Di luar rentang DL: tidak boleh ikut tertaut.
    $presensiLain = Presensi::factory()->create([
        'id_pegawai' => $pegawai->id,
        'tgl_presensi' => '2026-12-02',
        'status' => 'hadir',
        'id_pengajuan' => null,
    ]);

    $migrasi = require database_path('migrations/2026_12_16_013337_tautkan_presensi_dl_setengah.php');
    $migrasi->up();

    expect($presensi->fresh()->id_pengajuan)->toBe($dl->id)
        ->and($presensiLain->fresh()->id_pengajuan)->toBeNull()
        ->and(PenggantianKeterlambatan::query()->where('id_presensi', $presensi->id)->exists())->toBeFalse();
});
