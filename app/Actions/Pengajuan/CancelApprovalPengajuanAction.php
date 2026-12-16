<?php

namespace App\Actions\Pengajuan;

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
 * Batalkan persetujuan pengajuan (issue #40).
 *
 * Satu transaksi: kunci baris, hapus semua presensi yang lahir dari
 * pengajuan ini (`id_pengajuan`), lalu kembalikan status dan jejak approval
 * ke kondisi sebelum approve. Khusus DL setengah, presensi yang tertaut
 * hanya dilepas (bukan dihapus) karena baris itu milik pegawai sendiri.
 * Pengajuan C01 hasil pemotongan C03 (#174) ikut dihapus beserta presensinya
 * supaya pemakaian Cuti Tahunan kembali utuh; pengajuan potongan itu sendiri
 * tidak boleh dibatalkan sendirian.
 * `saldo_cuti` tidak disentuh karena konsumsi diturunkan dari baris presensi
 * + saldo.
 */
class CancelApprovalPengajuanAction
{
    /**
     * @return array{pengajuan: Pengajuan, jumlahPresensiDihapus: int, jumlahPresensiDilepas: int}
     */
    public function __invoke(User $admin, Pengajuan $pengajuan): array
    {
        // Khusus admin (#177): ketua hanya boleh setujui/tolak, tidak
        // membongkar keputusan yang sudah diambil.
        Gate::forUser($admin)->authorize('batalkan', $pengajuan);

        return DB::transaction(function () use ($pengajuan): array {
            $terkunci = Pengajuan::query()
                ->whereKey($pengajuan->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($terkunci->id_pengajuan_induk !== null) {
                throw ValidationException::withMessages([
                    'pengajuan' => 'Pengajuan ini bagian dari pemotongan Cuti Tahunan pada pengajuan C03. '
                        .'Batalkan persetujuan pengajuan C03 induknya terlebih dahulu.',
                ]);
            }

            if ($terkunci->status !== 'approved') {
                throw ValidationException::withMessages([
                    'pengajuan' => 'Hanya pengajuan yang sudah disetujui yang dapat dibatalkan.',
                ]);
            }

            $mulai = CarbonImmutable::parse((string) $terkunci->tanggal_mulai)->startOfDay();
            $selesai = CarbonImmutable::parse((string) $terkunci->tanggal_berakhir)->startOfDay();

            Pegawai::query()->whereKey($terkunci->id_pegawai)->lockForUpdate()->first();
            TukinPeriode::kunciRentang($mulai, $selesai);

            if (TukinPeriode::adaTerkunciDalamRentang($mulai, $selesai)) {
                throw ValidationException::withMessages([
                    'pengajuan' => 'Tidak bisa dibatalkan: periode TUKIN pada rentang ini sudah dikunci.',
                ]);
            }

            $dlSetengah = $terkunci->jenis === 'dl'
                && $terkunci->mode_dl === Pengajuan::MODE_DL_SETENGAH;

            $jumlahDilepas = 0;

            if ($dlSetengah) {
                /*
                 * DL setengah tidak membuat baris presensi sendiri; baris yang
                 * tertaut adalah presensi asli pegawai. Lepas tautannya saja
                 * supaya data absen, foto, dan koordinat tidak hilang.
                 */
                $jumlahDilepas = Presensi::query()
                    ->where('id_pengajuan', $terkunci->id)
                    ->update(['id_pengajuan' => null]);
                $jumlahPresensi = 0;
            } else {
                $jumlahPresensi = Presensi::query()
                    ->where('id_pengajuan', $terkunci->id)
                    ->delete();
            }

            // Pengajuan C01 hasil pemotongan C03 ikut dibatalkan (#174).
            foreach ($terkunci->anak as $pengajuanAnak) {
                $jumlahPresensi += Presensi::query()
                    ->where('id_pengajuan', $pengajuanAnak->id)
                    ->delete();

                $pengajuanAnak->delete();
            }

            $terkunci->update([
                'status' => 'pending',
                'disetujui_oleh' => null,
                'disetujui_pada' => null,
                'catatan' => null,
            ]);

            return [
                'pengajuan' => $terkunci->refresh(),
                'jumlahPresensiDihapus' => $jumlahPresensi,
                'jumlahPresensiDilepas' => $jumlahDilepas,
            ];
        });
    }
}
