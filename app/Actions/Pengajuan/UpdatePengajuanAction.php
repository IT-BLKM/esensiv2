<?php

namespace App\Actions\Pengajuan;

use App\Models\Cuti;
use App\Models\Pengajuan;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class UpdatePengajuanAction
{
    /**
     * Ubah pengajuan hanya setelah policy memeriksa kepemilikan.
     * Field owner/status/approval sengaja tidak masuk $data.
     *
     * @param  array{tanggal_mulai: string, tanggal_berakhir: string, jenis: string, keterangan: string, mode_dl?: string|null, id_cuti?: int|null, rawat_inap?: bool|string|null, lampiran?: UploadedFile|string|null}  $data
     */
    public function __invoke(User $user, Pengajuan $pengajuan, array $data): Pengajuan
    {
        Gate::forUser($user)->authorize('update', $pengajuan);

        // Selalu set ulang agar pengajuan yang beralih dari C05 tidak
        // menyisakan penanda rawat inap lama.
        $data['rawat_inap'] = $this->rawatInap($data);

        // Lampiran hanya boleh datang sebagai upload; path dari klien tidak
        // pernah dipercaya (bisa menunjuk file milik pengajuan lain).
        $lampiranBaru = $data['lampiran'] ?? null;
        unset($data['lampiran']);

        return DB::transaction(function () use ($pengajuan, $data, $lampiranBaru): Pengajuan {
            $terkunci = Pengajuan::query()
                ->whereKey($pengajuan->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Policy bisa basi bila approve/cancel berjalan bersamaan.
            if ($terkunci->status !== 'pending' || $terkunci->id_pengajuan_induk !== null) {
                throw ValidationException::withMessages([
                    'pengajuan' => 'Pengajuan yang sudah diputuskan tidak dapat diubah.',
                ]);
            }

            $lampiranLama = $terkunci->lampiran;
            $pathBaru = null;

            if ($lampiranBaru instanceof UploadedFile) {
                $pathBaru = $lampiranBaru->store('lampiran-pengajuan', 'local');

                if (! is_string($pathBaru)) {
                    throw new RuntimeException('Lampiran pengajuan gagal disimpan.');
                }

                $data['lampiran'] = $pathBaru;
            }

            try {
                $terkunci->update($data);
            } catch (Throwable $exception) {
                if ($pathBaru !== null) {
                    Storage::disk('local')->delete($pathBaru);
                }

                throw $exception;
            }

            if ($pathBaru !== null && is_string($lampiranLama) && $lampiranLama !== '') {
                Storage::disk('local')->delete($lampiranLama);
            }

            return $terkunci->refresh();
        });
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
