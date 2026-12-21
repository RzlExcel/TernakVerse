<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\SystemGovernanceService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckIpAccessAndMaintenance
{
    public function __construct(
        protected SystemGovernanceService $governanceService
    ) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $clientIp = (string) ($request->ip() ?? '127.0.0.1');

        // Resolusi Super Admin terlebih dahulu agar Super Admin tidak pernah terkunci oleh aturan firewall IP maupun maintenance
        $user = $request->user();
        if (! $user && $request->hasSession() && $request->session()->has('authenticated_user_id')) {
            try {
                $user = User::query()
                    ->whereKey($request->session()->get('authenticated_user_id'))
                    ->where('aktif', true)
                    ->first();
            } catch (\Throwable) {
                $user = null;
            }
        }

        $isSuperAdmin = $user && $user->aktif !== false && (
            $user->role === 'superadmin' ||
            (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin())
        );

        // 1. Periksa kebijakan firewall akses IP (Super Admin selalu diizinkan melewati blokir IP)
        if (! $isSuperAdmin && ! $this->governanceService->isIpAllowed($clientIp)) {
            if ($request->expectsJson() || $request->is('admin/*', 'internal/*', 'api/*')) {
                return response()->json([
                    'status' => 'error',
                    'error_code' => 'IP_ACCESS_DENIED',
                    'message' => "Akses ditolak: Alamat IP ({$clientIp}) tidak diizinkan oleh kebijakan firewall sistem.",
                ], Response::HTTP_FORBIDDEN);
            }

            abort(Response::HTTP_FORBIDDEN, "Akses ditolak: Alamat IP ({$clientIp}) tidak diizinkan.");
        }

        $opaquePrefix = trim((string) config('portal.opaque_prefix', 'p/tv-8f4a2c'), '/');
        if ($opaquePrefix === '') {
            $opaquePrefix = 'p/tv-8f4a2c';
        }
        $staffSubdomain = trim((string) config('portal.staff_subdomain', ''));

        // 2. Periksa status mode pemeliharaan (Maintenance Mode)
        if ($this->governanceService->isMaintenanceActive()) {
            $isStaffSubdomainRoot = $staffSubdomain !== ''
                && strcasecmp($request->getHost(), $staffSubdomain) === 0
                && $request->path() === '/';

            // Rute bypass pemeliharaan (Super Admin, autentikasi darurat, opaque/subdomain/2FA/passkeys, dan state toggle)
            $isBypass = $isStaffSubdomainRoot || $request->is(
                'up',
                'login',
                'logout',
                'csrf-token',
                'internal/login',
                'internal/logout',
                $opaquePrefix,
                $opaquePrefix.'/auth',
                $opaquePrefix.'/keluar',
                'two-factor-challenge',
                'passkeys/*',
                'admin/api/governance/state',
                'admin/api/governance/maintenance'
            );

            if (! $isSuperAdmin && ! $isBypass) {
                $message = (string) $this->governanceService->get(
                    'maintenance.message',
                    'Sistem TernakVerse sedang dalam masa pemeliharaan terencana. Silakan coba beberapa saat lagi.'
                );
                $scheduledEnd = $this->governanceService->get('maintenance.scheduled_end', null);

                $isApi = $request->is('api/*', 'admin/api/*') || ($request->expectsJson() && ! $request->header('X-Inertia'));

                if ($isApi) {
                    return response()->json([
                        'status' => 'maintenance',
                        'error_code' => 'SYSTEM_MAINTENANCE',
                        'message' => $message,
                        'scheduled_end' => $scheduledEnd,
                    ], Response::HTTP_SERVICE_UNAVAILABLE);
                }

                if ($request->header('X-Inertia')) {
                    return response('', 409)->header('X-Inertia-Location', $request->fullUrl());
                }

                return response()->view('errors.503', [
                    'message' => $message,
                    'scheduledEnd' => $scheduledEnd,
                ], Response::HTTP_SERVICE_UNAVAILABLE);
            }
        }

        // 3 & 4. Kebijakan batas waktu sesi dan wajib 2FA hanya berlaku untuk pengguna terautentikasi
        if (Auth::check() || $user instanceof User) {
            $configuredLifetime = $this->governanceService->get('security.session_lifetime_minutes')
                ?? $this->governanceService->get('security.session_timeout_minutes');
            $timeoutMinutes = (is_numeric($configuredLifetime) && (int) $configuredLifetime >= 5)
                ? (int) $configuredLifetime
                : max(5, (int) config('session.lifetime', 120));
            config(['session.lifetime' => $timeoutMinutes]);

            $twoFactorRequired = (bool) (
                $this->governanceService->get('security.two_factor_required')
                ?? $this->governanceService->get('security.force_2fa', false)
            );
            config(['security.two_factor_required' => $twoFactorRequired]);

            if ($request->hasSession()) {
                $isSessionTimeoutExempt = $request->is(
                    'up',
                    'login',
                    'logout',
                    'csrf-token',
                    'internal/login',
                    'internal/logout',
                    $opaquePrefix,
                    $opaquePrefix.'/auth',
                    $opaquePrefix.'/keluar'
                );

                if (! $isSessionTimeoutExempt) {
                    $lastActivity = $request->session()->get('tv_last_activity_at');
                    if ($lastActivity !== null && (time() - (int) $lastActivity) > ($timeoutMinutes * 60)) {
                        try {
                            Auth::guard('web')->logout();
                        } catch (\Throwable) {
                            // Non-session guards do not support logout()
                        }

                        $request->session()->forget([
                            'authenticated_user_id',
                            'authenticated_role',
                            'authenticated_email',
                            'authenticated_name',
                            'tv_last_activity_at',
                        ]);
                        $request->session()->invalidate();
                        $request->session()->regenerateToken();

                        if ($request->is('api/*', 'admin/api/*') || ($request->expectsJson() && ! $request->header('X-Inertia'))) {
                            return response()->json([
                                'status' => 'error',
                                'error_code' => 'SESSION_IDLE_TIMEOUT',
                                'message' => 'Sesi Anda telah berakhir karena tidak ada aktivitas. Silakan masuk kembali.',
                            ], Response::HTTP_UNAUTHORIZED);
                        }

                        $loginUrl = (bool) config('portal.hide_legacy_paths', false)
                            ? '/'.$opaquePrefix
                            : route('internal.login');

                        return redirect($loginUrl)->withErrors([
                            'email' => 'Sesi Anda telah berakhir karena tidak ada aktivitas. Silakan masuk kembali.',
                        ]);
                    }

                    $request->session()->put('tv_last_activity_at', time());
                }
            }

            if ($user instanceof User && $twoFactorRequired) {
                $hasConfirmed2fa = method_exists($user, 'hasEnabledTwoFactorAuthentication')
                    ? $user->hasEnabledTwoFactorAuthentication()
                    : ! empty($user->two_factor_confirmed_at);
                $isInternalRoute = $request->is(
                    'internal/*',
                    'admin/*',
                    $opaquePrefix.'/*',
                    'dinas/*',
                    'api/v1/internal/*'
                );
                $is2faExempt = $request->is(
                    'settings/*',
                    'user/*',
                    'logout',
                    'internal/logout',
                    $opaquePrefix,
                    $opaquePrefix.'/auth',
                    $opaquePrefix.'/keluar',
                    'csrf-token',
                    'up'
                );
                $isSuperAdminRecovery = $isSuperAdmin && $request->is(
                    'admin/api/governance/security-policies',
                    'admin/api/governance/state'
                );

                if (! $hasConfirmed2fa && $isInternalRoute && ! $is2faExempt && ! $isSuperAdminRecovery) {
                    if ($request->is('api/*', 'admin/api/*') || ($request->expectsJson() && ! $request->header('X-Inertia'))) {
                        return response()->json([
                            'status' => 'error',
                            'error_code' => 'TWO_FACTOR_REQUIRED',
                            'message' => 'Kebijakan keamanan mewajibkan aktivasi autentikasi dua faktor (2FA) sebelum mengakses portal internal.',
                            'redirect_url' => '/settings/security',
                        ], Response::HTTP_FORBIDDEN);
                    }

                    return redirect('/settings/security')->with(
                        'error',
                        'Kebijakan keamanan mewajibkan aktivasi autentikasi dua faktor (2FA) sebelum mengakses portal internal.'
                    );
                }
            }
        }

        return $next($request);
    }
}
