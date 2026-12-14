<?php

namespace App\Actions\Laporan;

use App\Models\Pegawai;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\ImageCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderName;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\BorderWidth;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Options\HeaderFooter;
use OpenSpout\Writer\XLSX\Options\PageMargin;
use OpenSpout\Writer\XLSX\Options\PageOrientation;
use OpenSpout\Writer\XLSX\Options\PageSetup;
use OpenSpout\Writer\XLSX\Options\PaperSize;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Tulis laporan presensi ke XLSX memakai OpenSpout.
 *
 * Tampilan sengaja disamakan dengan PDF (laporan-pdf-pegawai / laporan-pdf-semua):
 * kop berlogo, warna per kode hari, border tabel, legenda, tanda tangan, dan
 * pengaturan cetak A4 portrait fit-to-width. Warna sel ikut tercetak karena
 * diisi sebagai background fill, bukan hanya font.
 */
class TulisExcelLaporanAction
{
    private const TINGGI_BARIS = 15.0;

    private const WARNA_BORDER = '4B5563';

    private const WARNA_HEADER = 'E5E7EB';

    private const WARNA_LIBUR = 'FECACA';

    private const WARNA_LIBUR_NASIONAL = 'FDE68A';

    private const WARNA_DL = 'DBEAFE';

    private const WARNA_CUTI = 'EDE9FE';

    private const WARNA_SAKIT = 'FEF3C7';

    private const WARNA_TERLAMBAT = 'FEE2E2';

    private const WARNA_TERLAMBAT_TEKS = '991B1B';

    private const WARNA_PSW = 'E0F2FE';

    private const WARNA_PSW_TEKS = '075985';

    private const WARNA_GABUNGAN = 'F3E8FF';

    private const WARNA_GABUNGAN_TEKS = '6B21A8';

    private const WARNA_BARIS_MERAH = 'FEF2F2';

    private int $nomorBaris = 0;

    private ?Border $border = null;

    /** @var array<string, Style> */
    private array $gayaCache = [];

    public function __construct(
        private readonly KeteranganPresensiAction $keterangan,
    ) {}

    /**
     * Laporan harian satu pegawai. `$foto` berisi path file lokal per id
     * presensi (opsional) supaya kolom foto ikut terisi seperti PDF.
     *
     * @param  array{labelPeriode: string, baris: list<array<string, mixed>>, ringkasan: array<string, mixed>}  $data
     * @param  array<int, array{masuk: string|null, keluar: string|null}>  $foto
     */
    public function pegawai(array $data, Pegawai $pegawai, array $foto = []): string
    {
        return $this->tulis(function (Writer $writer) use ($data, $pegawai, $foto): void {
            $kolomAkhir = 8;

            $this->kop($writer, 'Laporan Presensi Pegawai Periode '.$data['labelPeriode'], $kolomAkhir);
            $this->tambah($writer, Row::fromValues([]));

            $identitas = [
                ['NIP', (string) $pegawai->nip],
                ['Nama', (string) $pegawai->nama],
                ['Jabatan', (string) $pegawai->jabatan],
                ['Unit Kerja', $pegawai->departemen === null ? '-' : $pegawai->departemen->nama],
            ];

            foreach ($identitas as [$label, $nilai]) {
                $this->tambah($writer, Row::fromValuesWithStyles(
                    [$label, ':', $nilai],
                    [$this->gayaIdentitas(), $this->gayaIdentitas(), $this->gayaIdentitas()],
                    15,
                ));
            }

            $this->tambah($writer, Row::fromValues([]));

            $this->tambah($writer, Row::fromValuesWithStyle([
                'No.',
                'Tanggal',
                'Jam Masuk',
                'Foto Masuk',
                'Jam Pulang',
                'Foto Pulang',
                'Status',
                'Keterangan',
                'Jml Jam',
            ], $this->gayaHeader(), 20));

            foreach ($data['baris'] as $index => $item) {
                $merah = $item['menitTerlambat'] > 0 || $item['menitPulangCepat'] > 0;
                $gaya = $this->gayaBarisPegawai($merah);
                $gambar = $foto[$item['id']] ?? [];

                $cells = [
                    Cell::fromValue($index + 1, $gaya->withCellAlignment(CellAlignment::CENTER)),
                    Cell::fromValue(Carbon::parse((string) $item['tanggal'])->format('d-m-Y'), $gaya),
                    Cell::fromValue($item['jamMasuk'] ?? '-', $gaya->withCellAlignment(CellAlignment::CENTER)),
                    $this->selFoto($gambar['masuk'] ?? null),
                    Cell::fromValue($item['jamKeluar'] ?? '-', $gaya->withCellAlignment(CellAlignment::CENTER)),
                    $this->selFoto($gambar['keluar'] ?? null),
                    Cell::fromValue($item['kodeHari'], $gaya->withCellAlignment(CellAlignment::CENTER)->withShouldWrapText(true)),
                    Cell::fromValue(($this->keterangan)($item), $gaya),
                    Cell::fromValue($item['jmlJam'], $gaya->withCellAlignment(CellAlignment::CENTER)),
                ];

                $this->tambah($writer, new Row($cells, 32));
            }

            $this->tambah($writer, Row::fromValues([]));

            foreach ([
                ['Tanggal Cetak : '.$this->tanggalCetak(), false],
                ['Checked by Administrator', true],
            ] as [$teks, $tebal]) {
                $gaya = $this->gayaTtd();

                if ($tebal) {
                    $gaya = $gaya->withFontBold(true)->withFontItalic(true);
                }

                $baris = $this->tambah($writer, Row::fromValuesWithStyle([$teks], $gaya));
                $writer->getOptions()->mergeCells(0, $baris, $kolomAkhir, $baris);
            }

            $sheet = $writer->getCurrentSheet();
            $sheet->setColumnWidth(5, 1);
            $sheet->setColumnWidth(12, 2);
            $sheet->setColumnWidth(10, 3);
            $sheet->setColumnWidth(13, 4);
            $sheet->setColumnWidth(10, 5);
            $sheet->setColumnWidth(13, 6);
            $sheet->setColumnWidth(10, 7);
            $sheet->setColumnWidth(42, 8);
            $sheet->setColumnWidth(8, 9);
        }, PageOrientation::PORTRAIT);
    }

