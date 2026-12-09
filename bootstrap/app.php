<?php

use App\Http\Middleware\CheckIpAccessAndMaintenance;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeadersMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Rute Portal WebGIS Publik (ternak.banyumaskab.go.id)
            // Catatan: CheckIpAccessAndMaintenance sudah terpasang pada grup middleware 'api'
            Route::prefix('api/v1/public')
                ->middleware('api')
                ->name('public.')
                ->group(__DIR__.'/../routes/public.php');

            // Rute Portal Internal Petugas Dinas & Admin (internal-ternak.banyumaskab.go.id)
            Route::prefix('api/v1/internal')
                ->middleware(['web', CheckIpAccessAndMaintenance::class])
                ->name('internal.')
                ->group(__DIR__.'/../routes/internal.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $trustedProxies = (function_exists('app') && app()->bound('config'))
            ? config('app.trusted_proxies', env('TRUSTED_PROXIES'))
            : (file_exists($cachedConfig = dirname(__DIR__).'/bootstrap/cache/config.php')
                ? ((require $cachedConfig)['app']['trusted_proxies'] ?? env('TRUSTED_PROXIES'))
                : env('TRUSTED_PROXIES'));

        if (is_string($trustedProxies)) {
            $trustedProxies = trim($trustedProxies);

            if ($trustedProxies === '') {
                $trustedProxies = null;
            } elseif ($trustedProxies !== '*' && $trustedProxies !== '**') {
                $trustedProxies = array_values(array_filter(
                    array_map('trim', explode(',', $trustedProxies)),
                    static fn (string $ip): bool => $ip !== ''
                ));
            }
        }

        if (is_string($trustedProxies) || (is_array($trustedProxies) && $trustedProxies !== [])) {
            $middleware->trustProxies(at: $trustedProxies);
        }

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->append(SecurityHeadersMiddleware::class);

        $middleware->web(append: [
            CheckIpAccessAndMaintenance::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
        ]);

        $middleware->api(append: [
            CheckIpAccessAndMaintenance::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
