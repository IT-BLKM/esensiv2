<?php

namespace App\Actions\Cuti;

use App\Models\Cuti;
use App\Models\Pegawai;
use Carbon\Carbon;
use Carbon\CarbonImmutable;

/**
 * Satu pintu aturan sisa cuti PNS per pegawai, per jenis, per tahun.
 *
 * - C01 Cuti Tahunan: kuota tahunan + tabungan Y-1/Y-2 (FIFO), lihat
 *   HitungSisaTahunanAction. Hari yang ditangguhkan admin (#176) ikut
 *   mengurangi sisa tahun berjalan dan dibawa penuh ke tahun depan.
 * - C02 Cuti Bersalin: memakai kuota sendiri; bila diambil, kuota C01 tahun
 *   itu hangus.
 * - C03 Cuti Alasan Penting: berdiri sendiri, tidak mengurangi jenis lain.
 *   Batasnya berlaku per pengajuan (#174): satu pengajuan memakai paling
 *   banyak `maks_hari` hari C03 dan kelebihannya memotong C01, sehingga
 *   `totalTersedia` selalu `maks_hari` berapa pun pemakaian tahun berjalan.
 * - C04 Cuti Besar: mensyaratkan masa kerja minimal 5 tahun sejak TMT,
 *   dihitung terhadap tanggal mulai pengajuan (#175). TMT wajib terisi;
 *   pegawai dengan TMT kosong tidak dapat mengajukan C04.
 * - C05 Cuti Sakit: tanpa kuota tahunan, sehingga tidak mengurangi C01.
 *
 * Hasilnya dipakai form pengajuan (#36) dan panel approve (#39).
 */
class HitungSisaCutiAction
{
    public function __construct(
        private readonly HitungPemakaianCutiAction $hitungPemakaian,
        private readonly HitungSisaTahunanAction $hitungSisaTahunan,
        private readonly RolloverSaldoCutiAction $rollover,
    ) {}

    /**
     * @param  CarbonImmutable|null  $tanggalMulai  Tanggal mulai pengajuan; pembanding
     *                                              syarat masa kerja C04 (#175). Bila
     *                                              kosong dipakai hari ini, misalnya untuk
     *                                              pratinjau sisa kuota di form.
     * @return array{
     *     kode: string,
     *     nama: string,
     *     tahun: int,
     *     kuota: int|null,
     *     maksHari: int|null,
     *     terpakai: int,
     *     sisaKuota: int|null,
     *     tabungan: list<array{tahun_sumber: int, saldo: int, terpakai: int, sisa: int, ditangguhkan: bool}>,
     *     ditangguhkan: int,
     *     totalTersedia: int|null,
     *     maksBawaTahunDepan: int,
     *     kuotaHangus: bool,
     *     memenuhiSyarat: bool,
     *     alasanTidakMemenuhi: string|null
     * }
     */
    public function __invoke(Pegawai $pegawai, Cuti $cuti, int $tahun, ?CarbonImmutable $tanggalMulai = null): array
    {
        if ($cuti->kode === Cuti::KODE_TAHUNAN) {
            /*
             * Jaring pengaman bila cron 1 Januari tidak jalan. Hanya untuk
             * tahun berjalan; query tahun lama tidak boleh membuat tabungan
             * baru secara retroaktif.
             */
            if ($tahun === $this->tahunSekarang()) {
                ($this->rollover)($pegawai, $cuti, $tahun);
            }

            return ($this->hitungSisaTahunan)($pegawai, $cuti, $tahun);
        }

        $terpakai = ($this->hitungPemakaian)($pegawai, $cuti, $tahun);
        $kuota = $cuti->kuota === null ? null : max(0, (int) $cuti->kuota);
        $maksHari = $cuti->maks_hari === null ? null : max(0, (int) $cuti->maks_hari);

        if ($cuti->kode === Cuti::KODE_ALASAN_PENTING) {
            return [
                'kode' => $cuti->kode,
                'nama' => $cuti->nama,
                'tahun' => $tahun,
                'kuota' => null,
                'maksHari' => $maksHari,
                'terpakai' => $terpakai,
                'sisaKuota' => null,
                'tabungan' => [],
                // Batas per pengajuan, bukan sisa tahunan (#174).
                'totalTersedia' => $maksHari,
                'ditangguhkan' => 0,
                'maksBawaTahunDepan' => 0,
                'kuotaHangus' => false,
                'memenuhiSyarat' => true,
                'alasanTidakMemenuhi' => null,
            ];
        }

        $sisaKuota = $kuota === null ? null : max(0, $kuota - $terpakai);
        $memenuhiSyarat = true;
        $alasanTidakMemenuhi = null;

        if ($cuti->kode === Cuti::KODE_BESAR) {
            $syaratMasaKerja = $this->syaratMasaKerja($pegawai, $tanggalMulai);

            $memenuhiSyarat = $syaratMasaKerja['memenuhi'];
            $alasanTidakMemenuhi = $syaratMasaKerja['alasan'];
        }

        $totalTersedia = $memenuhiSyarat
            ? ($sisaKuota ?? ($maksHari === null ? null : max(0, $maksHari - $terpakai)))
            : 0;

        return [
            'kode' => $cuti->kode,
            'nama' => $cuti->nama,
            'tahun' => $tahun,
            'kuota' => $kuota,
            'maksHari' => $maksHari,
            'terpakai' => $terpakai,
            'sisaKuota' => $sisaKuota,
            'tabungan' => [],
            'ditangguhkan' => 0,
            'totalTersedia' => $totalTersedia,
            'maksBawaTahunDepan' => 0,
            'kuotaHangus' => false,
            'memenuhiSyarat' => $memenuhiSyarat,
            'alasanTidakMemenuhi' => $alasanTidakMemenuhi,
        ];
    }

