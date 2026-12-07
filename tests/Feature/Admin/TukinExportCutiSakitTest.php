<?php

use App\Actions\Laporan\TulisExcelTukinAction;
use App\Actions\Tukin\AmbilDetailTukinAction;
use App\Models\Cuti;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;

uses(LazilyRefreshDatabase::class);

/*
 * Ekspor TUKIN per pegawai harus memuat komponen cuti sakit supaya total
 * akhir bisa ditelusuri dari komponen yang tercetak (issue #201).
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00', 'Asia/Jakarta'));
    config(['presensi.zona_waktu' => 'Asia/Jakarta']);

    $cutiSakit = Cuti::factory()->create([
        'kode' => 'C05',
        'nama' => 'Cuti Sakit',
        'maks_hari' => null,
        'kuota' => null,
        'maks_bawa' => 0,
    ]);

    $pegawai = Pegawai::factory()->create(['nama' => 'Budi Santoso']);
    Pengajuan::factory()->create([
        'id_pegawai' => $pegawai->id,
        'id_cuti' => $cutiSakit->id,
        'tanggal_mulai' => '2026-11-23',
        'tanggal_berakhir' => '2026-11-26', // 4 hari kerja → hari ke-4 kena 2,5%
        'jenis' => 'cuti',
        'status' => 'approved',
    ]);

    $this->data = app(AmbilDetailTukinAction::class)($pegawai, 2026, 11);
    $this->pegawai = $pegawai;
});

it('renders the sick leave component in the per-pegawai pdf', function () {
    expect($this->data['ringkasan']['persenCutiSakit'])->toBe(2.5)
        ->and($this->data['rincianCutiSakit'])->toHaveCount(1);

    $html = view('admin.tukin-pdf-pegawai', [
        'data' => $this->data,
        'pegawai' => $this->pegawai,
        'labelPeriode' => 'November 2026',
        'logo' => null,
        'namaKantor' => 'Kantor Uji',
        'alamatKantor' => 'Jl. Uji',
    ])->render();

    expect($html)->toContain('Rincian Cuti Sakit')
        ->and($html)->toContain('23-11-2026')
        ->and($html)->toContain('2,50%');
});

it('writes the sick leave component to the per-pegawai excel', function () {
    $path = app(TulisExcelTukinAction::class)->pegawai($this->data, $this->pegawai, 'November 2026');

    $nilai = [];
    $reader = new Reader;
    $reader->open($path);

    try {
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                foreach ($row->cells as $cell) {
                    $nilai[] = $cell->getValue();
                }
            }
        }
    } finally {
        $reader->close();
        @unlink($path);
    }

    $teks = implode(' | ', array_map(fn ($item): string => (string) $item, $nilai));

    expect($teks)->toContain('Rincian Cuti Sakit')
        ->and($teks)->toContain('23-11-2026 – 26-11-2026')
        ->and($teks)->toContain('Cuti sakit: 1 hari / 2.5%');
});
