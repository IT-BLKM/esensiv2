<?php

namespace App\Policies;

use App\Models\Pengajuan;
use App\Models\User;

/**
 * Otorisasi data pengajuan.
 *
 * Admin mengelola semua pengajuan. Ketua (#177) berhak melihat dan
 * memutuskan semua pengajuan asalkan tertaut ke data pegawai, tetapi tidak
 * ikut alur kelola (buat, batalkan persetujuan, penangguhan). Pegawai
 * hanya boleh melihat, mengubah, dan menghapus pengajuan yang
 * id_pegawai-nya tertaut ke user tersebut.
 */
class PengajuanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === 'admin' || $user->pegawai !== null;
    }

    public function view(User $user, Pengajuan $pengajuan): bool
    {
        return $this->adminAtauKetuaTertaut($user) || $user->pegawai?->id === $pengajuan->id_pegawai;
    }

    public function create(User $user): bool
    {
        return $user->role === 'admin' || $user->pegawai !== null;
    }

    public function update(User $user, Pengajuan $pengajuan): bool
    {
        // Yang sudah diputuskan tidak boleh diedit (approve/cancel lewat alur
        // khusus), dan potongan C01 anak C03 tidak boleh diubah sendiri.
        return $pengajuan->status === 'pending'
            && $pengajuan->id_pengajuan_induk === null
            && $this->milikAtauAdmin($user, $pengajuan->id_pegawai);
    }

    public function delete(User $user, Pengajuan $pengajuan): bool
    {
        // Pengajuan yang sudah diputuskan tidak boleh dihapus; approved harus
        // dibatalkan lewat alur cancel approval, bukan delete.
        return $pengajuan->status === 'pending'
            && $this->milikAtauAdmin($user, $pengajuan->id_pegawai);
    }

    /**
     * Approve/reject untuk admin dan ketua yang tertaut ke pegawai (#177).
     * Dipakai action keputusan (#39), terpisah dari update biasa agar
     * pegawai tidak bisa memutuskan sendiri.
     */
    public function decide(User $user, Pengajuan $pengajuan): bool
    {
        // Pemisahan tugas: pemilik pengajuan tidak boleh menyetujui/menolak
        // pengajuannya sendiri, termasuk bila ia admin atau ketua.
        if ($user->pegawai !== null && $user->pegawai->id === $pengajuan->id_pegawai) {
            return false;
        }

        return $this->adminAtauKetuaTertaut($user);
    }

    /**
     * Batalkan persetujuan hanya admin (#177): ketua hanya diberi hak
     * setujui/tolak, bukan membongkar keputusan yang sudah diambil.
     */
    public function batalkan(User $user, Pengajuan $pengajuan): bool
    {
        return $user->role === 'admin';
    }

    /**
     * Penangguhan dan pengembalian penangguhan Cuti Tahunan hanya admin
     * (#176), terpisah dari keputusan approve/reject agar ketua tidak
     * ikut mengubah saldo (#177).
     */
    public function tangguhkan(User $user, Pengajuan $pengajuan): bool
    {
        return $user->role === 'admin';
    }

    private function milikAtauAdmin(User $user, int $idPegawai): bool
    {
        return $user->role === 'admin' || $user->pegawai?->id === $idPegawai;
    }

    /**
     * Admin selalu; ketua hanya bila tertaut ke data pegawai — syarat
     * wajib role ketua (#177).
     */
    private function adminAtauKetuaTertaut(User $user): bool
    {
        return $user->role === 'admin'
            || ($user->role === 'ketua' && $user->pegawai !== null);
    }
}
