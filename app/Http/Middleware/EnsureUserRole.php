<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserRole
{
    /**
     * Handle an incoming request.
     * Mengatur otorisasi RBAC (Role-Based Access Control):
     * - Role 'stakeholder': Hanya memiliki izin membaca data (Read-Only: GET / HEAD).
     * - Role 'admin': Memiliki izin penuh (Full CRUD).
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$allowedRoles): Response
    {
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
                    if (! in_array($roleSlug, ['superadmin', 'admin_dinas', 'admin', 'stakeholder'], true)) {
                        $roleSlug = 'stakeholder';
                    }
                    $isAdminType = in_array($roleSlug, ['admin', 'superadmin', 'admin_dinas'], true);
                    $user = new User([
                        'id' => $isAdminType ? 1 : 2,
                        'nama' => $isAdminType ? 'Super Administrator' : 'drh. Sulistyo (Petugas Dinas)',
                        'name' => $isAdminType ? 'Super Administrator' : 'drh. Sulistyo (Petugas Dinas)',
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

            if ($request->expectsJson() || (! $request->is('internal/admin', 'internal/dinas', 'admin/panel', 'admin/audit-logs') && $request->is('internal/*', 'admin/*', 'peta/*', 'analitik/*', 'laporan/*'))) {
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
            if (! $request->expectsJson() && $request->is('internal/admin', 'internal/dinas', 'admin/panel', 'admin/audit-logs')) {
                return redirect()->route('internal.login');
            }

            if ($request->expectsJson() || $request->is('internal/*', 'admin/*', 'peta/*', 'analitik/*', 'laporan/*')) {
                return response()->json([
                    'status' => 'error',
                    'error_code' => 'UNAUTHENTICATED',
                    'message' => 'Sesi autentikasi tidak ditemukan. Silakan masuk terlebih dahulu.',
                ], Response::HTTP_UNAUTHORIZED);
            }

            return redirect()->route('internal.login');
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
            // - Mendukung superadmin, admin_dinas, admin, dan stakeholder.
            // - Jika rute menentukan 'superadmin,admin', izinkan 'superadmin' dan 'admin'.
            // - Jika rute menentukan 'stakeholder,admin', izinkan 'superadmin', 'admin_dinas', 'admin', dan 'stakeholder'.
            $hasStakeholder = in_array('stakeholder', $flatAllowed, true);
            $hasAdmin = in_array('admin', $flatAllowed, true);
            $hasSuperadmin = in_array('superadmin', $flatAllowed, true);
            $hasAdminDinas = in_array('admin_dinas', $flatAllowed, true);

            if ($hasStakeholder && ($hasAdmin || $hasSuperadmin || $hasAdminDinas)) {
                $allowed = ['superadmin', 'admin_dinas', 'admin', 'stakeholder'];
            } elseif ($hasAdmin) {
                $allowed = array_values(array_unique(array_merge($flatAllowed, ['superadmin', 'admin'])));
            } else {
                $allowed = array_values(array_unique($flatAllowed));
            }

            if (! in_array($role, $allowed, true)) {
                if (! $request->expectsJson() && $request->is('internal/admin', 'internal/dinas', 'admin/panel', 'admin/audit-logs')) {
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

        // 3. Kebijakan Read-Only Mutlak untuk Role 'stakeholder'
        if ($role === 'stakeholder') {
            $safeMethods = ['GET', 'HEAD', 'OPTIONS'];
            if (! in_array($request->method(), $safeMethods, true)) {
                return response()->json([
                    'status' => 'error',
                    'error_code' => 'RBAC_READ_ONLY',
                    'message' => 'Akses Ditolak: Akun Pimpinan Dinas (Stakeholder) hanya memiliki hak akses Read-Only. Tindakan penambahan, pengubahan, atau penghapusan data hanya dapat dilakukan oleh Administrator Geospasial.',
                ], Response::HTTP_FORBIDDEN);
            }
        }

        return $next($request);
    }
}
