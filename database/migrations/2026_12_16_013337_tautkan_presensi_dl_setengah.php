<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Tautkan presensi lama ke pengajuan DL setengah yang sudah disetujui.
     *
     * Baris presensi yang dibuat sebelum DL disetujui tidak punya
     * `id_pengajuan`, sehingga keterlambatan dan PSW tetap dinilai. Penautan
     * ini sama dengan yang dilakukan ApprovePengajuanAction. Snapshot
     * penggantian keterlambatan ikut dihapus karena DL setengah tidak dinilai.
     */
    public function up(): void
    {
        $pengajuan = DB::table('pengajuan')
            ->where('jenis', 'dl')
            ->where('mode_dl', 'setengah')
            ->where('status', 'approved')
            ->orderBy('id')
            ->get(['id', 'id_pegawai', 'tanggal_mulai', 'tanggal_berakhir']);

        foreach ($pengajuan as $item) {
            $idPresensi = DB::table('presensi')
                ->where('id_pegawai', $item->id_pegawai)
                ->whereNull('id_pengajuan')
                ->where('status', 'hadir')
                ->whereBetween('tgl_presensi', [$item->tanggal_mulai, $item->tanggal_berakhir])
                ->pluck('id');

            if ($idPresensi->isEmpty()) {
                continue;
            }

            DB::table('presensi')
                ->whereIn('id', $idPresensi)
                ->update(['id_pengajuan' => $item->id, 'updated_at' => now()]);

            DB::table('penggantian_keterlambatan')
                ->whereIn('id_presensi', $idPresensi)
                ->delete();
        }
    }

    /**
     * Tidak dibalik: tautan hasil migrasi ini tidak bisa dibedakan dari
     * tautan normal yang dibuat aplikasi.
     */
    public function down(): void
    {
        //
    }
};
