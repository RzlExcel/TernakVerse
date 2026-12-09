<?php

namespace App\Http\Middleware;

use App\Models\Role;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserRole
{
    /**
     * Handle an incoming request.
     * Mengatur otorisasi RBAC (Role-Based Access Control):
     * - Role 'staff' / 'stakeholder': Hanya memiliki izin membaca data (Read-Only: GET / HEAD / OPTIONS).
     * - Role 'admin' / 'admin_dinas': Admin operasional dinas teknis.
     * - Role 'superadmin': Akses penuh tanpa batas.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$allowedRoles): Response
    {
        if ((bool) config('portal.hide_legacy_paths', false) && $this->isLegacyHiddenRoute($request)) {
            abort(Response::HTTP_NOT_FOUND);
        }

        // 1. Resolve pengguna aktif (Auth Session, Bearer Token, atau X-User-Id Header hanya di environment testing)
        $user = null;
        try {
            $user = $request->user();
        } catch (\Throwable $e) {
            $user = null;
        }

        if (! $user && $request->hasSession() && $request->session()->has('authenticated_user_id')) {
            try {
                $sessionUserId = (int) $request->session()->get('authenticated_user_id');
                if ($sessionUserId > 0) {
                    $user = User::where('id', $sessionUserId)->where('aktif', true)->first();
                }
            } catch (\Throwable $e) {
                $user = null;
            }

            if (! $user) {
                $request->session()->forget([
                    'authenticated_user_id',
                    'authenticated_role',
                    'authenticated_email',
                    'authenticated_name',
                ]);
            }
        }

        if (! $user && app()->environment('testing')) {
            $headerUserId = $request->header('X-User-Id');
            $headerRole = $request->header('X-User-Role') ?? $request->query('role');

            if ($headerUserId) {
                try {
                    $user = User::find($headerUserId);
                } catch (\Throwable $e) {
                    $user = null;
                }
            } elseif ($headerRole) {
                try {
                    $user = User::where('role', strtolower((string) $headerRole))
                        ->where('aktif', true)
                        ->first();
                } catch (\Throwable $e) {
                    $user = null;
                }

                if (! $user) {
                    $roleSlug = strtolower((string) $headerRole);
                    if (! in_array($roleSlug, ['superadmin', 'admin_dinas', 'admin', 'staff', 'stakeholder'], true)) {
                        $roleSlug = 'staff';
                    }
                    $isAdminType = in_array($roleSlug, ['admin', 'superadmin', 'admin_dinas'], true);
                    $fallbackName = match ($roleSlug) {
                        'superadmin' => 'Super Administrator',
                        'admin', 'admin_dinas' => 'Admin Dinas (Testing)',
                        default => 'Petugas Dinas (Testing)',
                    };
                    $user = new User([
                        'id' => $isAdminType ? 1 : 2,
                        'nama' => $fallbackName,
                        'name' => $fallbackName,
                        'email' => $roleSlug.'@banyumaskab.go.id',
                        'role' => $roleSlug,
                        'aktif' => true,
                    ]);
                }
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

            if ($request->expectsJson() || (! $this->isBrowserPortalRoute($request) && $request->is('internal/*', 'admin/*', 'peta/*', 'analitik/*', 'laporan/*'))) {
                return response()->json([
                    'status' => 'error',
                    'error_code' => 'ACCOUNT_INACTIVE',
                    'message' => 'Akun Anda dinonaktifkan. Hubungi Super Admin.',
                ], Response::HTTP_FORBIDDEN);
            }

            abort(Response::HTTP_FORBIDDEN, 'Akun Anda dinonaktifkan. Hubungi Super Admin.');
        }

        if ($user) {
            auth()->setUser($user);
            $request->setUserResolver(fn () => $user);
        }

        // Jika pengguna tidak terautentikasi
        if (! $user) {
            // Untuk web request (SPA shell routes atau browser biasa tanpa ekspektasi JSON), alihkan ke login
            if (! $request->expectsJson() && $this->isBrowserPortalRoute($request)) {
                return $this->loginRedirectResponse();
            }

            if ($request->expectsJson() || $request->is('internal/*', 'admin/*', 'peta/*', 'analitik/*', 'laporan/*')) {
                return response()->json([
                    'status' => 'error',
                    'error_code' => 'UNAUTHENTICATED',
                    'message' => 'Sesi autentikasi tidak ditemukan. Silakan masuk terlebih dahulu.',
                ], Response::HTTP_UNAUTHORIZED);
            }

            return $this->loginRedirectResponse();
        }

        $role = strtolower((string) ($user->role ?? ''));

        // 2. Jika aturan peran spesifik ditentukan pada rute
        if (! empty($allowedRoles)) {
            // Normalisasi daftar role yang diizinkan (mendukung pemisah koma seperti 'stakeholder,admin')
            $flatAllowed = [];
            foreach ($allowedRoles as $item) {
                foreach (explode(',', (string) $item) as $part) {
                    $trimmed = strtolower(trim($part));
                    if ($trimmed !== '') {
                        $flatAllowed[] = $trimmed;
                    }
                }
            }

            // Aturan hierarki otorisasi RBAC:
            // - 'superadmin' tetap strictly 'superadmin' jika hanya superadmin yang ditentukan.
            // - 'admin' / 'admin_dinas' mencakup ['superadmin', 'admin', 'admin_dinas'].
            // - 'staff' / 'stakeholder' mencakup ['staff', 'stakeholder'] (+ admin jika admin juga ditentukan).
            $allowed = [];
            foreach ($flatAllowed as $item) {
                if ($item === 'superadmin') {
                    $allowed[] = 'superadmin';
                } elseif (in_array($item, ['admin', 'admin_dinas'], true)) {
                    $allowed = array_merge($allowed, ['superadmin', 'admin', 'admin_dinas']);
                } elseif (in_array($item, ['staff', 'stakeholder'], true)) {
                    $allowed = array_merge($allowed, ['staff', 'stakeholder']);
                } else {
                    $allowed[] = $item;
                }
            }
            $allowed = array_values(array_unique($allowed));
            $isSuperAdminOnly = $allowed === ['superadmin'];
            $isAuthorized = in_array($role, $allowed, true)
                || (! $isSuperAdminOnly && $this->isActiveCustomRole($role));

            if (! $isAuthorized) {
                if (! $request->expectsJson() && $this->isBrowserPortalRoute($request)) {
                    abort(403, "Akses Ditolak: Peran '{$role}' tidak memiliki izin untuk mengakses rute ini.");
                }

                if ($request->expectsJson() || $request->is('internal/*', 'admin/*', 'peta/*', 'analitik/*', 'laporan/*')) {
                    return response()->json([
                        'status' => 'error',
                        'error_code' => 'RBAC_FORBIDDEN',
                        'message' => "Akses Ditolak: Peran pengguna '{$role}' tidak memiliki izin untuk mengakses rute ini.",
                    ], Response::HTTP_FORBIDDEN);
                }

                abort(403, "Akses Ditolak: Peran '{$role}' tidak memiliki izin untuk mengakses rute ini.");
            }
        }

        // 3. Kebijakan Read-Only Mutlak untuk Role 'staff' / 'stakeholder'
        if (in_array($role, ['staff', 'stakeholder'], true)) {
            $safeMethods = ['GET', 'HEAD', 'OPTIONS'];
            if (! in_array($request->method(), $safeMethods, true)) {
                return response()->json([
                    'status' => 'error',
                    'error_code' => 'RBAC_READ_ONLY',
                    'message' => 'Akses Ditolak: Akun Staff / Pemangku Kepentingan hanya memiliki hak akses Read-Only. Tindakan penambahan, pengubahan, atau penghapusan data hanya dapat dilakukan oleh Administrator.',
                ], Response::HTTP_FORBIDDEN);
            }
        }

        return $next($request);
    }

    /**
     * Check whether the given role slug matches an active custom RBAC role (excluding built-in and public roles).
     */
    private function isActiveCustomRole(string $role): bool
    {
        $builtInRoles = ['superadmin', 'admin', 'admin_dinas', 'staff', 'stakeholder', 'publik'];
        if ($role === '' || in_array($role, $builtInRoles, true)) {
            return false;
        }

        try {
            if (! Schema::hasTable('roles')) {
                return false;
            }

            return Role::query()
                ->whereRaw('LOWER(slug) = ?', [$role])
                ->where('is_active', true)
                ->exists();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Determine whether the request targets a legacy portal path hidden in stealth mode.
     */
    private function isLegacyHiddenRoute(Request $request): bool
    {
        return $request->is(
            'internal/dinas',
            'dinas/dashboard',
            'internal/admin',
            'internal/admin/uat',
            'admin/panel',
            'admin/audit-logs'
        );
    }

    /**
     * Determine whether the request targets an interactive browser HTML portal route.
     */
    private function isBrowserPortalRoute(Request $request): bool
    {
        $opaquePrefix = trim((string) config('portal.opaque_prefix', 'p/tv-8f4a2c'), '/');
        if ($opaquePrefix === '') {
            $opaquePrefix = 'p/tv-8f4a2c';
        }

        return $request->is(
            'internal/admin',
            'internal/admin/uat',
            'internal/dinas',
            'dinas/dashboard',
            'admin/panel',
            'admin/audit-logs',
            $opaquePrefix,
            $opaquePrefix.'/peta',
            $opaquePrefix.'/eksekutif',
            $opaquePrefix.'/ruang',
            $opaquePrefix.'/evaluasi',
            $opaquePrefix.'/audit',
            $opaquePrefix.'/*'
        );
    }

    /**
     * Build the login redirect response respecting stealth/legacy hiding configuration.
     */
    private function loginRedirectResponse(): Response
    {
        $opaquePrefix = trim((string) config('portal.opaque_prefix', 'p/tv-8f4a2c'), '/');
        if ($opaquePrefix === '') {
            $opaquePrefix = 'p/tv-8f4a2c';
        }

        if ((bool) config('portal.hide_legacy_paths', false)) {
            return redirect('/'.$opaquePrefix);
        }

        return redirect()->route('internal.login');
    }
}
