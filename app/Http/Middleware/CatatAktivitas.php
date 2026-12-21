<?php

namespace App\Http\Middleware;

use App\Actions\Log\DeteksiPerangkatAction;
use App\Actions\Log\MasukanAmanAction;
use App\Actions\Log\RingkasAktivitasAction;
use App\Models\LogAktivitas;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Mencatat setiap aktivitas pengguna ke tabel `log_aktivitas`.
 *
 * Yang dicatat: akun pelaku, modul/aksi, waktu (UTC di database, ditampilkan
 * WIB), alamat IP, perangkat/peramban, status HTTP, dan data masukan yang
 * sudah dibersihkan (password/berkas tidak pernah disimpan).
 *
 * Permintaan tamu yang bukan percobaan login tidak dicatat supaya halaman
 * login dan redirect ke login tidak membanjiri log.
 */
class CatatAktivitas
{
    public function __construct(
        private readonly RingkasAktivitasAction $ringkas,
        private readonly DeteksiPerangkatAction $deteksi,
        private readonly MasukanAmanAction $masukanAman,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $penggunaSebelum = $request->user();
        $response = $next($request);

        $this->catat($request, $penggunaSebelum, $response->getStatusCode());

        return $response;
    }

    private function catat(Request $request, ?Authenticatable $penggunaSebelum, int $status): void
    {
        if ($this->dilewati($request)) {
            return;
        }

        $pengguna = $request->user() ?? $penggunaSebelum;

        if ($pengguna === null && ! $request->routeIs('login.store')) {
            return;
        }

        try {
            $akun = $pengguna instanceof User ? $pengguna : null;
            $rute = $request->route()?->getName();
            $ringkasan = ($this->ringkas)(
                $rute,
                $request->method(),
                $request->path(),
                $pengguna !== null,
            );
            $perangkat = ($this->deteksi)($request->userAgent());
            $masukan = in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)
                ? null
                : ($this->masukanAman)($request->all());

            LogAktivitas::query()->create([
                'id_user' => $akun?->id,
                'nama_akun' => $akun?->nama,
                'role_akun' => $akun?->role,
                'modul' => $ringkasan['modul'],
                'aksi' => $ringkasan['aksi'],
                'deskripsi' => $ringkasan['deskripsi'],
                'metode' => $request->method(),
                'rute' => $rute,
                'url' => Str::limit($request->fullUrl(), 2000, ''),
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent() === null
                    ? null
                    : Str::limit($request->userAgent(), 1000, ''),
                'perangkat' => $perangkat['perangkat'],
                'sistem_operasi' => $perangkat['sistem_operasi'],
                'peramban' => $perangkat['peramban'],
                'status_http' => $status,
                'properti' => $masukan === [] ? null : $masukan,
            ]);
        } catch (Throwable $e) {
            /*
             * Log tidak boleh menggagalkan permintaan pengguna. Kegagalan
             * pencatatan tetap masuk ke log aplikasi (storage/logs).
             */
            Log::warning('Gagal mencatat log aktivitas.', ['pesan' => $e->getMessage()]);
        }
    }

    private function dilewati(Request $request): bool
    {
        return $request->is(
            'build/*',
            'images/*',
            'favicon*',
            'site.webmanifest',
            'robots.txt',
            'up',
        );
    }
}
