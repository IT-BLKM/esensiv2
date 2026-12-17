<?php

namespace App\Actions\Laporan;

use App\Actions\Presensi\HitungBatasAkhirPulangAction;
use App\Actions\Presensi\HitungMenitPulangCepatAction;
use App\Actions\Presensi\HitungMenitTerlambatAction;
use App\Actions\Presensi\HitungPenggantianKeterlambatanAction;
use App\Actions\Tunjangan\AmbilTingkatTunjanganAction;
use App\Models\JamKerja;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\Presensi;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Hitung potongan tunjangan kinerja dari keterlambatan (TL), pulang
 * sebelum waktu (PSW), dan cuti sakit (issue #173).
 *
 * Satu baris presensi menghasilkan paling banyak satu tingkat TL dan satu
 * tingkat PSW. Persentase dijumlahkan per periode; nominal rupiah dihitung
 * terpisah oleh LengkapiTukinAction bila master nominal jabatan tersedia.
 *
 * Potongan cuti sakit dihitung terpisah lewat HitungPotonganCutiSakitAction
 * dan digabungkan ke totalPersen sehingga nominal TUKIN otomatis ikut
 * terpotong. Perhitungan TL/PSW tidak berubah.
 *
 * Frasa "bila tidak mengganti waktu keterlambatan" dijalankan lewat
 * HitungPenggantianKeterlambatanAction: TL 0 bila pegawai memenuhi jendela
 * pulang penggantian pada hari yang sama. PSW1–PSW3 dihitung otomatis dari
 * `jam_keluar` terhadap `jam_pulang` shift; PSW4 langsung bila absen pulang
 * melewati batas akhir atau tanpa absen pulang setelah batas akhir
 * (HitungBatasAkhirPulangAction, issue #159).
 *
 * Hari kerja terjadwal yang tidak punya baris presensi sama sekali ikut
 * dinilai lewat HitungHariTanpaPresensiAction (issue #167): TL3 setelah batas
 * akhir masuk dan PSW4 setelah batas akhir pulang, sehingga satu hari tanpa
 * absen sama sekali terkena TL3 + PSW4.
 */
class HitungPotonganTunjanganKinerjaAction
{
    private const LEVEL_TANPA_MASUK = 'TL3';

    private const LEVEL_TANPA_PULANG = 'PSW4';

    /**
     * Label hari per tanggal. Ribuan baris presensi dibagi ke ~365 tanggal,
     * jadi Carbon::translatedFormat cukup sekali per tanggal.
     *
     * @var array<string, string>
     */
    private array $labelHariCache = [];

    public function __construct(
        private readonly HitungMenitTerlambatAction $hitungMenitTerlambat,
        private readonly HitungMenitPulangCepatAction $hitungMenitPulangCepat,
        private readonly HitungBatasAkhirPulangAction $batasAkhirPulang,
        private readonly HitungPenggantianKeterlambatanAction $hitungPenggantian,
        private readonly AmbilTingkatTunjanganAction $ambilTingkat,
        private readonly HitungHariTanpaPresensiAction $hariTanpaPresensi,
        private readonly HitungPotonganCutiSakitAction $potonganCutiSakit,
    ) {}

    /**
     * @return array{
     *     mulai: string,
     *     selesai: string,
     *     baris: list<array{
     *         tanggal: string,
     *         hari: string,
     *         jamMasuk: string|null,
     *         jamKeluar: string|null,
     *         shift: string,
     *         menitTerlambat: int|null,
     *         levelTl: string|null,
     *         persenTl: float,
     *         menitDiganti: int,
     *         bisaDiganti: bool,
     *         penggantianTerpenuhi: bool,
     *         targetPulang: string|null,
     *         batasPulang: string|null,
     *         catatanPenggantian: string|null,
     *         menitPulangCepat: int|null,
     *         levelPsw: string|null,
     *         persenPsw: float,
     *         persenTotal: float
     *     }>,
     *     rincianCutiSakit: list<array<string, mixed>>,
     *     ringkasan: array{
     *         jumlahHari: int,
     *         jumlahTl1: int,
     *         jumlahTl2: int,
     *         jumlahTl3: int,
     *         jumlahPsw1: int,
     *         jumlahPsw2: int,
     *         jumlahPsw3: int,
     *         jumlahPsw4: int,
     *         jumlahPenggantian: int,
     *         totalMenitTerlambat: int,
     *         totalMenitDiganti: int,
     *         totalMenitPulangCepat: int,
     *         totalPersenTl: float,
     *         totalPersenPsw: float,
     *         persenCutiSakit: float,
     *         jumlahHariCutiSakit: int,
     *         totalPersen: float,
     *         persenTingkat: array<string, float>
     *     }
     * }
     */
    public function __invoke(Pegawai $pegawai, CarbonInterface $mulai, CarbonInterface $selesai): array
    {
        $mulai = CarbonImmutable::parse($mulai->format('Y-m-d'))->startOfDay();
        $selesai = CarbonImmutable::parse($selesai->format('Y-m-d'))->startOfDay();

        $presensi = Presensi::query()
            ->with(['jamKerja', 'pengajuan', 'penggantianKeterlambatan'])
            ->where('id_pegawai', $pegawai->id)
            ->whereBetween('tgl_presensi', [$mulai->toDateString(), $selesai->toDateString()])
            ->orderBy('tgl_presensi')
            ->get();

        $cutiSakit = ($this->potonganCutiSakit)($pegawai, $mulai, $selesai);

        return $this->ringkas(
            $this->lengkapiHariTanpaPresensi($pegawai, $presensi, $mulai, $selesai),
            $mulai,
            $selesai,
            $cutiSakit,
        );
    }

    /**
     * Hitung dari koleksi presensi yang sudah dimuat (menghindari N+1 pada
     * rekap tren tahunan).
     *
     * @param  Collection<int, Presensi>  $presensi
     * @return array<string, mixed>
     */
    public function dariPresensi(Pegawai $pegawai, Collection $presensi, CarbonInterface $mulai, CarbonInterface $selesai): array
    {
        $mulai = CarbonImmutable::parse($mulai->format('Y-m-d'))->startOfDay();
        $selesai = CarbonImmutable::parse($selesai->format('Y-m-d'))->startOfDay();

        $cutiSakit = ($this->potonganCutiSakit)($pegawai, $mulai, $selesai);

        return $this->ringkas(
            $this->lengkapiHariTanpaPresensi($pegawai, $presensi, $mulai, $selesai),
            $mulai,
            $selesai,
            $cutiSakit,
        );
    }

    /**
     * Gabungkan baris presensi nyata dengan hari kerja terjadwal yang tidak
     * punya presensi, lalu urutkan per tanggal (issue #167).
     *
     * @param  Collection<int, Presensi>  $presensi
     * @return Collection<int, Presensi>
     */
    private function lengkapiHariTanpaPresensi(
        Pegawai $pegawai,
        Collection $presensi,
        CarbonImmutable $mulai,
        CarbonImmutable $selesai,
    ): Collection {
        $tanggalAda = $presensi
            ->map(fn (Presensi $item): string => (string) $item->tgl_presensi)
            ->all();
        $tanpaPresensi = ($this->hariTanpaPresensi)($pegawai, $mulai, $selesai, $tanggalAda);

        if ($tanpaPresensi === []) {
            return $presensi;
        }

        return $presensi
            ->concat($tanpaPresensi)
            ->sortBy(fn (Presensi $item): string => (string) $item->tgl_presensi)
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    public function bulanan(Pegawai $pegawai, int $tahun, int $bulan): array
    {
        $mulai = CarbonImmutable::create($tahun, $bulan, 1)->startOfMonth();

        $hasil = ($this)($pegawai, $mulai, $mulai->endOfMonth());

        return [
            ...$hasil,
            'tahun' => $tahun,
            'bulan' => $bulan,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function tahunan(Pegawai $pegawai, int $tahun): array
    {
        $mulai = CarbonImmutable::create($tahun, 1, 1)->startOfYear();

        $hasil = ($this)($pegawai, $mulai, $mulai->endOfYear());

        return [
            ...$hasil,
            'tahun' => $tahun,
        ];
    }

    /**
     * @param  Collection<int, Presensi>  $presensi
     * @param  array{persen: float, rincian: list<array<string, mixed>>}  $cutiSakit
     * @return array{
     *     mulai: string,
     *     selesai: string,
     *     baris: list<array<string, mixed>>,
     *     rincianCutiSakit: list<array<string, mixed>>,
     *     ringkasan: array<string, mixed>
     * }
     */
    private function ringkas(
        Collection $presensi,
        CarbonImmutable $mulai,
        CarbonImmutable $selesai,
        array $cutiSakit,
    ): array {
        $baris = [];
        $jumlah = [
            'TL1' => 0,
            'TL2' => 0,
            'TL3' => 0,
            'PSW1' => 0,
            'PSW2' => 0,
            'PSW3' => 0,
            'PSW4' => 0,
        ];
        $totalMenitTerlambat = 0;
        $totalMenitPulangCepat = 0;
        $jumlahPenggantian = 0;
        $totalMenitDiganti = 0;

        foreach ($presensi as $item) {
            $hasil = $this->hitungBaris($item);

            if ($hasil === null) {
                continue;
            }

            if ($hasil['levelTl'] !== null) {
                $jumlah[$hasil['levelTl']]++;
            }

            if ($hasil['levelPsw'] !== null) {
                $jumlah[$hasil['levelPsw']]++;
            }

            $totalMenitTerlambat += $hasil['menitTerlambat'] ?? 0;
            $totalMenitPulangCepat += $hasil['menitPulangCepat'] ?? 0;

            if ($hasil['penggantianTerpenuhi']) {
                $jumlahPenggantian++;
                $totalMenitDiganti += $hasil['menitDiganti'];
            }

            $baris[] = $hasil;
        }

        $totalPersenTl = round(array_sum(array_column($baris, 'persenTl')), 2);
        $totalPersenPsw = round(array_sum(array_column($baris, 'persenPsw')), 2);
        $persenCutiSakit = (float) ($cutiSakit['persen'] ?? 0.0);
        $rincianCutiSakit = $cutiSakit['rincian'] ?? [];
        $jumlahHariCutiSakit = array_sum(array_column($rincianCutiSakit, 'hari_dihitung'));

        return [
            'mulai' => $mulai->toDateString(),
            'selesai' => $selesai->toDateString(),
            'baris' => $baris,
            'rincianCutiSakit' => $rincianCutiSakit,
            'ringkasan' => [
                'jumlahHari' => count($baris),
                'jumlahTl1' => $jumlah['TL1'],
                'jumlahTl2' => $jumlah['TL2'],
                'jumlahTl3' => $jumlah['TL3'],
                'jumlahPsw1' => $jumlah['PSW1'],
                'jumlahPsw2' => $jumlah['PSW2'],
                'jumlahPsw3' => $jumlah['PSW3'],
                'jumlahPsw4' => $jumlah['PSW4'],
                'jumlahPenggantian' => $jumlahPenggantian,
                'totalMenitTerlambat' => $totalMenitTerlambat,
                'totalMenitDiganti' => $totalMenitDiganti,
                'totalMenitPulangCepat' => $totalMenitPulangCepat,
                'totalPersenTl' => $totalPersenTl,
                'totalPersenPsw' => $totalPersenPsw,
                'persenCutiSakit' => $persenCutiSakit,
                'jumlahHariCutiSakit' => (int) $jumlahHariCutiSakit,
                'totalPersen' => round($totalPersenTl + $totalPersenPsw + $persenCutiSakit, 2),
                'persenTingkat' => [
                    'TL1' => $this->persenUntuk('keterlambatan', 'TL1'),
                    'TL2' => $this->persenUntuk('keterlambatan', 'TL2'),
                    'TL3' => $this->persenUntuk('keterlambatan', 'TL3'),
                    'PSW1' => $this->persenUntuk('pulang_cepat', 'PSW1'),
                    'PSW2' => $this->persenUntuk('pulang_cepat', 'PSW2'),
                    'PSW3' => $this->persenUntuk('pulang_cepat', 'PSW3'),
                    'PSW4' => $this->persenUntuk('pulang_cepat', 'PSW4'),
                ],
            ],
        ];
    }

    /**
     * @return array{
     *     tanggal: string,
     *     hari: string,
     *     jamMasuk: string|null,
     *     jamKeluar: string|null,
     *     shift: string,
     *     menitTerlambat: int|null,
     *     levelTl: string|null,
     *     persenTl: float,
     *     menitDiganti: int,
     *     bisaDiganti: bool,
     *     penggantianTerpenuhi: bool,
     *     targetPulang: string|null,
     *     batasPulang: string|null,
     *     catatanPenggantian: string|null,
     *     menitPulangCepat: int|null,
     *     levelPsw: string|null,
     *     persenPsw: float,
     *     persenTotal: float
     * }|null
     */
    private function hitungBaris(Presensi $presensi): ?array
    {
        if ($presensi->status !== 'hadir') {
            return null;
        }

        $shift = $presensi->jamKerja;

        if (! $shift instanceof JamKerja || in_array($shift->kode, $this->kodeJamKerjaDiabaikan(), true)) {
            return null;
        }

        if ($this->dinasLuarSetengahHari($presensi)) {
            return null;
        }

        $penggantian = ($this->hitungPenggantian)($presensi);
        [$levelTl, $menitTerlambat] = $this->keterlambatan($presensi, $penggantian);
        [$levelPsw, $menitPulangCepat] = $this->pulangCepat($presensi, $presensi->shift_jam_pulang ?? $shift->jam_pulang);

        return [
            'tanggal' => (string) $presensi->tgl_presensi,
            'hari' => $this->labelHari((string) $presensi->tgl_presensi),
            'jamMasuk' => $this->formatJam($presensi->jam_masuk),
            'jamKeluar' => $this->formatJam($presensi->jam_keluar),
            'shift' => $shift->kode,
            'menitTerlambat' => $menitTerlambat,
            'levelTl' => $levelTl,
            'persenTl' => $levelTl === null ? 0.0 : $this->persenUntuk('keterlambatan', $levelTl),
            'menitDiganti' => $penggantian['menitDiganti'] ?? 0,
            'bisaDiganti' => $penggantian['bisaDiganti'] ?? false,
            'penggantianTerpenuhi' => $penggantian['terpenuhi'] ?? false,
            'targetPulang' => $penggantian['targetPulang'] ?? null,
            'batasPulang' => $penggantian['batasPulang'] ?? null,
            'catatanPenggantian' => $penggantian['catatan'] ?? null,
            'menitPulangCepat' => $menitPulangCepat,
            'levelPsw' => $levelPsw,
            'persenPsw' => $levelPsw === null ? 0.0 : $this->persenUntuk('pulang_cepat', $levelPsw),
            'persenTotal' => round(
                ($levelTl === null ? 0.0 : $this->persenUntuk('keterlambatan', $levelTl))
                + ($levelPsw === null ? 0.0 : $this->persenUntuk('pulang_cepat', $levelPsw)),
                2,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $penggantian
     * @return array{0: string|null, 1: int|null}
     */
    private function keterlambatan(Presensi $presensi, ?array $penggantian): array
    {
        // Hadir tanpa jam masuk dianggap tidak mengisi daftar hadir masuk.
        if ($presensi->jam_masuk === null) {
            return [self::LEVEL_TANPA_MASUK, null];
        }

        $menit = ($this->hitungMenitTerlambat)($presensi);

        if ($menit <= 0) {
            return [null, 0];
        }

        // Penggantian hari yang sama yang memenuhi jendela menghapus TL.
        if (($penggantian['terpenuhi'] ?? false) === true) {
            return [null, $menit];
        }

        return [$this->tingkat('keterlambatan', $menit)['level'] ?? null, $menit];
    }

    /**
     * @return array{0: string|null, 1: int|null}
     */
    private function pulangCepat(Presensi $presensi, ?string $jamPulang): array
    {
        if ($jamPulang === null || $jamPulang === '') {
            return [null, null];
        }

        /*
         * PSW4 (#159): absen pulang melewati batas akhir (target pulang +
         * 60 menit) atau hadir tanpa absen pulang setelah shift berakhir.
         * Ini bukan pulang lebih awal, jadi menit pulang cepatnya nol.
         */
        if (($this->batasAkhirPulang)->psw4($presensi)) {
            return [self::LEVEL_TANPA_PULANG, null];
        }

        if ($presensi->jam_keluar === null) {
            return [null, null];
        }

        $menit = ($this->hitungMenitPulangCepat)($presensi);

        if ($menit <= 0) {
            return [null, 0];
        }

        return [$this->tingkat('pulang_cepat', $menit)['level'] ?? null, $menit];
    }

    private function formatJam(?string $jam): ?string
    {
        return $jam === null || $jam === ''
            ? null
            : CarbonImmutable::parse($jam)->format('H:i');
    }

    private function labelHari(string $tanggal): string
    {
        return $this->labelHariCache[$tanggal] ??= CarbonImmutable::parse($tanggal)
            ->locale('id')
            ->translatedFormat('l');
    }

    private function dinasLuarSetengahHari(Presensi $presensi): bool
    {
        $pengajuan = $presensi->pengajuan;

        return $pengajuan !== null
            && $pengajuan->jenis === 'dl'
            && $pengajuan->mode_dl === Pengajuan::MODE_DL_SETENGAH;
    }

    /**
     * @return Collection<int, array{level: string, min: int, max: int|null, persen: float}>
     */
    private function daftarTingkat(string $kunci): Collection
    {
        return ($this->ambilTingkat)($kunci);
    }

    /**
     * @return array{level: string, min: int, max: int|null, persen: float}|null
     */
    private function tingkat(string $kunci, int $menit): ?array
    {
        return $this->daftarTingkat($kunci)->first(function (array $tingkat) use ($menit): bool {
            return $menit >= $tingkat['min']
                && ($tingkat['max'] === null || $menit <= $tingkat['max']);
        });
    }

    private function persenUntuk(string $kunci, string $level): float
    {
        $tingkat = $this->daftarTingkat($kunci)->firstWhere('level', $level);

        return (float) ($tingkat['persen'] ?? 0.0);
    }

    /**
     * @return list<string>
     */
    private function kodeJamKerjaDiabaikan(): array
    {
        $kode = config('presensi.kode_jam_kerja_diabaikan', []);

        return is_array($kode) ? array_values($kode) : [];
    }
}
