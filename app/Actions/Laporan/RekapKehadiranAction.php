<?php

namespace App\Actions\Laporan;

use App\Actions\Presensi\CariPresensiLintasHariAction;
use App\Actions\Presensi\HitungBatasAkhirPulangAction;
use App\Actions\Presensi\HitungMenitTerlambatAction;
use App\Actions\Presensi\HitungPenggantianKeterlambatanAction;
use App\Actions\Wfh\TentukanShiftEfektifAction;
use App\Models\HariLibur;
use App\Models\JamKerja;
use App\Models\KonfigurasiJamKerja;
use App\Models\Pegawai;
use App\Models\Presensi;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class RekapKehadiranAction
{
    public function __construct(
        private readonly HitungMenitTerlambatAction $hitungMenitTerlambat,
        private readonly HitungPenggantianKeterlambatanAction $hitungPenggantian,
        private readonly HitungBatasAkhirPulangAction $batasAkhirPulang,
        private readonly TentukanShiftEfektifAction $tentukanShiftEfektif,
        private readonly CariPresensiLintasHariAction $cariPresensiLintasHari,
    ) {}

    /**
     * Nama bulan Indonesia. Tidak memakai locale Carbon supaya tampilan
     * tidak bergantung pada ekstensi/locale server.
     *
     * @var array<int, string>
     */
    private const BULAN = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    /**
     * Rekap dashboard pegawai: kartu hari ini, ringkasan bulan berjalan, dan
     * total keterlambatan tahun berjalan.
     *
     * Semantik angka (keputusan QA, issue #34): `tepatWaktu` dan `terlambat`
     * adalah dua keranjang terpisah. Lima angka rekap bulan (tepatWaktu,
     * terlambat, cuti, sakit, dl) tidak saling tumpang tindih sehingga
     * jumlahnya sama dengan total baris presensi bulan itu.
     *
     * Baris `hadir` tanpa jam masuk atau tanpa shift tidak bisa dibuktikan
     * terlambat, jadi dihitung sebagai tepat waktu.
     *
     * @return array{
     *     hariIni: array{
     *         tanggal: string,
     *         labelTanggal: string,
     *         shift: array{kode: string, nama: string, jamMasuk: string, akhirMasuk: string, jamPulang: string, wfh: bool}|null,
     *         status: string|null,
     *         statusLabel: string|null,
     *         jamMasuk: string|null,
     *         jamKeluar: string|null,
     *         menitTerlambat: int,
     *         terlambat: bool,
     *         hariLibur: bool,
     *         penggantian: array<string, mixed>|null,
     *         batasAkhirPulang: string|null
     *     },
     *     bulanIni: array{
     *         label: string,
     *         tepatWaktu: int,
     *         terlambat: int,
     *         cuti: int,
     *         sakit: int,
     *         dl: int,
     *         totalHari: int,
     *         totalMenitTerlambat: int,
     *         totalMenitTerlambatTeks: string
     *     },
     *     tahunIni: array{
     *         tahun: int,
     *         hariTerlambat: int,
     *         totalMenitTerlambat: int,
     *         totalMenitTerlambatTeks: string
     *     }
     * }
     */
    public function __invoke(Pegawai $pegawai): array
    {
        $sekarang = $this->sekarang();
        $kodeDiabaikan = $this->kodeJamKerjaDiabaikan();

        $presensiTahun = Presensi::query()
            ->with(['jamKerja', 'pengajuan.cuti', 'penggantianKeterlambatan'])
            ->where('id_pegawai', $pegawai->id)
            ->whereBetween('tgl_presensi', [
                $sekarang->startOfYear()->toDateString(),
                $sekarang->endOfYear()->toDateString(),
            ])
            ->orderBy('tgl_presensi')
            ->get();

        $presensiBulan = $presensiTahun->filter(
            fn (Presensi $presensi): bool => str_starts_with(
                (string) $presensi->tgl_presensi,
                $sekarang->format('Y-m'),
            ),
        );

        $presensiHariIni = $presensiTahun->firstWhere('tgl_presensi', $sekarang->toDateString())
            ?? ($this->cariPresensiLintasHari)($pegawai, $sekarang);
        $shiftHariIni = $this->shiftHariIni($pegawai, $sekarang);

        if ($presensiHariIni !== null) {
            $shiftHariIni = $this->shiftTercatat($presensiHariIni) ?? $shiftHariIni;
        }

        return [
            'hariIni' => $this->ringkasHariIni(
                $sekarang,
                $shiftHariIni,
                $presensiHariIni,
                $kodeDiabaikan,
                $this->wfhHariIni($pegawai, $sekarang, $presensiHariIni, $shiftHariIni),
            ),
            'bulanIni' => $this->ringkasBulanan($presensiBulan, $sekarang, $kodeDiabaikan),
            'tahunIni' => $this->ringkasTahunan($presensiTahun, $sekarang, $kodeDiabaikan),
        ];
    }

    /**
     * Data kartu "hari ini" saja — dipakai halaman presensi (#31) supaya
     * status masuk/keluar dan shift berasal dari perhitungan yang sama
     * dengan dashboard (#34).
     *
     * @return array{
     *     tanggal: string,
     *     labelTanggal: string,
     *     shift: array{kode: string, nama: string, jamMasuk: string, akhirMasuk: string, jamPulang: string, wfh: bool}|null,
     *     status: string|null,
     *     statusLabel: string|null,
     *     jamMasuk: string|null,
     *     jamKeluar: string|null,
     *     menitTerlambat: int,
     *     terlambat: bool,
     *     hariLibur: bool,
     *     penggantian: array<string, mixed>|null,
     *     batasAkhirPulang: string|null
     * }
     */
    public function hariIni(Pegawai $pegawai): array
    {
        $sekarang = $this->sekarang();

        $presensi = Presensi::query()
            ->with(['jamKerja', 'pengajuan.cuti', 'penggantianKeterlambatan'])
            ->where('id_pegawai', $pegawai->id)
            ->where('tgl_presensi', $sekarang->toDateString())
            ->first()
            ?? ($this->cariPresensiLintasHari)($pegawai, $sekarang);

        $shift = $this->shiftHariIni($pegawai, $sekarang);

        if ($presensi !== null) {
            $shift = $this->shiftTercatat($presensi) ?? $shift;
        }

        return $this->ringkasHariIni(
            $sekarang,
            $shift,
            $presensi,
            $this->kodeJamKerjaDiabaikan(),
            $this->wfhHariIni($pegawai, $sekarang, $presensi, $shift),
        );
    }

    /**
     * Status WFH untuk tampilan radius. Untuk absen pulang shift malam,
     * keputusan diambil pada tanggal presensinya (kemarin), bukan hari ini.
     */
    private function wfhHariIni(
        Pegawai $pegawai,
        CarbonImmutable $sekarang,
        ?Presensi $presensi,
        ?JamKerja $shift,
    ): bool {
        if (! $shift instanceof JamKerja) {
            return false;
        }

        if ($shift->wfh) {
            return true;
        }

        $tanggal = $presensi?->tgl_presensi !== null
            ? CarbonImmutable::parse((string) $presensi->tgl_presensi, $this->zonaWaktu())
            : $sekarang;

        return $this->tentukanShiftEfektif->wfhPada($pegawai, $tanggal);
    }

    /**
     * Rekap keterlambatan satu pegawai pada satu bulan.
     *
     * @return array<string, mixed>
     */
    public function pegawaiBulanan(Pegawai $pegawai, int $tahun, int $bulan): array
    {
        $mulai = CarbonImmutable::create($tahun, $bulan, 1, 0, 0, 0, $this->zonaWaktu())->startOfMonth();

        return $this->ringkasBulanan(
            $this->presensiPeriode($pegawai, $mulai, $mulai->endOfMonth()),
            $mulai,
        );
    }

    /**
     * Rekap keterlambatan satu pegawai pada satu tahun.
     *
     * @return array<string, mixed>
     */
    public function pegawaiTahunan(Pegawai $pegawai, int $tahun): array
    {
        $mulai = CarbonImmutable::create($tahun, 1, 1, 0, 0, 0, $this->zonaWaktu())->startOfYear();

        return $this->ringkasTahunan(
            $this->presensiPeriode($pegawai, $mulai, $mulai->endOfYear()),
            $mulai,
        );
    }

    /**
     * Rekap keterlambatan semua pegawai pada satu bulan.
     *
     * @return array<string, mixed>
     */
    public function semuaBulanan(int $tahun, int $bulan): array
    {
        $mulai = CarbonImmutable::create($tahun, $bulan, 1, 0, 0, 0, $this->zonaWaktu())->startOfMonth();

        return $this->rekapSemua($mulai, $mulai->endOfMonth(), true);
    }

    /**
     * Rekap keterlambatan semua pegawai pada satu tahun.
     *
     * @return array<string, mixed>
     */
    public function semuaTahunan(int $tahun): array
    {
        $mulai = CarbonImmutable::create($tahun, 1, 1, 0, 0, 0, $this->zonaWaktu())->startOfYear();

        return $this->rekapSemua($mulai, $mulai->endOfYear(), false);
    }

    /**
     * Satu jalur rekap untuk dashboard admin dan halaman rekap (#44):
     * angka per pegawai berasal dari ringkasBulanan/ringkasTahunan yang sama
     * dengan dashboard pegawai dan laporan bulanan.
     *
     * @return array<string, mixed>
     */
    private function rekapSemua(CarbonImmutable $mulai, CarbonImmutable $selesai, bool $bulanan): array
    {
        $kodeDiabaikan = $this->kodeJamKerjaDiabaikan();

        $presensi = Presensi::query()
            ->with(['jamKerja', 'pengajuan.cuti', 'penggantianKeterlambatan'])
            ->whereBetween('tgl_presensi', [$mulai->toDateString(), $selesai->toDateString()])
            ->get()
            ->groupBy('id_pegawai');

        $pegawai = Pegawai::query()
            ->aktif()
            ->with('departemen:id,kode,nama')
            ->orderBy('nama')
            ->get(['id', 'nip', 'nama', 'id_dept']);

        $baris = [];

        foreach ($pegawai as $item) {
            $presensiPegawai = $presensi->get($item->id) ?? collect();
            $ringkas = $bulanan
                ? $this->ringkasBulanan($presensiPegawai, $mulai, $kodeDiabaikan)
                : $this->ringkasTahunan($presensiPegawai, $mulai, $kodeDiabaikan);

            $hariTerlambat = $bulanan ? $ringkas['terlambat'] : $ringkas['hariTerlambat'];

            $baris[] = [
                'id' => $item->id,
                'nip' => $item->nip,
                'nama' => $item->nama,
                'departemen' => $item->departemen?->nama,
                'hariTerlambat' => $hariTerlambat,
                'totalMenitTerlambat' => $ringkas['totalMenitTerlambat'],
                'totalMenitTerlambatTeks' => $ringkas['totalMenitTerlambatTeks'],
                'tepatWaktu' => $bulanan ? $ringkas['tepatWaktu'] : null,
                'cuti' => $bulanan ? $ringkas['cuti'] : null,
                'sakit' => $bulanan ? $ringkas['sakit'] : null,
                'dl' => $bulanan ? $ringkas['dl'] : null,
                'totalHari' => $bulanan ? $ringkas['totalHari'] : null,
            ];
        }

        usort($baris, function (array $a, array $b): int {
            return $b['totalMenitTerlambat'] <=> $a['totalMenitTerlambat']
                ?: strcmp($a['nama'], $b['nama']);
        });

        $totalMenit = array_sum(array_column($baris, 'totalMenitTerlambat'));
        $totalHari = array_sum(array_column($baris, 'hariTerlambat'));

        return [
            'labelPeriode' => $bulanan
                ? $mulai->locale('id')->translatedFormat('F Y')
                : $mulai->format('Y'),
            'baris' => $baris,
            'ringkasan' => [
                'totalPegawai' => count($baris),
                'pegawaiTerlambat' => count(array_filter($baris, fn (array $item): bool => $item['hariTerlambat'] > 0)),
                'totalHariTerlambat' => $totalHari,
                'totalMenitTerlambat' => $totalMenit,
                'totalMenitTerlambatTeks' => $this->formatMenit($totalMenit),
            ],
        ];
    }

    /**
     * @return Collection<int, Presensi>
     */
    private function presensiPeriode(Pegawai $pegawai, CarbonImmutable $mulai, CarbonImmutable $selesai): Collection
    {
        return Presensi::query()
            ->with(['jamKerja', 'pengajuan.cuti', 'penggantianKeterlambatan'])
            ->where('id_pegawai', $pegawai->id)
            ->whereBetween('tgl_presensi', [$mulai->toDateString(), $selesai->toDateString()])
            ->orderBy('tgl_presensi')
            ->get();
    }

    private function zonaWaktu(): string
    {
        return (string) config('presensi.zona_waktu', 'Asia/Jakarta');
    }

    /**
     * Ringkasan satu bulan dari baris presensi yang sudah difilter.
     *
     * Dipakai dashboard (#34). Rekap semua pegawai (#44) dapat mengelompokkan
     * baris per pegawai lalu memanggil metode ini supaya angka dashboard dan
     * halaman rekap berasal dari perhitungan yang sama. Baris wajib sudah
     * memuat relasi `jamKerja` (eager load) agar tidak memicu N+1.
     *
     * @param  Collection<int, Presensi>  $presensiBulan
     * @param  list<string>|null  $kodeDiabaikan  Default: ambil dari config/presensi.php
     * @return array{
     *     label: string,
     *     tepatWaktu: int,
     *     terlambat: int,
     *     cuti: int,
     *     sakit: int,
     *     dl: int,
     *     totalHari: int,
     *     totalMenitTerlambat: int,
     *     totalMenitTerlambatTeks: string,
     *     daftar: list<array{tanggal: string, labelTanggal: string, jamMasuk: string|null, jamKeluar: string|null, status: string, statusLabel: string, menitTerlambat: int, terlambat: bool}>
     * }
     */
    public function ringkasBulanan(
        Collection $presensiBulan,
        CarbonInterface $bulan,
        ?array $kodeDiabaikan = null,
    ): array {
        $kodeDiabaikan ??= $this->kodeJamKerjaDiabaikan();

        $tepatWaktu = 0;
        $terlambat = 0;
        $cuti = 0;
        $sakit = 0;
        $dl = 0;
        $totalMenitTerlambat = 0;
        $totalHari = 0;

        $presensiPerTanggal = $presensiBulan->keyBy(
            fn (Presensi $presensi): string => CarbonImmutable::parse((string) $presensi->tgl_presensi, $this->zonaWaktu())->toDateString()
        );

        $mulai = CarbonImmutable::create($bulan->year, $bulan->month, 1, 0, 0, 0, $this->zonaWaktu())->startOfMonth();
        $akhir = $mulai->endOfMonth();
        $hariIni = $this->sekarang()->toDateString();
        $batas = $akhir->toDateString() > $hariIni ? $this->sekarang()->startOfDay() : $akhir;
        $daftar = [];

        for ($tanggal = $mulai; $tanggal->lessThanOrEqualTo($batas); $tanggal = $tanggal->addDay()) {
            $key = $tanggal->toDateString();
            $presensi = $presensiPerTanggal->get($key);

            if ($presensi === null) {
                $daftar[] = [
                    'tanggal' => $key,
                    'labelTanggal' => $tanggal->day.' '.self::BULAN[$tanggal->month],
                    'jamMasuk' => null,
                    'jamKeluar' => null,
                    'status' => 'belum',
                    'statusLabel' => 'Belum absen',
                    'menitTerlambat' => 0,
                    'terlambat' => false,
                ];

                continue;
            }

            $menit = $this->menitTerlambat($presensi, $kodeDiabaikan);
            $totalHari++;

            $daftar[] = [
                'tanggal' => $key,
                'labelTanggal' => $tanggal->day.' '.self::BULAN[$tanggal->month],
                'jamMasuk' => $this->formatJam($presensi->jam_masuk),
                'jamKeluar' => $this->formatJam($presensi->jam_keluar),
                'status' => $presensi->status,
                'statusLabel' => $presensi->labelStatus(),
                'menitTerlambat' => $menit,
                'terlambat' => $menit > 0,
            ];

            if ($presensi->status === 'hadir') {
                if ($menit > 0) {
                    $terlambat++;
                    $totalMenitTerlambat += $menit;
                } else {
                    $tepatWaktu++;
                }

                continue;
            }

            if ($presensi->status === 'cuti') {
                $cuti++;
            } elseif ($presensi->status === 'sakit') {
                $sakit++;
            } elseif ($presensi->status === 'dl') {
                $dl++;
            }
        }

        usort($daftar, fn (array $a, array $b): int => strcmp($b['tanggal'], $a['tanggal']));

        return [
            'label' => self::BULAN[$bulan->month].' '.$bulan->year,
            'tepatWaktu' => $tepatWaktu,
            'terlambat' => $terlambat,
            'cuti' => $cuti,
            'sakit' => $sakit,
            'dl' => $dl,
            'totalHari' => $totalHari,
            'totalMenitTerlambat' => $totalMenitTerlambat,
            'totalMenitTerlambatTeks' => $this->formatMenit($totalMenitTerlambat),
            'daftar' => $daftar,
        ];
    }

    /**
     * Total keterlambatan satu tahun berjalan.
     *
     * @param  Collection<int, Presensi>  $presensiTahun
     * @param  list<string>|null  $kodeDiabaikan  Default: ambil dari config/presensi.php
     * @return array{
     *     tahun: int,
     *     hariTerlambat: int,
     *     totalMenitTerlambat: int,
     *     totalMenitTerlambatTeks: string
     * }
     */
    public function ringkasTahunan(
        Collection $presensiTahun,
        CarbonInterface $tahun,
        ?array $kodeDiabaikan = null,
    ): array {
        $kodeDiabaikan ??= $this->kodeJamKerjaDiabaikan();

        $hariTerlambat = 0;
        $totalMenitTerlambat = 0;

        foreach ($presensiTahun as $presensi) {
            $menit = $this->menitTerlambat($presensi, $kodeDiabaikan);

            if ($menit > 0) {
                $hariTerlambat++;
                $totalMenitTerlambat += $menit;
            }
        }

        return [
            'tahun' => $tahun->year,
            'hariTerlambat' => $hariTerlambat,
            'totalMenitTerlambat' => $totalMenitTerlambat,
            'totalMenitTerlambatTeks' => $this->formatMenit($totalMenitTerlambat),
        ];
    }

    /**
     * Menit keterlambatan satu baris presensi. Perhitungan aslinya ada di
     * HitungMenitTerlambatAction agar dipakai bersama histori (#33) dan
     * rekap semua pegawai (#44).
     *
     * @param  list<string>  $kodeDiabaikan
     */
    private function menitTerlambat(Presensi $presensi, array $kodeDiabaikan): int
    {
        return ($this->hitungMenitTerlambat)($presensi, $kodeDiabaikan);
    }

    /**
     * Shift yang tercatat pada presensi, dengan jam pulang dari snapshot.
     * Master shift bisa berubah (mis. JWFH selalu 16:30), sedangkan baris
     * presensi sudah menyimpan jam pulang yang berlaku saat absen masuk.
     */
    private function shiftTercatat(Presensi $presensi): ?JamKerja
    {
        $shift = $presensi->jamKerja;

        if (! $shift instanceof JamKerja) {
            return null;
        }

        $jamPulang = $presensi->shift_jam_pulang;

        if (! is_string($jamPulang) || $jamPulang === '' || $jamPulang === $shift->jam_pulang) {
            return $shift;
        }

        $tercatat = clone $shift;
        $tercatat->jam_pulang = $jamPulang;

        return $tercatat;
    }

    /**
     * Shift yang dijadwalkan untuk pegawai pada hari ini, bila ada.
     */
    private function shiftHariIni(Pegawai $pegawai, CarbonInterface $sekarang): ?JamKerja
    {
        if (HariLibur::padaTanggal($sekarang)) {
            return null;
        }

        $namaHari = KonfigurasiJamKerja::HARI[$sekarang->dayOfWeekIso - 1];

        $shift = KonfigurasiJamKerja::query()
            ->with('jamKerja')
            ->where('id_pegawai', $pegawai->id)
            ->where('hari', $namaHari)
            ->first()
            ?->jamKerja;

        return $this->tentukanShiftEfektif->untukBase($pegawai, $sekarang, $shift);
    }

    /**
     * Tanggal absensi dinilai pada zona waktu kantor, bukan zona waktu
     * aplikasi (config/app.php masih UTC). Lihat config/presensi.php.
     */
    private function sekarang(): CarbonImmutable
    {
        return CarbonImmutable::now((string) config('presensi.zona_waktu', 'Asia/Jakarta'));
    }

    /**
     * @param  list<string>  $kodeDiabaikan
     * @return array{
     *     tanggal: string,
     *     labelTanggal: string,
     *     shift: array{kode: string, nama: string, jamMasuk: string, akhirMasuk: string, jamPulang: string, wfh: bool}|null,
     *     status: string|null,
     *     statusLabel: string|null,
     *     jamMasuk: string|null,
     *     jamKeluar: string|null,
     *     presensiId: int|null,
     *     fotoMasuk: string|null,
     *     fotoKeluar: string|null,
     *     menitTerlambat: int,
     *     terlambat: bool,
     *     hariLibur: bool,
     *     penggantian: array<string, mixed>|null,
     *     batasAkhirPulang: string|null
     * }
     */
    private function ringkasHariIni(
        CarbonImmutable $sekarang,
        ?JamKerja $shift,
        ?Presensi $presensi,
        array $kodeDiabaikan,
        bool $wfhHariIni = false,
    ): array {
        $menitTerlambat = $presensi === null ? 0 : $this->menitTerlambat($presensi, $kodeDiabaikan);

        /*
         * Batas akhir absen pulang (#159) untuk konfirmasi peringatan PSW4
         * di halaman presensi. Baris tanpa presensi atau tanpa jam pulang
         * tidak punya batas yang bisa dipastikan.
         */
        $batasAkhirPulang = $presensi === null || $shift === null
            ? null
            : (($this->batasAkhirPulang)($presensi, $shift)?->format('H:i'));

        return [
            'tanggal' => $sekarang->toDateString(),
            'labelTanggal' => implode(', ', [
                KonfigurasiJamKerja::HARI[$sekarang->dayOfWeekIso - 1],
                $sekarang->day.' '.self::BULAN[$sekarang->month].' '.$sekarang->year,
            ]),
            'shift' => $shift === null ? null : [
                'kode' => $shift->kode,
                'nama' => $shift->nama,
                'jamMasuk' => $this->formatJam($shift->jam_masuk) ?? '-',
                'akhirMasuk' => $this->formatJam($shift->akhir_masuk) ?? '-',
                'jamPulang' => $this->formatJam($shift->jam_pulang) ?? '-',
                'wfh' => (bool) $shift->wfh || $wfhHariIni,
            ],
            'status' => $presensi?->status,
            'statusLabel' => $presensi?->labelStatus(),
            'jamMasuk' => $this->formatJam($presensi?->jam_masuk),
            'jamKeluar' => $this->formatJam($presensi?->jam_keluar),
            'presensiId' => $presensi?->id,
            'fotoMasuk' => $presensi?->foto_masuk,
            'fotoKeluar' => $presensi?->foto_keluar,
            'menitTerlambat' => $menitTerlambat,
            'terlambat' => $menitTerlambat > 0,
            'hariLibur' => HariLibur::padaTanggal($sekarang),
            'penggantian' => $presensi === null ? null : ($this->hitungPenggantian)($presensi),
            'batasAkhirPulang' => $batasAkhirPulang,
        ];
    }

    private function formatJam(?string $jam): ?string
    {
        if ($jam === null || $jam === '') {
            return null;
        }

        return Carbon::parse($jam)->format('H:i');
    }

    private function formatMenit(int $menit): string
    {
        if ($menit <= 0) {
            return '0 menit';
        }

        $jam = intdiv($menit, 60);
        $sisa = $menit % 60;

        if ($jam === 0) {
            return $sisa.' menit';
        }

        if ($sisa === 0) {
            return $jam.' jam';
        }

        return $jam.' jam '.$sisa.' menit';
    }

    /**
     * Kode shift yang sengaja tidak dihitung terlambat (mis. JK03 untuk
     * lembur/akhir pekan pada data lama). Dapat diubah lewat .env.
     *
     * @return list<string>
     */
    private function kodeJamKerjaDiabaikan(): array
    {
        $kode = config('presensi.kode_jam_kerja_diabaikan', []);

        return is_array($kode) ? array_values($kode) : [];
    }
}
