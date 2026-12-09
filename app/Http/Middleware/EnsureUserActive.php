<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserActive
{
    /**
     * Ensure authenticated users remain active (`aktif === true`).
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            $isActive = array_key_exists('aktif', $user->getAttributes())
                ? (bool) $user->aktif
                : (bool) ($user->fresh()?->aktif ?? true);

            if (! $isActive) {
                try {
                    Auth::guard('web')->logout();
                } catch (\Throwable) {
                    // Non-session guards do not support logout()
                }

                if ($request->hasSession()) {
                    $request->session()->forget([
                        'authenticated_user_id',
                        'authenticated_role',
                        'authenticated_email',
                        'authenticated_name',
                    ]);
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }

                if ($request->expectsJson()) {
                    return response()->json([
                        'status' => 'error',
                        'error_code' => 'ACCOUNT_INACTIVE',
                        'message' => 'Akun Anda dinonaktifkan. Hubungi Super Admin.',
                    ], Response::HTTP_FORBIDDEN);
                }

                $opaquePrefix = trim((string) config('portal.opaque_prefix', 'p/tv-8f4a2c'), '/');
                $loginUrl = (bool) config('portal.hide_legacy_paths', false)
                    ? '/'.($opaquePrefix !== '' ? $opaquePrefix : 'p/tv-8f4a2c')
                    : route('internal.login');

                return redirect($loginUrl)->withErrors([
                    'email' => 'Akun Anda dinonaktifkan. Hubungi Super Admin.',
                ]);
            }
        }

        return $next($request);
    }
}
