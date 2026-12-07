<?php

namespace App\Actions\Pengajuan;

use App\Actions\Cuti\SinkronSaldoDitangguhkanAction;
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
 * Kembalikan pengajuan Cuti Tahunan yang sedang ditangguhkan ke status
 * approved (issue #176).
 *
 * Kebalikan penangguhan: cek dulu tidak ada presensi/pengajuan lain yang
 * menempati rentang (approve baru boleh membuat presensi), lalu buat ulang
 * baris presensi hari kerja dan sinkronkan saldo — baris ditangguhkan
 * berkurang atau hilang, dan rollover tahun asal dibetulkan bila sudah ada.
 */
class BatalkanTangguhanPengajuanAction
{
    public function __construct(
        private readonly DaftarHariKerjaAction $daftarHariKerja,
        private readonly SinkronSaldoDitangguhkanAction $sinkronSaldo,
    ) {}

    /**
     * @return array{pengajuan: Pengajuan, jumlahPresensi: int}
     */
    public function __invoke(User $admin, Pengajuan $pengajuan): array
    {
        Gate::forUser($admin)->authorize('tangguhkan', $pengajuan);

        return DB::transaction(function () use ($pengajuan): array {
            $terkunci = Pengajuan::query()
                ->whereKey($pengajuan->id)
                ->lockForUpdate()
                ->firstOrFail();

            $terkunci->loadMissing(['pegawai', 'cuti']);

            if ($terkunci->status !== 'ditangguhkan') {
                throw ValidationException::withMessages([
                    'pengajuan' => 'Hanya pengajuan yang sedang ditangguhkan yang dapat dikembalikan.',
                ]);
            }

            $pegawai = $terkunci->pegawai;
            $cuti = $terkunci->cuti;

            if ($pegawai === null || $cuti === null) {
                throw ValidationException::withMessages([
                    'pengajuan' => 'Data pegawai atau jenis cuti pada pengajuan ini tidak ditemukan.',
                ]);
            }

            $mulai = CarbonImmutable::parse((string) $terkunci->tanggal_mulai)->startOfDay();
            $selesai = CarbonImmutable::parse((string) $terkunci->tanggal_berakhir)->startOfDay();

            Pegawai::query()->whereKey($pegawai->id)->lockForUpdate()->first();
            TukinPeriode::kunciRentang($mulai, $selesai);

            if (TukinPeriode::adaTerkunciDalamRentang($mulai, $selesai)) {
                throw ValidationException::withMessages([
                    'pengajuan' => 'Tidak bisa dikembalikan: periode TUKIN pada rentang ini sudah dikunci.',
                ]);
            }

            $presensiBentrok = Presensi::query()
                ->where('id_pegawai', $terkunci->id_pegawai)
                ->whereBetween('tgl_presensi', [$mulai->toDateString(), $selesai->toDateString()])
                ->orderBy('tgl_presensi')
                ->first(['tgl_presensi', 'status']);

            if ($presensiBentrok !== null) {
                $tanggal = CarbonImmutable::parse((string) $presensiBentrok->tgl_presensi)->format('d/m/Y');
                $jenis = $presensiBentrok->status === 'hadir'
                    ? 'presensi hadir'
                    : "presensi {$presensiBentrok->status}";

                throw ValidationException::withMessages([
                    'pengajuan' => "Tidak bisa dikembalikan: sudah ada {$jenis} pada {$tanggal}. "
                        .'Perbaiki data presensi tersebut terlebih dahulu.',
                ]);
            }
            $pengajuanBentrok = Pengajuan::query()
                ->where('id_pegawai', $terkunci->id_pegawai)
                ->where('id', '!=', $terkunci->id)
                ->where('status', 'approved')
                ->where('tanggal_mulai', '<=', $selesai->toDateString())
                ->where('tanggal_berakhir', '>=', $mulai->toDateString())
                ->orderBy('tanggal_mulai')
                ->first(['tanggal_mulai', 'tanggal_berakhir']);

            if ($pengajuanBentrok !== null) {
                $dari = CarbonImmutable::parse((string) $pengajuanBentrok->tanggal_mulai)->format('d/m/Y');
                $sampai = CarbonImmutable::parse((string) $pengajuanBentrok->tanggal_berakhir)->format('d/m/Y');

                throw ValidationException::withMessages([
                    'pengajuan' => "Tidak bisa dikembalikan: rentang bertabrakan dengan pengajuan approved {$dari} – {$sampai}.",
                ]);
            }

            $hariKerja = ($this->daftarHariKerja)($terkunci->pegawai, $mulai, $selesai);

            foreach ($hariKerja as $hari) {
                Presensi::query()->create([
                    'id_pegawai' => $terkunci->id_pegawai,
                    'id_jam_kerja' => $hari['id_jam_kerja'],
                    'id_pengajuan' => $terkunci->id,
                    'tgl_presensi' => $hari['tanggal'],
                    'jam_masuk' => null,
                    'jam_keluar' => null,
                    'foto_masuk' => null,
                    'foto_keluar' => null,
                    'koordinat_masuk' => null,
                    'koordinat_keluar' => null,
                    'status' => $terkunci->jenis,
                ]);
            }

            $terkunci->update([
                'status' => 'approved',
                'ditangguhkan_pada' => null,
                'alasan_tangguh' => null,
            ]);

            for ($tahun = $mulai->year; $tahun <= $selesai->year; $tahun++) {
                ($this->sinkronSaldo)($pegawai, $cuti, $tahun);
            }

            return [
                'pengajuan' => $terkunci->refresh(),
                'jumlahPresensi' => count($hariKerja),
            ];
        });
    }
}
