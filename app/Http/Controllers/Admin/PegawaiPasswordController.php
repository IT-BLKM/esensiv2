<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Keamanan\CabutSesiPenggunaAction;
use App\Actions\Pegawai\BuatPasswordAwalAction;
use App\Http\Controllers\Controller;
use App\Models\PasswordResetLog;
use App\Models\Pegawai;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;

class PegawaiPasswordController extends Controller
{
    public function edit(Pegawai $pegawai): View
    {
        $this->authorize('resetPassword', $pegawai->user);

        return view('admin.pegawai.password.edit', ['pegawai' => $pegawai]);
    }

    public function update(
        Request $request,
        Pegawai $pegawai,
        BuatPasswordAwalAction $buatPasswordAwal,
        CabutSesiPenggunaAction $cabutSesi,
    ): RedirectResponse {
        $this->authorize('resetPassword', $pegawai->user);

        /** @var User $admin */
        $admin = $request->user('web');

        $target = $pegawai->user;

        if (! $target instanceof User) {
            abort(404);
        }

        $passwordBaru = $buatPasswordAwal();

        $target->update(['password' => $passwordBaru]);
        ($cabutSesi)($target);

        PasswordResetLog::create([
            'admin_id' => $admin->id,
            'id_pegawai' => $pegawai->id,
        ]);

        /*
         * Password plaintext hanya dikirim sekali dan disimpan terenkripsi
         * di flash session; halaman tujuan mendekripsinya saat ditampilkan.
         */
        return redirect()->route('admin.pegawai.password.edit', $pegawai)
            ->with('status', "Password {$pegawai->nama} berhasil direset.")
            ->with('passwordSekali', Crypt::encryptString($passwordBaru));
    }
}
