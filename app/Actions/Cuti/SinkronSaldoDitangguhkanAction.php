<?php

namespace App\Actions\Cuti;

use App\Actions\Pengajuan\DaftarHariKerjaAction;
use App\Models\Cuti;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\SaldoCuti;
use Carbon\CarbonImmutable;

/**
 * Sinkronkan saldo ditangguhkan dan rollover sebuah tahun setelah ada
 * pengajuan C01 yang ditangguhkan atau dikembalikan (#176).
 *
 * Dua pekerjaan dalam satu pintu supaya angka tidak pernah menyimpang:
 * 1. Baris `saldo_cuti` berflag `ditangguhkan` untuk tahun asal dihitung
 *    ulang dari seluruh pengajuan C01 berstatus ditangguhkan yang hari
 *    kerjanya jatuh pada tahun itu (bukan akumulasi yang bisa salah saat
 *    penangguhan dibatalkan). Pengajuan yang melewati pergantian tahun
 *    dipecah: hari Desember tetap di tahun asal, hari Januari di tahun
 *    berikutnya.
 * 2. Bila baris rollover tahun asal sudah terlanjur dibuat (misalnya cron
 *    1 Januari sudah jalan), hitung ulang `min(sisa kuota, maks_bawa)`.
 *    Hanya baris turunan sistem (`sumber = rollover`) yang dibetulkan;
 *    isian admin/ETL tidak pernah ditimpa.
 */
class SinkronSaldoDitangguhkanAction
{
    public function __construct(
        private readonly DaftarHariKerjaAction $daftarHariKerja,
        private readonly HitungSisaTahunanAction $hitungSisaTahunan,
    ) {}

    public function __invoke(Pegawai $pegawai, Cuti $cuti, int $tahun): void
    {
        $jumlah = $this->hitungHariDitangguhkan($pegawai, $cuti, $tahun);

        $baris = SaldoCuti::query()
            ->where('id_pegawai', $pegawai->id)
            ->where('id_cuti', $cuti->id)
            ->where('tahun_sumber', $tahun)
            ->where('ditangguhkan', true)
            ->lockForUpdate()
            ->first();

        if ($jumlah > 0) {
            if ($baris === null) {
                SaldoCuti::query()->create([
                    'id_pegawai' => $pegawai->id,
                    'id_cuti' => $cuti->id,
                    'tahun_sumber' => $tahun,
                    'saldo' => $jumlah,
                    'ditangguhkan' => true,
                    'sumber' => SaldoCuti::SUMBER_DITANGGUHKAN,
                ]);
            } else {
                $baris->update([
                    'saldo' => $jumlah,
                    'sumber' => SaldoCuti::SUMBER_DITANGGUHKAN,
                ]);
            }
        } elseif ($baris !== null) {
            $baris->delete();
        }

        $this->betulkanRollover($pegawai, $cuti, $tahun);
    }

    /**
     * Total hari kerja pengajuan C01 yang sedang ditangguhkan dan jatuh pada
     * tahun tersebut.
     */
    private function hitungHariDitangguhkan(Pegawai $pegawai, Cuti $cuti, int $tahun): int
    {
        $daftar = Pengajuan::query()
            ->where('id_pegawai', $pegawai->id)
            ->where('id_cuti', $cuti->id)
            ->where('jenis', 'cuti')
            ->where('status', 'ditangguhkan')
            ->where('tanggal_mulai', '<=', "{$tahun}-12-31")
            ->where('tanggal_berakhir', '>=', "{$tahun}-01-01")
            ->get();

        $awalTahun = CarbonImmutable::create($tahun, 1, 1)->startOfDay();
        $akhirTahun = CarbonImmutable::create($tahun, 12, 31)->startOfDay();
        $jumlah = 0;

        foreach ($daftar as $pengajuan) {
            $mulai = CarbonImmutable::parse((string) $pengajuan->tanggal_mulai)->startOfDay();
            $selesai = CarbonImmutable::parse((string) $pengajuan->tanggal_berakhir)->startOfDay();

            $mulai = $mulai->greaterThan($awalTahun) ? $mulai : $awalTahun;
            $selesai = $selesai->lessThan($akhirTahun) ? $selesai : $akhirTahun;

            if ($selesai->lessThan($mulai)) {
                continue;
            }

            $jumlah += count(($this->daftarHariKerja)($pegawai, $mulai, $selesai));
        }

        return $jumlah;
    }

    /**
     * Baris rollover hanya dibetulkan bila sudah ada dan memang dibuat
     * sistem; bila belum, rollover tahun depan akan menghitung sendiri
     * dengan sisa yang sudah benar.
     */
    private function betulkanRollover(Pegawai $pegawai, Cuti $cuti, int $tahun): void
    {
        $rollover = SaldoCuti::query()
            ->where('id_pegawai', $pegawai->id)
            ->where('id_cuti', $cuti->id)
            ->where('tahun_sumber', $tahun)
            ->where('ditangguhkan', false)
            ->lockForUpdate()
            ->first();

        if ($rollover === null || $rollover->sumber !== SaldoCuti::SUMBER_ROLLOVER) {
            return;
        }

        $hasil = ($this->hitungSisaTahunan)($pegawai, $cuti, $tahun);
        $sisa = max(0, (int) $hasil['sisaKuota']);
        $nilai = min($sisa, max(0, (int) $cuti->maks_bawa));

        if ($nilai > 0) {
            $rollover->update(['saldo' => $nilai]);
        } else {
            $rollover->delete();
        }
    }
}
