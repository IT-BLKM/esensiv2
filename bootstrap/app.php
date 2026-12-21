<?php

use App\Http\Middleware\CatatAktivitas;
use App\Http\Middleware\PastikanKoreksiPresensiTerbuka;
use App\Http\Middleware\RoleMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'koreksi-presensi' => PastikanKoreksiPresensiTerbuka::class,
        ]);

        /*
         * Jejak aktivitas semua pengguna. Dijalankan paling akhir di grup web
         * supaya route dan sesi sudah tersedia saat log ditulis.
         */
        $middleware->web(append: [
            CatatAktivitas::class,
        ]);

        // #18 belum tentu ter-merge; pakai route('login') bila sudah tersedia.
        $middleware->redirectGuestsTo(fn () => Route::has('login') ? route('login') : '/login');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
