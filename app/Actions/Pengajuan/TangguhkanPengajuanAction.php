<?php

namespace App\Actions\Pengajuan;

use App\Actions\Cuti\SinkronSaldoDitangguhkanAction;
use App\Models\Cuti;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\Presensi;
use App\Models\TukinPeriode;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Tangguhkan pengajuan Cuti Tahunan yang sudah disetujui (issue #176).
 *
 * Satu transaksi: kunci baris, hapus presensi yang lahir dari pengajuan,
 * ubah status ke `ditangguhkan`, lalu sinkronkan saldo. Hari yang
 * ditangguhkan tidak hangus: tercatat pada `saldo_cuti` berflag
 * `ditangguhkan` sehingga dibawa penuh ke tahun depan tanpa batas
 * `maks_bawa`, dan sisa kuota + rollover tahun berjalan ikut dikurangi
 * supaya tidak terhitung dobel.
 *
 * Hanya pengajuan C01 induk (bukan potongan C03), berstatus approved, dan
 * belum melewati periode berjalan — penangguhan berlaku sebelum atau selama
 * periode cuti (#176).
 */
class TangguhkanPengajuanAction
{
    public function __construct(
        private readonly DaftarHariKerjaAction $daftarHariKerja,
        private readonly SinkronSaldoDitangguhkanAction $sinkronSaldo,
    ) {}

    /**
     * @return array{pengajuan: Pengajuan, jumlahPresensiDihapus: int, jumlahHari: int}
     */
    public function __invoke(User $admin, Pengajuan $pengajuan, string $alasan): array
    {
        Gate::forUser($admin)->authorize('tangguhkan', $pengajuan);

        if (trim($alasan) === '') {
            throw ValidationException::withMessages([
                'alasan' => 'Alasan penangguhan wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($pengajuan, $alasan): array {
            $terkunci = Pengajuan::query()
                ->whereKey($pengajuan->id)
                ->lockForUpdate()
                ->firstOrFail();

            $terkunci->loadMissing(['pegawai', 'cuti']);

            if ($terkunci->status !== 'approved') {
                throw ValidationException::withMessages([
                    'pengajuan' => 'Hanya pengajuan yang sudah disetujui yang dapat ditangguhkan.',
                ]);
            }

            if ($terkunci->id_pengajuan_induk !== null) {
                throw ValidationException::withMessages([
                    'pengajuan' => 'Pengajuan ini bagian dari pemotongan Cuti Tahunan pada pengajuan C03. '
                        .'Tidak dapat ditangguhkan sendirian.',
                ]);
            }

            $pegawai = $terkunci->pegawai;
            $cuti = $terkunci->cuti;

            if ($pegawai === null || $cuti === null || $cuti->kode !== Cuti::KODE_TAHUNAN) {
                throw ValidationException::withMessages([
                    'pengajuan' => 'Hanya pengajuan Cuti Tahunan (C01) yang dapat ditangguhkan.',
                ]);
            }

            $mulai = CarbonImmutable::parse((string) $terkunci->tanggal_mulai)->startOfDay();
            $selesai = CarbonImmutable::parse((string) $terkunci->tanggal_berakhir)->startOfDay();
            $hariIni = CarbonImmutable::now((string) config('presensi.zona_waktu', 'Asia/Jakarta'))
                ->startOfDay();

            Pegawai::query()->whereKey($pegawai->id)->lockForUpdate()->first();
            TukinPeriode::kunciRentang($mulai, $selesai);

            if (TukinPeriode::adaTerkunciDalamRentang($mulai, $selesai)) {
                throw ValidationException::withMessages([
                    'pengajuan' => 'Tidak bisa ditangguhkan: periode TUKIN pada rentang ini sudah dikunci.',
                ]);
            }

            if ($selesai->lt($hariIni)) {
                throw ValidationException::withMessages([
                    'pengajuan' => 'Tidak bisa ditangguhkan: periode cuti sudah berlalu. '
                        .'Penangguhan hanya berlaku sebelum atau selama periode berjalan.',
                ]);
            }

            $jumlahPresensi = Presensi::query()
                ->where('id_pengajuan', $terkunci->id)
                ->delete();

            $jumlahHari = count(($this->daftarHariKerja)($pegawai, $mulai, $selesai));

            $terkunci->update([
                'status' => 'ditangguhkan',
                'ditangguhkan_pada' => CarbonImmutable::now((string) config('presensi.zona_waktu', 'Asia/Jakarta'))
                    ->toDateTimeString(),
                'alasan_tangguh' => trim($alasan),
            ]);

            for ($tahun = $mulai->year; $tahun <= $selesai->year; $tahun++) {
                ($this->sinkronSaldo)($pegawai, $cuti, $tahun);
            }

            return [
                'pengajuan' => $terkunci->refresh(),
                'jumlahPresensiDihapus' => $jumlahPresensi,
                'jumlahHari' => $jumlahHari,
            ];
        });
    }
}
