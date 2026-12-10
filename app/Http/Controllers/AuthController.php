<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\Pegawai;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    /**
     * Hash tetap untuk menyetarakan waktu verifikasi saat identitas tidak
     * ditemukan. Bukan rahasia dan tidak pernah cocok dengan input pengguna.
     */
    private const DUMMY_HASH = '$argon2id$v=19$m=65536,t=4,p=1$bE9BU3cucGpTOGtLckl4ag$XY6yKTedaNfxZTI/YFcajziDe9x1itaqqyNPM+orf+g';

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $identitas = (string) $request->validated('identitas');
        $password = (string) $request->validated('password');
        $user = $this->cariPengguna($identitas);

        /*
         * Pegawai yang sudah dinonaktifkan tidak boleh login lagi. Tetap
         * jalankan verifikasi hash agar waktu respons tidak membocorkan
         * status akun, dan pesannya sama dengan kredensial salah.
         */
        if ($user !== null && $user->pegawai !== null && ! $user->pegawai->aktif) {
            Hash::check($password, (string) $user->password);
            $this->catatGagal($request, $identitas, 'pegawai nonaktif');

            throw ValidationException::withMessages([
                'identitas' => 'Email/NIP atau password salah.',
            ]);
        }

        if ($user === null) {
            /*
             * Selalu jalankan satu verifikasi hash: tanpa ini, NIP/email yang
             * tidak terdaftar dijawab lebih cepat daripada akun yang ada,
             * sehingga penyerang bisa menebak akun mana yang valid.
             */
            Hash::check($password, self::DUMMY_HASH);

            $this->catatGagal($request, $identitas);

            throw ValidationException::withMessages([
                'identitas' => 'Email/NIP atau password salah.',
            ]);
        }

        if (! Auth::guard('web')->attempt(['id' => $user->id, 'password' => $password], $request->boolean('remember'))) {
            $this->catatGagal($request, $identitas);

            throw ValidationException::withMessages([
                'identitas' => 'Email/NIP atau password salah.',
            ]);
        }

        $request->session()->regenerate();

        /** @var User $user */
        $user = Auth::guard('web')->user();

        if (config('hashing.rehash_on_login', true) && Hash::needsRehash($user->password)) {
            $user->forceFill([
                'password' => Hash::make($password),
            ])->save();

            Log::info('Password di-rehash ke Argon2id.', ['user_id' => $user->id]);
        }

        Log::info('Login berhasil.', [
            'user_id' => $user->id,
            'ip' => $request->ip(),
        ]);

        return redirect($this->redirectPathForRole($user->role));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * Cari akun dari email atau NIP tanpa membocorkan hasilnya ke pemanggil
     * (pemanggil selalu menjalankan verifikasi hash, baik akun ada atau tidak).
     */
    private function cariPengguna(string $identitas): ?User
    {
        if (filter_var($identitas, FILTER_VALIDATE_EMAIL)) {
            return User::query()->where('email', $identitas)->first();
        }

        $userId = Pegawai::query()->where('nip', $identitas)->value('user_id');

        return $userId === null ? null : User::query()->find($userId);
    }

    private function catatGagal(LoginRequest $request, string $identitas, ?string $alasan = null): void
    {
        Log::warning('Percobaan login gagal.', [
            'identitas' => $identitas,
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'alasan' => $alasan,
        ]);
    }

    private function redirectPathForRole(string $role): string
    {
        return in_array($role, ['admin', 'ketua'], true) ? '/admin/dashboard' : '/dashboard';
    }
}
