<?php

namespace App\Actions\Presensi\Koreksi;

use App\Models\JamKerja;
use App\Models\Presensi;
use App\Models\PresensiKoreksiLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Tambah atau ubah satu baris presensi manual, sekaligus menulis audit log.
 *
 * Baris non-hadir tidak boleh membawa shift maupun jam (aturan skema), jadi
 * nilai itu dibersihkan di sini — bukan hanya di form.
 */
class SimpanPresensiKoreksiAction
{
    /**
     * @param  array<string, mixed>  $data  hasil validasi Store/UpdatePresensiKoreksiRequest
     */
    public function __invoke(User $admin, array $data, ?Presensi $presensi = null): Presensi
    {
        return DB::transaction(function () use ($admin, $data, $presensi): Presensi {
            $bersih = $this->bersihkan($data);
            $lama = $presensi?->only(PresensiKoreksiLog::KOLOM_AUDIT);

            if ($presensi === null) {
                $presensi = Presensi::query()->create($bersih);
                $aksi = PresensiKoreksiLog::AKSI_TAMBAH;
            } else {
                $presensi->update($bersih);
                $presensi->refresh();
                $aksi = PresensiKoreksiLog::AKSI_UBAH;
            }

            PresensiKoreksiLog::query()->create([
                'id_admin' => $admin->id,
                'admin_nama' => $admin->nama,
                'id_presensi' => $presensi->id,
                'aksi' => $aksi,
                'data_lama' => $lama,
                'data_baru' => $presensi->only(PresensiKoreksiLog::KOLOM_AUDIT),
            ]);

            return $presensi;
        });
    }

    /**
     * @param  array<string, mixed>  $data  hasil validasi Store/UpdatePresensiKoreksiRequest
     * @return array<string, mixed>
     */
    private function bersihkan(array $data): array
    {
        $hadir = $data['status'] === 'hadir';
        $idJamKerja = $data['id_jam_kerja'] ?? null;
        $idJamKerja = $hadir && $idJamKerja !== null && $idJamKerja !== '' ? (int) $idJamKerja : null;

        // Snapshot jam shift ikut disimpan agar koreksi manual tidak berubah
        // bila master shift diedit di kemudian hari.
        $shift = $idJamKerja === null ? null : JamKerja::query()->find($idJamKerja);

        $bersih = [
            'id_pegawai' => (int) $data['id_pegawai'],
            'id_jam_kerja' => $idJamKerja,
            'shift_jam_masuk' => $shift?->jam_masuk,
            'shift_jam_pulang' => $shift?->jam_pulang,
            'tgl_presensi' => $data['tgl_presensi'],
            'jam_masuk' => $hadir ? $this->jam($data['jam_masuk'] ?? null) : null,
            'jam_keluar' => $hadir ? $this->jam($data['jam_keluar'] ?? null) : null,
            'status' => $data['status'],
        ];

        // Baris hadir tidak boleh tertaut pengajuan; baris non-hadir yang
        // diubah statusnya tetap mempertahankan tautan lamanya.
        if ($hadir) {
            $bersih['id_pengajuan'] = null;
        }

        return $bersih;
    }

    private function jam(?string $jam): ?string
    {
        if ($jam === null || $jam === '') {
            return null;
        }

        return CarbonImmutable::parse($jam)->format('H:i:s');
    }
}
