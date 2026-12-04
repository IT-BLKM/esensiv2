<?php

namespace App\Actions\Pengajuan;

use App\Models\Cuti;
use App\Models\Pegawai;
use App\Models\Pengajuan;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Buat pengajuan baru milik user yang sedang login.
 *
 * Pegawai, status awal, dan jejak approval tidak dipercaya dari klien: semua
 * ditentukan di server supaya tidak ada IDOR atau pengajuan langsung approved.
 */
class CreatePengajuanAction
{
    /**
     * @param  array{id_pegawai?: int|string|null, id_cuti?: int|string|null, tanggal_mulai: string, tanggal_berakhir: string, jenis: string, keterangan: string, mode_dl?: string|null, alasan_haji?: bool|string|null, rawat_inap?: bool|string|null, lampiran?: UploadedFile|null}  $data
     */
    public function __invoke(User $user, array $data, ?Pegawai $pegawai = null): Pengajuan
    {
        Gate::authorize('create', Pengajuan::class);

        $pegawai ??= $user->pegawai;

        if ($pegawai === null) {
            throw new AuthorizationException('Akun ini belum tertaut ke data pegawai.');
        }

        // Pegawai lain hanya boleh menjadi subjek bila aktornya admin.
        if ($user->role !== 'admin' && $pegawai->id !== $user->pegawai?->id) {
            throw new AuthorizationException('Tidak boleh membuat pengajuan untuk pegawai lain.');
        }

        // Penanda haji hanya dipakai untuk validasi kelayakan C04, bukan kolom DB.
        // id_pegawai hanya penentu subjek dari form admin, bukan kolom pengajuan.
        unset($data['alasan_haji'], $data['id_pegawai']);

        // Rawat inap hanya bermakna untuk Cuti Sakit (C05).
        $data['rawat_inap'] = $this->rawatInap($data);

        $lampiran = $data['lampiran'] ?? null;
        unset($data['lampiran']);

        $path = null;

        if ($lampiran instanceof UploadedFile) {
            $path = $lampiran->store('lampiran-pengajuan', 'local');

            if (! is_string($path)) {
                throw new RuntimeException('Lampiran pengajuan gagal disimpan.');
            }
        }

        try {
            return DB::transaction(fn (): Pengajuan => Pengajuan::query()->create(array_merge($data, [
                'id_pegawai' => $pegawai->id,
                'status' => 'pending',
                'lampiran' => $path,
            ])));
        } catch (Throwable $exception) {
            if ($path !== null) {
                Storage::disk('local')->delete($path);
            }

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function rawatInap(array $data): bool
    {
        if (($data['jenis'] ?? null) !== 'cuti'
            || ! is_numeric($data['id_cuti'] ?? null)
            || ! (bool) ($data['rawat_inap'] ?? false)) {
            return false;
        }

        return Cuti::query()->whereKey($data['id_cuti'])->value('kode') === Cuti::KODE_SAKIT;
    }
}