    /**
     * Matriks rekap semua pegawai satu bulan.
     *
     * @param  array{labelPeriode: string, hari: list<int>, baris: list<array<string, mixed>>, akhirPekan?: list<int>, hariLibur?: list<int>}  $data
     */
    public function semua(array $data): string
    {
        return $this->tulis(function (Writer $writer) use ($data): void {
            $jumlahHari = count($data['hari']);
            $kolomAkhir = 1 + $jumlahHari + 7;

            $this->kop($writer, 'Laporan Presensi Pegawai Periode '.$data['labelPeriode'], $kolomAkhir);
            $this->tambah($writer, Row::fromValues([]));

            $barisPeriode = $this->tambah($writer, Row::fromValuesWithStyle(
                ['Bulan '.$data['labelPeriode']],
                $this->gayaTeksKop()->withFontBold(true)->withCellAlignment(CellAlignment::RIGHT),
            ));
            $writer->getOptions()->mergeCells(0, $barisPeriode, $kolomAkhir, $barisPeriode);

            $barisHeader = $this->tambah($writer, $this->barisHeaderMatriks($data, $jumlahHari));
            $barisHari = $this->tambah($writer, $this->barisHariMatriks($data, $jumlahHari));

            foreach ($data['baris'] as $item) {
                $nilai = [$item['nip'], $item['nama']];
                $gaya = [
                    $this->gayaTabel()->withCellAlignment(CellAlignment::LEFT),
                    $this->gayaTabel()->withCellAlignment(CellAlignment::LEFT),
                ];

                foreach ($data['hari'] as $hari) {
                    $kode = $item['sel'][$hari] ?? null;
                    $nilai[] = $kode;
                    $gaya[] = $this->gayaKode(
                        is_string($kode) ? $kode : null,
                        in_array($hari, $data['akhirPekan'] ?? [], true),
                        in_array($hari, $data['hariLibur'] ?? [], true),
                    );
                }

                foreach (['h', 'dl', 'c', 's', 'a', 'tl', 'psw'] as $kunci) {
                    $jumlah = (int) $item[$kunci];
                    $nilai[] = $jumlah;
                    $gaya[] = $this->gayaRingkas(
                        $jumlah > 0 && in_array($kunci, ['tl', 'psw'], true),
                    );
                }

                $this->tambah($writer, Row::fromValuesWithStyles($nilai, $gaya, self::TINGGI_BARIS));
            }

            /*
             * Kepala tabel dua baris: NIP/Nama dan ringkasan digabung vertikal,
             * judul bulan digabung horizontal di atas nomor hari.
             */
            $writer->getOptions()->mergeCells(0, $barisHeader, 0, $barisHari);
            $writer->getOptions()->mergeCells(1, $barisHeader, 1, $barisHari);
            $writer->getOptions()->mergeCells(2, $barisHeader, 1 + $jumlahHari, $barisHeader);

            for ($i = 0; $i < 7; $i++) {
                $kolom = 2 + $jumlahHari + $i;
                $writer->getOptions()->mergeCells($kolom, $barisHeader, $kolom, $barisHari);
            }

            $this->tambah($writer, Row::fromValues([]));

            $legenda = 'Kode: H = hadir, H! = terlambat tetapi sudah diganti (tidak memotong tukin), '
                .'TL1/TL2/TL3 = terlambat yang memotong tukin, PSW1–PSW4 = pulang sebelum waktu, '
                .'DL = dinas luar, C = cuti, S = sakit, A = alpa. Sel kosong = hari tanpa shift atau hari libur.';
            $barisLegenda = $this->tambah($writer, Row::fromValuesWithStyle([$legenda], $this->gayaLegenda(), 26));
            $writer->getOptions()->mergeCells(0, $barisLegenda, $kolomAkhir, $barisLegenda);

            $tanggal = $this->tanggalCetak();
            $pengguna = auth()->user();
            $namaAdmin = $pengguna instanceof User ? $pengguna->nama : 'Administrator';

            foreach ([
                'Tanggal Cetak : '.$tanggal,
                'Palembang, '.$tanggal,
                'Ka. Subbag Administrasi Umum,',
                '',
                (string) $namaAdmin,
            ] as $teks) {
                $baris = $this->tambah($writer, Row::fromValuesWithStyle(
                    [$teks],
                    $this->gayaTtd()->withFontBold($teks !== '' && ! str_starts_with($teks, 'Tanggal')),
                    18,
                ));
                $writer->getOptions()->mergeCells(0, $baris, $kolomAkhir, $baris);
            }

            $sheet = $writer->getCurrentSheet();
            $sheet->setColumnWidth(18, 1);
            $sheet->setColumnWidth(26, 2);
            $sheet->setColumnWidthForRange(3.6, 3, 2 + $jumlahHari);
            $sheet->setColumnWidthForRange(4.5, 3 + $jumlahHari, 9 + $jumlahHari);
        }, PageOrientation::LANDSCAPE);
    }

