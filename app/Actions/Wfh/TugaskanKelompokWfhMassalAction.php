<?php

namespace App\Actions\Wfh;

use App\Models\Pegawai;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Tugaskan kelompok WFH untuk banyak pegawai sekaligus (#187).
 *
 * Keanggotaan disimpan ber-tanggal: baris lama ditutup kemarin, baris baru
 * mulai hari ini. Dengan begitu laporan tanggal lampau tetap memakai
 * kelompok yang berlaku saat itu.
 */
class TugaskanKelompokWfhMassalAction
{
    /**
     * @param  array<int, int|string>  $pegawaiIds
     * @param  list<string>  $kelompok  kode kelompok; kosong = lepaskan semua
     * @return int jumlah pegawai yang diproses
     */
    public function __invoke(array $pegawaiIds, array $kelompok): int
    {
        $zonaWaktu = (string) config('presensi.zona_waktu', 'Asia/Jakarta');
        $hariIni = CarbonImmutable::now($zonaWaktu)->toDateString();
        $kemarin = CarbonImmutable::parse($hariIni, $zonaWaktu)->subDay()->toDateString();
        $kelompok = array_values(array_unique($kelompok));

        return DB::transaction(function () use ($pegawaiIds, $kelompok, $hariIni, $kemarin): int {
            $jumlah = 0;

            foreach (Pegawai::query()->whereIn('id', $pegawaiIds)->get(['id']) as $pegawai) {
                // Tutup keanggotaan lama; penugasan yang dibuat hari ini dihapus
                // dulu supaya penugasan ulang di hari yang sama tidak bertumpuk.
                $pegawai->kelompokWfh()
                    ->whereNull('sampai')
                    ->where('mulai', '<', $hariIni)
                    ->update(['sampai' => $kemarin]);

                $pegawai->kelompokWfh()
                    ->whereNull('sampai')
                    ->where('mulai', '>=', $hariIni)
                    ->delete();

                foreach ($kelompok as $kode) {
                    $pegawai->kelompokWfh()->create([
                        'kelompok' => $kode,
                        'mulai' => $hariIni,
                        'sampai' => null,
                    ]);
                }

                $jumlah++;
            }

            return $jumlah;
        });
    }
}
