<?php

namespace App\Actions\Presensi;

use App\Actions\Wfh\TentukanShiftEfektifAction;
use App\Models\HariLibur;
use App\Models\JamKerja;
use App\Models\KonfigurasiJamKerja;
use App\Models\Pegawai;
use App\Models\Presensi;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

class CariHistoriPresensiAction
{
    public function __construct(
        private readonly HitungMenitTerlambatAction $hitungMenitTerlambat,
        private readonly HitungPenggantianKeterlambatanAction $hitungPenggantian,
        private readonly TentukanShiftEfektifAction $tentukanShift,
    ) {}

    /**
     * Histori presensi satu pegawai pada satu bulan, urut terbaru.
     *
     * Query memakai Eloquent + binding (`where`, `whereBetween`) tanpa
     * `whereRaw`/konkatenasi input, sehingga parameter filter tidak pernah
     * menjadi bagian dari SQL.
     *
     * @return list<array{
     *     id: int|null,
     *     tanggal: string,
     *     labelTanggal: string,
     *     hari: string,
     *     status: string,
     *     statusLabel: string,
     *     shift: string|null,
     *     jamMasuk: string|null,
     *     jamKeluar: string|null,
     *     menitTerlambat: int,
     *     penggantian: array<string, mixed>|null
     * }>
     */
    public function __invoke(Pegawai $pegawai, int $bulan, int $tahun): array
    {
        $zonaWaktu = (string) config('presensi.zona_waktu', 'Asia/Jakarta');
        $awalBulan = CarbonImmutable::create($tahun, $bulan, 1, 0, 0, 0, $zonaWaktu)->startOfMonth();
        $akhirBulan = $awalBulan->endOfMonth();
        $sekarang = CarbonImmutable::now($zonaWaktu);
        $akhirPemeriksaan = $akhirBulan->lessThan($sekarang->startOfDay())
            ? $akhirBulan
            : $sekarang->startOfDay();

        $presensi = Presensi::query()
            ->with(['jamKerja', 'pengajuan.cuti', 'penggantianKeterlambatan'])
            ->where('id_pegawai', $pegawai->id)
            ->whereBetween('tgl_presensi', [$awalBulan->toDateString(), $akhirBulan->toDateString()])
            ->orderByDesc('tgl_presensi')
            ->orderByDesc('id')
            ->get();

        $histori = $presensi
            ->map(function (Presensi $presensi): array {
                $tanggal = Carbon::parse((string) $presensi->tgl_presensi);

                return [
                    'id' => $presensi->id,
                    'tanggal' => (string) $presensi->tgl_presensi,
                    'labelTanggal' => $tanggal->locale('id')->translatedFormat('d M Y'),
                    'hari' => $tanggal->locale('id')->translatedFormat('l'),
                    'status' => $presensi->status,
                    'statusLabel' => $presensi->labelStatus(),
                    'shift' => $presensi->jamKerja?->nama,
                    'jamMasuk' => $this->formatJam($presensi->jam_masuk),
                    'jamKeluar' => $this->formatJam($presensi->jam_keluar),
                    'menitTerlambat' => ($this->hitungMenitTerlambat)($presensi),
                    'penggantian' => ($this->hitungPenggantian)($presensi),
                ];
            })
            ->keyBy('tanggal');

        $jadwalPerHari = KonfigurasiJamKerja::query()
            ->with('jamKerja:id,nama')
            ->where('id_pegawai', $pegawai->id)
            ->get()
            ->keyBy('hari');

        $hariLibur = $awalBulan->greaterThan($akhirPemeriksaan)
            ? []
            : array_fill_keys(HariLibur::dalamRentang($awalBulan, $akhirPemeriksaan), true);

        for ($tanggal = $awalBulan; $tanggal->lessThanOrEqualTo($akhirPemeriksaan); $tanggal = $tanggal->addDay()) {
            $key = $tanggal->toDateString();

            if ($histori->has($key) || isset($hariLibur[$key])) {
                continue;
            }

            $namaHari = KonfigurasiJamKerja::HARI[$tanggal->dayOfWeekIso - 1];
            $jadwal = $jadwalPerHari->get($namaHari);

            if ($jadwal === null) {
                continue;
            }

            $status = $key === $sekarang->toDateString() ? 'belum' : 'tidak_hadir';
            $shiftEfektif = ($this->tentukanShift)($pegawai, $tanggal);
            $namaShift = $shiftEfektif instanceof JamKerja
                ? $shiftEfektif->nama
                : $jadwal->jamKerja?->nama;

            $histori->put($key, [
                'id' => null,
                'tanggal' => $key,
                'labelTanggal' => $tanggal->locale('id')->translatedFormat('d M Y'),
                'hari' => $tanggal->locale('id')->translatedFormat('l'),
                'status' => $status,
                'statusLabel' => $status === 'belum' ? 'Belum absen' : 'Tidak melakukan absensi',
                'shift' => $namaShift,
                'jamMasuk' => null,
                'jamKeluar' => null,
                'menitTerlambat' => 0,
                'penggantian' => null,
            ]);
        }

        return $histori
            ->sortByDesc('tanggal')
            ->values()
            ->all();
    }

    private function formatJam(?string $jam): ?string
    {
        return $jam === null || $jam === '' ? null : Carbon::parse($jam)->format('H:i');
    }
}
