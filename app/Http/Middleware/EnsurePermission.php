<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\PermissionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    /**
     * Handle an incoming request by verifying at least one required permission slug.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user() ?? Auth::user();

        if (! $user && $request->hasSession() && $request->session()->has('authenticated_user_id')) {
            try {
                $sessionUserId = (int) $request->session()->get('authenticated_user_id');
                if ($sessionUserId > 0) {
                    $user = User::where('id', $sessionUserId)->where('aktif', true)->first();
                }
            } catch (\Throwable) {
                $user = null;
            }
        }

        if ($user && $user->aktif === false) {
            try {
                Auth::guard('web')->logout();
            } catch (\Throwable) {
                // Guard non-session tidak mendukung logout()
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

            if ($request->expectsJson() || (! $request->is('internal/admin', 'internal/dinas', 'admin/panel', 'admin/audit-logs') && $request->is('internal/*', 'admin/*', 'api/*', 'peta/*', 'analitik/*', 'laporan/*'))) {
                return response()->json([
                    'status' => 'error',
                    'error_code' => 'ACCOUNT_INACTIVE',
                    'message' => 'Akun Anda dinonaktifkan. Hubungi Super Admin.',
                ], Response::HTTP_FORBIDDEN);
            }

            abort(Response::HTTP_FORBIDDEN, 'Akun Anda dinonaktifkan. Hubungi Super Admin.');
        }

        if (! $user) {
            if (! $request->expectsJson() && $request->is('internal/admin', 'internal/dinas', 'admin/panel', 'admin/audit-logs')) {
                return redirect()->route('internal.login');
            }

            if ($request->expectsJson() || $request->is('internal/*', 'admin/*', 'api/*', 'peta/*', 'analitik/*', 'laporan/*')) {
                return response()->json([
                    'status' => 'error',
                    'error_code' => 'UNAUTHENTICATED',
                    'message' => 'Sesi autentikasi tidak ditemukan. Silakan masuk terlebih dahulu.',
                ], Response::HTTP_UNAUTHORIZED);
            }

            return redirect()->route('internal.login');
        }

        $flatPermissions = [];
        foreach ($permissions as $item) {
            foreach (explode(',', (string) $item) as $part) {
                $trimmed = trim($part);
                if ($trimmed !== '') {
                    $flatPermissions[] = $trimmed;
                }
            }
        }

        if (empty($flatPermissions)) {
            return $next($request);
        }

        $permissionService = app(PermissionService::class);
        foreach ($flatPermissions as $perm) {
            if ($permissionService->hasPermission($user, $perm)) {
                return $next($request);
            }
        }

        $list = implode(', ', $flatPermissions);
        $message = "Akses Ditolak: Anda tidak memiliki izin ({$list}) untuk tindakan ini.";

        if (! $request->expectsJson() && $request->is('internal/admin', 'internal/dinas', 'admin/panel', 'admin/audit-logs')) {
            abort(Response::HTTP_FORBIDDEN, $message);
        }

        if ($request->expectsJson() || $request->is('internal/*', 'admin/*', 'api/*', 'peta/*', 'analitik/*', 'laporan/*')) {
            return response()->json([
                'status' => 'error',
                'error_code' => 'PERMISSION_DENIED',
                'message' => $message,
            ], Response::HTTP_FORBIDDEN);
        }

        abort(Response::HTTP_FORBIDDEN, $message);
    }
}