    /**
     * @param  array{labelPeriode: string, hari: list<int>, baris: list<array<string, mixed>>, akhirPekan?: list<int>, hariLibur?: list<int>}  $data
     */
    private function barisHeaderMatriks(array $data, int $jumlahHari): Row
    {
        $nilai = ['NIP', 'Nama Pegawai', 'Bulan '.$data['labelPeriode']];

        foreach ($data['hari'] as $hari) {
            $nilai[] = '';
        }

        foreach (['H', 'DL', 'C', 'S', 'A', 'TL', 'PSW'] as $ringkas) {
            $nilai[] = $ringkas;
        }

        return Row::fromValuesWithStyle($nilai, $this->gayaHeader(), 18);
    }

    /**
     * @param  array{labelPeriode: string, hari: list<int>, baris: list<array<string, mixed>>, akhirPekan?: list<int>, hariLibur?: list<int>}  $data
     */
    private function barisHariMatriks(array $data, int $jumlahHari): Row
    {
        $nilai = ['', ''];

        foreach ($data['hari'] as $hari) {
            $nilai[] = $hari;
        }

        for ($i = 0; $i < 7; $i++) {
            $nilai[] = '';
        }

        return Row::fromValuesWithStyle($nilai, $this->gayaHeader(), 16);
    }

