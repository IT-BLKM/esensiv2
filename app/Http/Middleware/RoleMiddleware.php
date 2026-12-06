<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    /**
     * Handle an incoming request.
     *
     * Menerima satu atau beberapa role dipisah koma, mis. `role:admin,ketua`
     * (#177): route panel persetujuan dibuka untuk admin dan ketua, sedangkan
     * route master data tetap `role:admin` saja.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user('web');

        if ($user === null) {
            return redirect()->to(Route::has('login') ? route('login') : '/login');
        }

        if (! in_array($user->role, $roles, true)) {
            return redirect()->to($this->dashboardPathFor($user->role))
                ->with('warning', 'Halaman ini hanya untuk akun '.implode(' atau ', $roles).'.');
        }

        return $next($request);
    }

    private function dashboardPathFor(string $role): string
    {
        return in_array($role, ['admin', 'ketua'], true) ? '/admin/dashboard' : '/dashboard';
    }
}