    /**
     * Syarat masa kerja Cuti Besar (#175): TMT wajib terisi dan sudah berjalan
     * minimal 5 tahun pada tanggal mulai pengajuan. Bila belum, pesan
     * menyebut TMT pegawai beserta tanggal mulai diajukan.
     *
     * @return array{memenuhi: bool, alasan: string|null}
     */
    private function syaratMasaKerja(Pegawai $pegawai, ?CarbonImmutable $tanggalMulai): array
    {
        $tmt = $this->tmtPegawai($pegawai);

        if ($tmt === null) {
            return [
                'memenuhi' => false,
                'alasan' => 'Cuti Besar mensyaratkan masa kerja minimal 5 tahun, tetapi TMT pegawai '
                    .'belum diisi. Isi TMT pada data pegawai sebelum mengajukan Cuti Besar.',
            ];
        }

        $acuan = ($tanggalMulai ?? $this->hariIni())->toDateString();
        $eligible = $tmt->addYears(5)->toDateString();

        // Bandingkan tanggal murni (Y-m-d) supaya zona waktu tidak mengubah hasil.
        if ($acuan < $eligible) {
            return [
                'memenuhi' => false,
                'alasan' => 'Cuti Besar mensyaratkan masa kerja minimal 5 tahun. TMT pegawai '
                    .$tmt->format('d/m/Y').', sehingga baru dapat diajukan mulai '
                    .CarbonImmutable::parse($eligible)->format('d/m/Y').'.',
            ];
        }

        return ['memenuhi' => true, 'alasan' => null];
    }

    /**
     * TMT sebagai CarbonImmutable; null bila belum diisi.
     */
    private function tmtPegawai(Pegawai $pegawai): ?CarbonImmutable
    {
        $tmt = $pegawai->getAttribute('tmt');

        return $tmt instanceof Carbon
            ? CarbonImmutable::parse($tmt->toDateString())
            : null;
    }

    private function hariIni(): CarbonImmutable
    {
        return CarbonImmutable::now((string) config('presensi.zona_waktu', 'Asia/Jakarta'))->startOfDay();
    }

    private function tahunSekarang(): int
    {
        return CarbonImmutable::now((string) config('presensi.zona_waktu', 'Asia/Jakarta'))->year;
    }
}