    /**
     * Kop tiga baris: logo di kiri, judul/nama kantor/alamat di kanan.
     */
    private function kop(Writer $writer, string $judul, int $kolomAkhir): void
    {
        $logo = $this->logoHeader();
        $barisJudul = $this->tambah($writer, new Row([
            $logo ?? Cell::fromValue(''),
            Cell::fromValue($judul, $this->gayaJudul()),
        ], 24));
        $barisKantor = $this->tambah($writer, Row::fromValuesWithStyles(
            ['', (string) config('presensi.nama_kantor')],
            [$this->gayaSubJudul(), $this->gayaSubJudul()],
            16,
        ));
        $barisAlamat = $this->tambah($writer, Row::fromValuesWithStyles(
            ['', (string) config('presensi.alamat_kantor')],
            [$this->gayaAlamat(), $this->gayaAlamat()],
            16,
        ));

        $writer->getOptions()->mergeCells(0, $barisJudul, 0, $barisAlamat);
        $writer->getOptions()->mergeCells(1, $barisJudul, $kolomAkhir, $barisJudul);
        $writer->getOptions()->mergeCells(1, $barisKantor, $kolomAkhir, $barisKantor);
        $writer->getOptions()->mergeCells(1, $barisAlamat, $kolomAkhir, $barisAlamat);
    }

    /**
     * @param  callable(Writer): void  $isi
     */
    private function tulis(callable $isi, PageOrientation $orientasi): string
    {
        $this->nomorBaris = 0;
        $this->border = null;
        $this->gayaCache = [];

        $path = (string) tempnam(sys_get_temp_dir(), 'laporan-presensi-');
        $writer = new Writer(new Options(
            pageMargin: new PageMargin(0.2, 0.2, 0.2, 0.2, 0.1, 0.1),
            pageSetup: new PageSetup($orientasi, PaperSize::A4, 0, 1),
            headerFooter: new HeaderFooter(oddFooter: '&amp;C&amp;"Calibri"&amp;6Halaman &amp;P dari &amp;N'),
        ));
        $writer->openToFile($path);

        try {
            $isi($writer);
        } finally {
            $writer->close();
        }

        return $path;
    }

    private function tambah(Writer $writer, Row $row): int
    {
        $writer->addRow($row);

        return ++$this->nomorBaris;
    }

    private function tanggalCetak(): string
    {
        return CarbonImmutable::now((string) config('presensi.zona_waktu', 'Asia/Jakarta'))
            ->format('d-m-Y');
    }

    private function logoHeader(): ?ImageCell
    {
        $path = public_path('images/logo-kemenkes.png');

        if (! File::exists($path)) {
            return null;
        }

        return new ImageCell($path, 52, 46);
    }

    private function selFoto(?string $path): Cell
    {
        $gaya = $this->gayaTabel()->withCellAlignment(CellAlignment::CENTER);

        if ($path === null || ! File::exists($path)) {
            return Cell::fromValue('-', $gaya);
        }

        return new ImageCell($path, 38, 28, $gaya);
    }

    private function border(): Border
    {
        return $this->border ??= new Border(
            new BorderPart(BorderName::LEFT, self::WARNA_BORDER, BorderWidth::THIN),
            new BorderPart(BorderName::RIGHT, self::WARNA_BORDER, BorderWidth::THIN),
            new BorderPart(BorderName::TOP, self::WARNA_BORDER, BorderWidth::THIN),
            new BorderPart(BorderName::BOTTOM, self::WARNA_BORDER, BorderWidth::THIN),
        );
    }

    private function gayaJudul(): Style
    {
        return $this->gayaCache['judul'] ??= (new Style)
            ->withFontName('Calibri')
            ->withFontSize(14)
            ->withFontBold(true)
            ->withCellVerticalAlignment(CellVerticalAlignment::CENTER);
    }

    private function gayaSubJudul(): Style
    {
        return $this->gayaCache['subjudul'] ??= (new Style)
            ->withFontName('Calibri')
            ->withFontSize(10)
            ->withFontBold(true)
            ->withCellVerticalAlignment(CellVerticalAlignment::CENTER);
    }

    private function gayaAlamat(): Style
    {
        return $this->gayaCache['alamat'] ??= (new Style)
            ->withFontName('Calibri')
            ->withFontSize(8)
            ->withFontItalic(true)
            ->withFontColor(Color::rgb(55, 65, 81))
            ->withCellVerticalAlignment(CellVerticalAlignment::CENTER);
    }

    private function gayaTeksKop(): Style
    {
        return $this->gayaCache['teks-kop'] ??= (new Style)
            ->withFontName('Calibri')
            ->withFontSize(8);
    }

    private function gayaHeader(): Style
    {
        return $this->gayaCache['header'] ??= (new Style)
            ->withFontName('Calibri')
            ->withFontSize(6)
            ->withFontBold(true)
            ->withBackgroundColor(self::WARNA_HEADER)
            ->withBorder($this->border())
            ->withCellAlignment(CellAlignment::CENTER)
            ->withCellVerticalAlignment(CellVerticalAlignment::CENTER)
            ->withShouldWrapText(true);
    }

