<?php

namespace App\Actions\Laporan;

use App\Actions\Pengajuan\DaftarHariKerjaAction;
use App\Models\Cuti;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Hitung potongan TUKIN akibat cuti sakit (issue #173).
 *
 * Sakit biasa: hari kerja ke-1 s.d. ke-3 bebas, hari ke-4 dst 2,5%/hari.
 * Rawat inap: hari kerja ke-1 s.d. ke-25 bebas, hari ke-26 dst 2,5%/hari.
 *
 * Posisi hari dihitung dari awal episode (bukan reset tiap bulan), sehingga
 * episode yang melewati batas bulan tetap benar. Hanya hari kerja yang jatuh
 * di periode laporan yang dihitung ke total.
 */
class HitungPotonganCutiSakitAction
{
    private const PERSSEN_PER_HARI = 2.5;

    private const BATAS_BIASA = 3;

    private const BATAS_RAWAT_INAP = 25;

    /** @var array<int, Collection<int, Pengajuan>> */
    private array $episodeCache = [];

    public function __construct(
        private readonly DaftarHariKerjaAction $daftarHariKerja,
    ) {}

    /**
     * @return array{
     *     persen: float,
     *     rincian: list<array{
     *         pengajuan_id: int,
     *         tanggal_mulai: string,
     *         tanggal_berakhir: string,
     *         rawat_inap: bool,
     *         batas_bebas: int,
     *         hari_dihitung: int,
     *         persen: float,
     *         hari: list<array{
     *             tanggal: string,
     *             posisi: int,
     *             dihitung: bool,
     *             persen: float
     *         }>
     *     }>
     * }
     */
    public function __invoke(Pegawai $pegawai, CarbonInterface $mulai, CarbonInterface $selesai): array
    {
        $mulai = CarbonImmutable::parse($mulai->format('Y-m-d'))->startOfDay();
        $selesai = CarbonImmutable::parse($selesai->format('Y-m-d'))->startOfDay();

        /*
         * Semua episode sakit pegawai dimuat sekali per instance; rekap
         * tahunan memanggil action ini dua belas kali per pegawai.
         */
        $semuaEpisode = $this->episodeCache[$pegawai->id] ??= Pengajuan::query()
            ->where('id_pegawai', $pegawai->id)
            ->where('status', 'approved')
            ->where(function ($query) {
                $query->where(function ($q) {
                    $q->where('jenis', 'cuti')
                        ->whereHas('cuti', fn ($q2) => $q2->where('kode', Cuti::KODE_SAKIT));
                })->orWhere('jenis', 'sakit');
            })
            ->orderBy('tanggal_mulai')
            ->get();

        $pengajuan = $semuaEpisode->filter(
            fn (Pengajuan $episode): bool => (string) $episode->tanggal_mulai <= $selesai->toDateString()
                && (string) $episode->tanggal_berakhir >= $mulai->toDateString(),
        )->values();

        $totalPersen = 0.0;
        $rincian = [];

        foreach ($pengajuan as $episode) {
            $episodeMulai = CarbonImmutable::parse((string) $episode->tanggal_mulai)->startOfDay();
            $episodeSelesai = CarbonImmutable::parse((string) $episode->tanggal_berakhir)->startOfDay();
            $rawatInap = (bool) $episode->rawat_inap;
            $batasBebas = $rawatInap ? self::BATAS_RAWAT_INAP : self::BATAS_BIASA;

            // Hitung hari kerja untuk SELURUH episode agar posisi hari benar.
            $hariKerjaEpisode = ($this->daftarHariKerja)($pegawai, $episodeMulai, $episodeSelesai);

            $persenEpisode = 0.0;
            $hariDihitung = 0;
            $hari = [];

            foreach ($hariKerjaEpisode as $index => $item) {
                $tanggal = CarbonImmutable::parse($item['tanggal']);
                $posisi = $index + 1;
                $dihitung = $posisi > $batasBebas;
                $persenHari = $dihitung ? self::PERSSEN_PER_HARI : 0.0;

                // Hanya hari yang jatuh di periode laporan yang dihitung.
                if ($tanggal->gte($mulai) && $tanggal->lte($selesai)) {
                    $persenEpisode += $persenHari;

                    if ($dihitung) {
                        $hariDihitung++;
                    }

                    $hari[] = [
                        'tanggal' => $item['tanggal'],
                        'posisi' => $posisi,
                        'dihitung' => $dihitung,
                        'persen' => $persenHari,
                    ];
                }
            }

            $totalPersen += $persenEpisode;

            $rincian[] = [
                'pengajuan_id' => (int) $episode->id,
                'tanggal_mulai' => (string) $episode->tanggal_mulai,
                'tanggal_berakhir' => (string) $episode->tanggal_berakhir,
                'rawat_inap' => $rawatInap,
                'batas_bebas' => $batasBebas,
                'hari_dihitung' => $hariDihitung,
                'persen' => round($persenEpisode, 2),
                'hari' => $hari,
            ];
        }

        return [
            'persen' => round($totalPersen, 2),
            'rincian' => $rincian,
        ];
    }
}
