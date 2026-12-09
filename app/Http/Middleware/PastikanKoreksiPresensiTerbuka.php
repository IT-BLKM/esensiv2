<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gerbang kedua area koreksi presensi: setelah lolos role admin, admin wajib
 * membuka dengan password akunnya sendiri. Kunci disimpan di session dengan
 * masa berlaku terbatas.
 */
class PastikanKoreksiPresensiTerbuka
{
    public const SESSION_KEY = 'presensi_koreksi_sampai';

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $sampai = (int) $request->session()->get(self::SESSION_KEY, 0);

        if ($sampai < now()->getTimestamp()) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('admin.presensi-koreksi.unlock')
                ->with('warning', 'Area koreksi presensi terkunci. Masukkan password akun admin untuk membukanya.');
        }

        return $next($request);
    }
}
