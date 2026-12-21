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
 *
 * Mode menentukan arti pilihan kelompok:
 * - `tambah`: kelompok yang sudah aktif dipertahankan, kelompok baru ditambahkan.
 * - `ganti`: semua kelompok aktif diganti dengan pilihan baru.
 * - `lepas`: semua kelompok aktif dilepas; pilihan kelompok diabaikan.
 */
class TugaskanKelompokWfhMassalAction
{
    public const MODE_TAMBAH = 'tambah';

    public const MODE_GANTI = 'ganti';

    public const MODE_LEPAS = 'lepas';

    /**
     * @return list<string>
     */
    public static function mode(): array
    {
        return [self::MODE_TAMBAH, self::MODE_GANTI, self::MODE_LEPAS];
    }

    /**
     * @param  array<int, int|string>  $pegawaiIds
     * @param  list<string>  $kelompok  kode kelompok
     * @return int jumlah pegawai yang diproses
     */
    public function __invoke(array $pegawaiIds, array $kelompok, string $mode = self::MODE_GANTI): int
    {
        $zonaWaktu = (string) config('presensi.zona_waktu', 'Asia/Jakarta');
        $hariIni = CarbonImmutable::now($zonaWaktu)->toDateString();
        $kemarin = CarbonImmutable::parse($hariIni, $zonaWaktu)->subDay()->toDateString();
        $kelompok = array_values(array_unique($kelompok));

        return DB::transaction(function () use ($pegawaiIds, $kelompok, $mode, $hariIni, $kemarin): int {
            $jumlah = 0;

            foreach (Pegawai::query()->whereIn('id', $pegawaiIds)->get(['id']) as $pegawai) {
                // Kelompok yang berlaku hari ini, dipakai mode `tambah`.
                $aktif = $pegawai->kelompokWfh()
                    ->whereNull('sampai')
                    ->where('mulai', '<=', $hariIni)
                    ->orderBy('kelompok')
                    ->pluck('kelompok')
                    ->map(fn ($kode): string => (string) $kode)
                    ->values()
                    ->all();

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

                $tujuan = match ($mode) {
                    self::MODE_TAMBAH => array_values(array_unique([...$aktif, ...$kelompok])),
                    self::MODE_LEPAS => [],
                    default => $kelompok,
                };

                foreach ($tujuan as $kode) {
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