    private function gayaTabel(): Style
    {
        return $this->gayaCache['tabel'] ??= (new Style)
            ->withFontName('Calibri')
            ->withFontSize(6)
            ->withBorder($this->border())
            ->withCellVerticalAlignment(CellVerticalAlignment::CENTER);
    }

    private function gayaRingkas(bool $merah): Style
    {
        $kunci = 'ringkas:'.($merah ? '1' : '0');

        return $this->gayaCache[$kunci] ??= $this->gayaTabel()
            ->withFontBold(true)
            ->withCellAlignment(CellAlignment::CENTER)
            ->withFontColor($merah ? self::WARNA_TERLAMBAT_TEKS : Color::BLACK);
    }

    private function gayaKode(?string $kode, bool $akhirPekan, bool $hariLibur): Style
    {
        $kunci = 'kode:'.($kode ?? '-').':'.($akhirPekan ? 'w' : '-').':'.($hariLibur ? 'l' : '-');

        if (isset($this->gayaCache[$kunci])) {
            return $this->gayaCache[$kunci];
        }

        $gaya = $this->gayaTabel()
            ->withCellAlignment(CellAlignment::CENTER)
            ->withShouldWrapText(true);

        [$latar, $teks, $tebal] = $this->warnaKode($kode, $akhirPekan, $hariLibur);

        if ($latar !== null) {
            $gaya = $gaya->withBackgroundColor($latar);
        }

        if ($teks !== null) {
            $gaya = $gaya->withFontColor($teks);
        }

        if ($tebal) {
            $gaya = $gaya->withFontBold(true);
        }

        return $this->gayaCache[$kunci] = $gaya;
    }

    /**
     * Samakan dengan kelas CSS di laporan-pdf-semua.
     *
     * @return array{0: string|null, 1: string|null, 2: bool}
     */
    private function warnaKode(?string $kode, bool $akhirPekan, bool $hariLibur): array
    {
        if ($kode === null) {
            return match (true) {
                $hariLibur => [self::WARNA_LIBUR_NASIONAL, null, false],
                $akhirPekan => [self::WARNA_LIBUR, null, false],
                default => [null, null, false],
            };
        }

        return match (true) {
            $kode === 'DL' => [self::WARNA_DL, null, false],
            $kode === 'C' => [self::WARNA_CUTI, null, false],
            $kode === 'S' => [self::WARNA_SAKIT, null, false],
            str_contains($kode, "\n") => [self::WARNA_GABUNGAN, self::WARNA_GABUNGAN_TEKS, true],
            str_starts_with($kode, 'PSW') => [self::WARNA_PSW, self::WARNA_PSW_TEKS, true],
            str_starts_with($kode, 'TL') || $kode === 'H!' => [self::WARNA_TERLAMBAT, self::WARNA_TERLAMBAT_TEKS, true],
            default => [null, null, false],
        };
    }

    private function gayaIdentitas(): Style
    {
        return $this->gayaCache['identitas'] ??= (new Style)
            ->withFontName('Calibri')
            ->withFontSize(8)
            ->withCellVerticalAlignment(CellVerticalAlignment::CENTER);
    }

    private function gayaBarisPegawai(bool $merah): Style
    {
        $kunci = 'baris-pegawai:'.($merah ? '1' : '0');

        return $this->gayaCache[$kunci] ??= $this->gayaTabel()
            ->withFontSize(7)
            ->withBackgroundColor($merah ? self::WARNA_BARIS_MERAH : Color::WHITE);
    }

    private function gayaLegenda(): Style
    {
        return $this->gayaCache['legenda'] ??= (new Style)
            ->withFontName('Calibri')
            ->withFontSize(6)
            ->withCellAlignment(CellAlignment::LEFT)
            ->withCellVerticalAlignment(CellVerticalAlignment::TOP)
            ->withShouldWrapText(true);
    }

    private function gayaTtd(): Style
    {
        return $this->gayaCache['ttd'] ??= (new Style)
            ->withFontName('Calibri')
            ->withFontSize(7)
            ->withCellAlignment(CellAlignment::RIGHT)
            ->withCellVerticalAlignment(CellVerticalAlignment::CENTER);
    }
}
