<?php

namespace App\Actions\Pegawai;

use App\Actions\Keamanan\CabutSesiPenggunaAction;
use App\Actions\Wfh\TugaskanKelompokWfhMassalAction;
use App\Models\Pegawai;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class UpdatePegawaiAction
{
    public function __construct(
        private readonly CabutSesiPenggunaAction $cabutSesi,
        private readonly TugaskanKelompokWfhMassalAction $tugaskanKelompok,
    ) {}

    /**
     * Perbarui pegawai, sinkronkan nama/email user, dan ganti foto bila diunggah.
     * Password tidak pernah disentuh oleh update biasa.
     *
     * @param  array{nip: string, email: string, nama: string, jabatan: string, tmt?: string|null, kelompok?: list<string>|null, aktif?: bool|int|string|null, id_dept: int, no_hp: string, foto?: UploadedFile|null}  $data
     */
    public function __invoke(Pegawai $pegawai, array $data): Pegawai
    {
        $fotoLama = $pegawai->foto;
        $fotoBaru = $data['foto'] ?? null;
        $email = $data['email'];
        $kelompok = array_key_exists('kelompok', $data) ? (array) $data['kelompok'] : null;
        unset($data['foto'], $data['email'], $data['kelompok']);

        $fotoPath = null;

        if ($fotoBaru instanceof UploadedFile) {
            $fotoPath = $fotoBaru->store('foto-pegawai', 'public');

            if (is_string($fotoPath)) {
                $data['foto'] = $fotoPath;
            }
        }

        DB::transaction(function () use ($pegawai, $data, $email): void {
            $pegawai->update($data);

            $user = $pegawai->user;

            if ($user !== null && ($user->nama !== $pegawai->nama || $user->email !== $email)) {
                $user->update([
                    'nama' => $pegawai->nama,
                    'email' => $email,
                ]);
            }
        });

        if (is_string($fotoPath) && $fotoLama !== null) {
            Storage::disk('public')->delete($fotoLama);
        }

        if ($kelompok !== null) {
            ($this->tugaskanKelompok)([$pegawai->id], $kelompok);
        }

        /*
         * Menonaktifkan pegawai langsung mengeluarkan sesi yang masih aktif,
         * bukan hanya mencegah login berikutnya.
         */
        if (! $pegawai->aktif && $pegawai->user !== null) {
            ($this->cabutSesi)($pegawai->user);
        }

        return $pegawai->refresh();
    }
}
