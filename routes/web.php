<?php

use App\Http\Controllers\AdminAuditLogController;
use App\Http\Controllers\AdminPanelController;
use App\Http\Controllers\DinasDashboardController;
use App\Http\Controllers\Internal\MasterDataManagementController;
use App\Http\Controllers\Internal\PuskeswanCsContactController;
use App\Http\Controllers\Internal\SystemGovernanceController;
use App\Http\Controllers\Internal\UatAdminController;
use App\Http\Controllers\Internal\UserManagementController;
use App\Http\Controllers\UatController;
use App\Http\Middleware\CheckIpAccessAndMaintenance;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsureUserRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\SystemGovernanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Laravel\Fortify\Features;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;

/*
|--------------------------------------------------------------------------
| Web Routes — TERNAKVERSE WebGIS Banyumas (Inertia.js v2 + Vue 3)
|--------------------------------------------------------------------------
| Terintegrasi Seluruh Modul (Portal Publik, Portal Dinas, Panel Admin, & FE)
|--------------------------------------------------------------------------
*/

// Helper resolusi prefix opaque & proteksi rute legacy (SEC-26)
$getOpaquePrefix = static function (): string {
    $prefix = trim((string) config('portal.opaque_prefix', 'p/tv-8f4a2c'), '/');

    return $prefix !== '' ? $prefix : 'p/tv-8f4a2c';
};

$opaquePrefix = $getOpaquePrefix();

$abortIfLegacyHidden = static function (): void {
    if ((bool) config('portal.hide_legacy_paths', false)) {
        abort(404);
    }
};

$resolvePortalRedirect = static function (string $role, bool $preferOpaque = false) use ($getOpaquePrefix): string {
    $useOpaque = $preferOpaque || (bool) config('portal.hide_legacy_paths', false);
    $prefix = $getOpaquePrefix();

    if (in_array($role, ['superadmin', 'admin', 'admin_dinas'], true)) {
        return $useOpaque ? '/'.$prefix.'/ruang' : route('internal.admin');
    }

    return $useOpaque ? '/'.$prefix.'/peta' : route('internal.dinas');
};

$resolveActivePortalUser = static function (Request $request): ?User {
    $user = Auth::user() ?? $request->user();

    if (! ($user instanceof User) && $request->hasSession() && $request->session()->has('authenticated_user_id')) {
        $userId = (int) $request->session()->get('authenticated_user_id');
        if ($userId > 0) {
            try {
                $user = User::whereKey($userId)->where('aktif', true)->first();
            } catch (Throwable) {
                $user = null;
            }
        }
    }

    if ($user instanceof User && (bool) $user->aktif) {
        return $user;
    }

    if ($request->hasSession() && ($request->session()->has('authenticated_user_id') || $request->session()->has('authenticated_role'))) {
        $request->session()->forget([
            'authenticated_user_id',
            'authenticated_role',
            'authenticated_name',
            'authenticated_email',
        ]);
    }

    return null;
};

// 1. PORTAL PUBLIK (Landing Page — WebGIS Peta Banyumas) + Subdomain Root Login
$publicPortalHandler = function (Request $request) use ($resolvePortalRedirect, $resolveActivePortalUser) {
    $staffSubdomain = trim((string) config('portal.staff_subdomain', ''));
    if ($staffSubdomain !== '' && strtolower($request->getHost()) === strtolower($staffSubdomain)) {
        $user = $resolveActivePortalUser($request);
        $role = $user?->role;

        if ($user !== null && is_string($role) && $role !== '') {
            return redirect($resolvePortalRedirect($role, true));
        }

        return Inertia::render('Internal/Login');
    }

    // Parameter preview eksplisit (e.g. ?preview=1) mengizinkan staf internal melihat tampilan publik
    $isPreview = $request->query('preview') === '1' || $request->boolean('preview');

    if (! $isPreview) {
        $user = $resolveActivePortalUser($request);
        $role = $user?->role;

        if ($user !== null && is_string($role) && in_array($role, ['superadmin', 'admin', 'admin_dinas'], true)) {
            return redirect($resolvePortalRedirect($role, false));
        }

        if ($user !== null && is_string($role) && in_array($role, ['staff', 'stakeholder', 'dinas'], true)) {
            return redirect($resolvePortalRedirect($role, false));
        }
    }

    return Inertia::render('Public/Portal');
};

Route::middleware([CheckIpAccessAndMaintenance::class])->group(function () use ($publicPortalHandler, $abortIfLegacyHidden) {
    Route::get('/', $publicPortalHandler)->name('home');
    Route::get('/portal', $publicPortalHandler)->name('public.portal');
    Route::get('/welcome', function () use ($abortIfLegacyHidden) {
        $abortIfLegacyHidden();

        return Inertia::render('Welcome');
    })->name('welcome');
    Route::get('/design-rule', function () {
        return Inertia::render('DesignRule');
    })->name('design.rule');

    // 1.5 USER ACCEPTANCE TESTING (UAT) FORMULIR & HASIL PUBLIK
    Route::get('/uat', [UatController::class, 'index'])->name('uat.index');
    Route::post('/uat', [UatController::class, 'store'])->middleware('throttle:30,1')->name('uat.store');
    Route::get('/uat/success/{id?}', [UatController::class, 'success'])->name('uat.success');
    Route::get('/uat/receipt/{token}/pdf', [UatController::class, 'exportSignedReceiptPdf'])
        ->middleware('signed')
        ->name('uat.receipt.pdf');
});

// 2. HANDLER AUTENTIKASI TERPADU (Dipakai bersama oleh rute Opaque & Legacy)
$unifiedLoginHandler = function (Request $request, bool $preferOpaqueRedirect = false) use ($resolvePortalRedirect) {
    if (is_string($request->input('email'))) {
        $request->merge([
            'email' => strtolower(trim($request->input('email'))),
        ]);
    }

    $validated = $request->validate([
        'email' => ['required', 'email'],
        'password' => ['required', 'string'],
    ]);

    $email = strtolower(trim((string) $validated['email']));
    $password = (string) $validated['password'];

    // Penegakan kebijakan dinamis security.max_login_attempts per kombinasi email + IP
    $loginThrottleKey = 'internal-login:'.sha1($email.'|'.(string) ($request->ip() ?? '127.0.0.1'));
    $maxLoginAttempts = 5;
    try {
        $maxLoginAttempts = max(3, (int) app(SystemGovernanceService::class)->get('security.max_login_attempts', 5));
    } catch (Throwable) {
        $maxLoginAttempts = 5;
    }

    if (RateLimiter::tooManyAttempts($loginThrottleKey, $maxLoginAttempts)) {
        $seconds = RateLimiter::availableIn($loginThrottleKey);
        $lockoutMessage = "Terlalu banyak percobaan login gagal. Silakan coba lagi dalam {$seconds} detik.";

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'error',
                'message' => $lockoutMessage,
                'errors' => [
                    'email' => [$lockoutMessage],
                ],
            ], 422);
        }

        return back()->withErrors([
            'email' => $lockoutMessage,
        ]);
    }

    $canonicalSeedEmails = [
        'superadmin@banyumaskab.go.id',
        'faiz.admin@banyumaskab.go.id',
        'kusbiono.staff@banyumaskab.go.id',
        'utami.staff@banyumaskab.go.id',
    ];

    $authenticatedUser = null;
    $inactiveBlocked = false;

    $request->attributes->set('_ternakverse_login_audited', true);

    try {
        DB::connection()->getPdo();

        // Jika akun aparatur kanonik belum ada di database pada environment local/testing, lakukan auto-seed
        if (app()->environment('local', 'testing')
            && in_array($email, $canonicalSeedEmails, true)
            && ! User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()
        ) {
            Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\UserRoleSeeder', '--force' => true]);
        }

        $lookupEmail = User::query()->whereRaw('LOWER(email) = ?', [$email])->value('email') ?? $email;

        if (Auth::attempt(['email' => $lookupEmail, 'password' => $password])) {
            $candidate = Auth::user();

            if (! (bool) $candidate->aktif) {
                $inactiveBlocked = true;
                Auth::logout();

                try {
                    if (Schema::hasTable('audit_logs') && class_exists(AuditLog::class)) {
                        AuditLog::create([
                            'user_id' => $candidate->id,
                            'action' => 'LOGIN_FAILED',
                            'table_name' => 'users',
                            'record_id' => $candidate->id,
                            'old_values' => null,
                            'new_values' => [
                                'email' => $email,
                                'reason' => 'account_inactive',
                            ],
                            'ip_address' => $request->ip(),
                            'user_agent' => $request->userAgent(),
                            'created_at' => now(),
                        ]);
                    }
                } catch (Throwable) {
                }
            } elseif (
                Features::enabled(Features::twoFactorAuthentication())
                && method_exists($candidate, 'hasEnabledTwoFactorAuthentication')
                && $candidate->hasEnabledTwoFactorAuthentication()
            ) {
                Auth::logout();
                $request->session()->put([
                    'login.id' => $candidate->getKey(),
                    'login.remember' => false,
                ]);
                RateLimiter::clear($loginThrottleKey);

                return redirect()->route('two-factor.login');
            } else {
                $authenticatedUser = $candidate;
            }
        }
    } catch (Throwable) {
        $authenticatedUser = null;
    }

    if ($inactiveBlocked) {
        RateLimiter::hit($loginThrottleKey, 60);

        return back()->withErrors([
            'email' => 'Akun Anda dinonaktifkan. Hubungi Super Admin.',
        ]);
    }

    if (! $authenticatedUser) {
        RateLimiter::hit($loginThrottleKey, 60);

        try {
            if (Schema::hasTable('audit_logs') && class_exists(AuditLog::class)) {
                AuditLog::create([
                    'user_id' => null,
                    'action' => 'LOGIN_FAILED',
                    'table_name' => 'users',
                    'record_id' => null,
                    'old_values' => null,
                    'new_values' => [
                        'email' => $email,
                        'reason' => 'invalid_credentials',
                    ],
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'created_at' => now(),
                ]);
            }
        } catch (Throwable) {
        }

        return back()->withErrors([
            'email' => 'Kredensial yang diberikan tidak cocok dengan data kami.',
        ]);
    }

    RateLimiter::clear($loginThrottleKey);

    try {
        if (Schema::hasTable('audit_logs') && class_exists(AuditLog::class)) {
            AuditLog::create([
                'user_id' => $authenticatedUser->id,
                'action' => 'LOGIN_SUCCESS',
                'table_name' => 'users',
                'record_id' => $authenticatedUser->id,
                'old_values' => null,
                'new_values' => [
                    'email' => $authenticatedUser->email,
                    'role' => $authenticatedUser->role,
                ],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'created_at' => now(),
            ]);
        }
    } catch (Throwable) {
    }

    // Simpan penanda sesi otorisasi
    $request->session()->put('authenticated_user_id', $authenticatedUser->id);
    $request->session()->put('authenticated_role', $authenticatedUser->role);
    $request->session()->put('authenticated_email', $authenticatedUser->email);
    $request->session()->put('authenticated_name', $authenticatedUser->nama ?? $authenticatedUser->name);

    $request->session()->regenerate();

    return redirect($resolvePortalRedirect((string) $authenticatedUser->role, $preferOpaqueRedirect));
};

$unifiedLogoutHandler = function (Request $request, bool $preferOpaqueRedirect = false) {
    Auth::logout();
    $request->session()->forget([
        'authenticated_user_id',
        'authenticated_role',
        'authenticated_email',
        'authenticated_name',
    ]);
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    if ($preferOpaqueRedirect || (bool) config('portal.hide_legacy_paths', false)) {
        return redirect()->route('portal.opaque.login');
    }

    return redirect()->route('internal.login');
};

// 2A. RUTE PORTAL OPAQUE KANONIK (Stealth Internal Entry)
Route::prefix($opaquePrefix)->group(function () use ($unifiedLoginHandler, $unifiedLogoutHandler, $resolvePortalRedirect, $resolveActivePortalUser) {
    Route::get('/', function (Request $request) use ($resolvePortalRedirect, $resolveActivePortalUser) {
        $user = $resolveActivePortalUser($request);
        $role = $user?->role;

        if ($user !== null && is_string($role) && $role !== '') {
            return redirect($resolvePortalRedirect($role, true));
        }

        return Inertia::render('Internal/Login');
    })->name('portal.opaque.login');

    Route::post('/auth', fn (Request $request) => $unifiedLoginHandler($request, true))
        ->middleware('throttle:10,1')
        ->name('portal.opaque.login.store');

    Route::post('/keluar', fn (Request $request) => $unifiedLogoutHandler($request, true))
        ->name('portal.opaque.logout');

    Route::middleware([CheckIpAccessAndMaintenance::class, EnsureUserRole::class.':superadmin,admin_dinas,admin,staff,stakeholder'])->group(function () {
        Route::get('/peta', function () {
            return Inertia::render('Internal/DinasPortal');
        })->middleware(EnsurePermission::class.':webgis.view')
            ->name('portal.opaque.dinas');

        Route::get('/eksekutif', [DinasDashboardController::class, 'index'])
            ->middleware(EnsurePermission::class.':dashboard.view')
            ->name('portal.opaque.dashboard');
    });

    Route::middleware([CheckIpAccessAndMaintenance::class, EnsureUserRole::class.':superadmin,admin_dinas,admin'])->group(function () {
        Route::get('/ruang', function () {
            return Inertia::render('Internal/AdminPortal');
        })->name('portal.opaque.admin');

        Route::get('/evaluasi', [UatAdminController::class, 'dashboard'])
            ->middleware(EnsurePermission::class.':uat.view')
            ->name('portal.opaque.uat');
    });

    Route::middleware([CheckIpAccessAndMaintenance::class, EnsureUserRole::class.':superadmin', EnsurePermission::class.':audit.view'])->group(function () {
        Route::get('/audit', [AdminAuditLogController::class, 'index'])
            ->name('portal.opaque.audit');
    });
});

// 2B. PORTAL INTERNAL PETUGAS — Rute Legacy (Dapat disembunyikan dengan PORTAL_HIDE_LEGACY_PATHS=true)
Route::get('/internal/login', function () use ($abortIfLegacyHidden) {
    $abortIfLegacyHidden();

    return Inertia::render('Internal/Login');
})->name('internal.login');

Route::get('/internal', function () use ($abortIfLegacyHidden) {
    $abortIfLegacyHidden();

    return redirect()->route('internal.login');
});

Route::get('/login', function () use ($abortIfLegacyHidden) {
    $abortIfLegacyHidden();

    return redirect()->route('internal.login');
})->name('login');

$fortifyLoginLimiter = config('fortify.limiters.login');
Route::post('/login', function () use ($abortIfLegacyHidden) {
    $abortIfLegacyHidden();

    return app()->call([app(AuthenticatedSessionController::class), 'store']);
})->middleware(array_filter([
    'guest:'.config('fortify.guard', 'web'),
    $fortifyLoginLimiter ? 'throttle:'.$fortifyLoginLimiter : null,
]))->name('login.store');

Route::post('/internal/login', function (Request $request) use ($abortIfLegacyHidden, $unifiedLoginHandler) {
    $abortIfLegacyHidden();

    return $unifiedLoginHandler($request, false);
})->middleware('throttle:10,1')->name('internal.login.submit');

Route::post('/internal/logout', fn (Request $request) => $unifiedLogoutHandler($request, false))
    ->name('internal.logout');

Route::get('/csrf-token', function () {
    return response()->json([
        'csrf_token' => csrf_token(),
    ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
})->middleware('throttle:60,1')->name('csrf.token');

// 3. PORTAL DINAS (Analisis Kuantitatif & Kewaspadaan Wabah — Read-Only untuk Staff/Stakeholder)
Route::middleware([CheckIpAccessAndMaintenance::class, EnsureUserRole::class.':superadmin,admin_dinas,admin,staff,stakeholder'])->group(function () {
    Route::get('/internal/dinas', function () {
        return Inertia::render('Internal/DinasPortal');
    })->middleware(EnsurePermission::class.':webgis.view')
        ->name('internal.dinas');

    // Route Dinas Dashboard Handshake Data (DinasAnalyticsService + ZoningEngineService)
    Route::get('/dinas/dashboard', [DinasDashboardController::class, 'index'])
        ->middleware(EnsurePermission::class.':dashboard.view')
        ->name('dinas.dashboard');

    // Unduh Laporan Resmi Eksekutif (PDF & Excel)
    Route::get('/internal/laporan/ekspor-pdf', fn (Request $r) => app(App\Http\Controllers\Internal\DinasDashboardController::class)->downloadLaporan($r->merge(['format' => 'pdf'])))
        ->middleware(EnsurePermission::class.':reports.export_pdf')
        ->name('internal.laporan.pdf');
    Route::get('/internal/laporan/ekspor-excel', fn (Request $r) => app(App\Http\Controllers\Internal\DinasDashboardController::class)->downloadLaporan($r->merge(['format' => 'excel'])))
        ->middleware(EnsurePermission::class.':reports.export_excel')
        ->name('internal.laporan.excel');
});

// 4. PANEL ADMIN TEKNIS — OPERASIONAL (Admin & Super Admin)
Route::middleware([CheckIpAccessAndMaintenance::class, EnsureUserRole::class.':superadmin,admin_dinas,admin'])->group(function () {
    Route::get('/internal/admin', function () {
        return Inertia::render('Internal/AdminPortal');
    })->name('internal.admin');

    // Dasbor UAT Internal
    Route::get('/internal/admin/uat', [UatAdminController::class, 'dashboard'])
        ->middleware(EnsurePermission::class.':uat.view')
        ->name('internal.admin.uat');

    // Panel Admin Operasional & Preferensi Profil Pribadi
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/panel', [AdminPanelController::class, 'index'])
            ->name('panel');

        Route::prefix('api')->name('api.')->group(function () {
            Route::match(['patch', 'put'], '/profile/preferences', [UserManagementController::class, 'updateOwnPreferences'])->name('profile.preferences.update');

            Route::post('/facilities', [MasterDataManagementController::class, 'storeFasilitas'])
                ->middleware(EnsurePermission::class.':webgis.manage_points')
                ->name('facilities.store');
            Route::put('/facilities/{id}', [MasterDataManagementController::class, 'updateFasilitas'])
                ->middleware(EnsurePermission::class.':webgis.manage_points')
                ->name('facilities.update');
            Route::delete('/facilities/{id}', [MasterDataManagementController::class, 'destroyFasilitas'])
                ->middleware(EnsurePermission::class.':webgis.manage_points')
                ->name('facilities.destroy');
            Route::put('/kecamatan/{id}/hmt', [MasterDataManagementController::class, 'updateKecamatanHmt'])
                ->middleware(EnsurePermission::class.':population.update,webgis.manage_layers')
                ->name('kecamatan.hmt.update');
            Route::get('/survey-quarterly/desa', [MasterDataManagementController::class, 'getSurveyQuarterlyDesa'])
                ->middleware(EnsurePermission::class.':population.view,population.create,population.update,disease.view,disease.create,disease.update')
                ->name('survey.quarterly.desa');
            Route::post('/survey-quarterly', [MasterDataManagementController::class, 'storeSurveyQuarterly'])
                ->middleware(EnsurePermission::class.':population.create,population.update,disease.create,disease.update')
                ->name('survey.quarterly.store');
            Route::post('/survey-quarterly/reset', [MasterDataManagementController::class, 'resetSurveyQuarterly'])
                ->middleware(EnsurePermission::class.':population.delete,disease.delete')
                ->name('survey.quarterly.reset');

            // UAT Administration API
            Route::prefix('uat')->name('uat.')->group(function () {
                Route::get('/dashboard', [UatAdminController::class, 'apiDashboardData'])
                    ->middleware(EnsurePermission::class.':uat.view')
                    ->name('dashboard');
                Route::get('/submissions', [UatAdminController::class, 'apiSubmissions'])
                    ->middleware(EnsurePermission::class.':uat.view')
                    ->name('submissions');
                Route::get('/submissions/{id}', [UatAdminController::class, 'apiSubmissionDetail'])
                    ->middleware(EnsurePermission::class.':uat.view')
                    ->name('submissions.detail');
                Route::delete('/submissions/{id}', [UatAdminController::class, 'destroy'])
                    ->middleware(EnsurePermission::class.':uat.delete')
                    ->name('submissions.destroy');
                Route::get('/export/pdf', [UatAdminController::class, 'exportPdf'])
                    ->middleware(EnsurePermission::class.':uat.export')
                    ->name('export.pdf');
                Route::get('/export/excel', [UatAdminController::class, 'exportExcel'])
                    ->middleware(EnsurePermission::class.':uat.export')
                    ->name('export.excel');
                Route::get('/submissions/{id}/export/pdf', [UatAdminController::class, 'exportSinglePdf'])
                    ->middleware(EnsurePermission::class.':uat.export')
                    ->name('submissions.export.pdf');
                Route::post('/import', [UatAdminController::class, 'importSpreadsheet'])
                    ->middleware(EnsurePermission::class.':uat.import')
                    ->name('import');
            });
        });
    });
});

// 4B. PANEL ADMINISTRASI SISTEM (Super Admin Only — Audit, Master Data Config, User Management, Governance)
Route::middleware([CheckIpAccessAndMaintenance::class, EnsureUserRole::class.':superadmin'])->group(function () {
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/audit-logs', [AdminAuditLogController::class, 'index'])
            ->middleware(EnsurePermission::class.':audit.view')
            ->name('audit-logs');

        Route::prefix('api')->name('api.')->group(function () {
            // Master Data Config API (Komoditas, Penyakit, Kategori Produksi, Maintenance)
            Route::get('/master-data', [MasterDataManagementController::class, 'index'])->name('master-data');
            Route::post('/commodities', [MasterDataManagementController::class, 'storeKomoditas'])->name('commodities.store');
            Route::put('/commodities/{id}', [MasterDataManagementController::class, 'updateKomoditas'])->name('commodities.update');
            Route::delete('/commodities/{id}', [MasterDataManagementController::class, 'destroyKomoditas'])->name('commodities.destroy');

            // CRUD Penyakit & Parameter EWS
            Route::get('/diseases', [MasterDataManagementController::class, 'indexDiseases'])->name('diseases.index');
            Route::post('/diseases', [MasterDataManagementController::class, 'storeDisease'])->name('diseases.store');
            Route::put('/diseases/{id}', [MasterDataManagementController::class, 'updateDisease'])->name('diseases.update');
            Route::delete('/diseases/{id}', [MasterDataManagementController::class, 'destroyDisease'])->name('diseases.destroy');

            // CRUD Kategori Produksi
            Route::get('/production-categories', [MasterDataManagementController::class, 'indexProductionCategories'])->name('production-categories.index');
            Route::post('/production-categories', [MasterDataManagementController::class, 'storeProductionCategory'])->name('production-categories.store');
            Route::put('/production-categories/{id}', [MasterDataManagementController::class, 'updateProductionCategory'])->name('production-categories.update');
            Route::delete('/production-categories/{id}', [MasterDataManagementController::class, 'destroyProductionCategory'])->name('production-categories.destroy');

            // Maintenance & Operasional Server
            Route::get('/maintenance/status', [MasterDataManagementController::class, 'maintenanceStatus'])->name('maintenance.status');
            Route::post('/maintenance/clear-cache', [MasterDataManagementController::class, 'clearCache'])->name('maintenance.clear-cache');

            // Kontak CS Puskeswan (Super Admin Only)
            Route::prefix('puskeswan-cs')->name('puskeswan-cs.')->group(function () {
                Route::get('/', [PuskeswanCsContactController::class, 'index'])->name('index');
                Route::post('/', [PuskeswanCsContactController::class, 'store'])->name('store');
                Route::put('/{id}', [PuskeswanCsContactController::class, 'update'])->name('update');
                Route::delete('/{id}', [PuskeswanCsContactController::class, 'destroy'])->name('destroy');
            });

            // Manajemen Pengguna Internal (Super Admin Only + Fine-Grained Permission)
            Route::prefix('users')->name('users.')->group(function () {
                Route::get('/', [UserManagementController::class, 'index'])
                    ->middleware(EnsurePermission::class.':users.view')
                    ->name('index');
                Route::post('/', [UserManagementController::class, 'store'])
                    ->middleware(EnsurePermission::class.':users.create')
                    ->name('store');
                Route::put('/{id}', [UserManagementController::class, 'update'])
                    ->middleware(EnsurePermission::class.':users.update')
                    ->name('update');
                Route::delete('/{id}', [UserManagementController::class, 'destroy'])
                    ->middleware(EnsurePermission::class.':users.delete')
                    ->name('destroy');
            });

            // Governance & System Administration (Super Admin Only)
            Route::prefix('governance')->name('governance.')->middleware([CheckIpAccessAndMaintenance::class, EnsureUserRole::class.':superadmin'])->group(function () {
                // 1. Business Policy & Thematic Intervals
                Route::get('/thematic-intervals', [SystemGovernanceController::class, 'indexThematicIntervals'])->name('thematic-intervals.index');
                Route::match(['put', 'post'], '/thematic-intervals', [SystemGovernanceController::class, 'updateThematicIntervals'])->name('thematic-intervals.update');
                Route::post('/thematic-intervals/recalculate', [SystemGovernanceController::class, 'recalculateThematicIntervals'])->name('thematic-intervals.recalculate');
                Route::match(['put', 'post'], '/conversion-factors', [SystemGovernanceController::class, 'updateConversionFactors'])->name('conversion-factors.update');

                // 2. System State & Availability
                Route::get('/state', [SystemGovernanceController::class, 'indexState'])->name('state.index');
                Route::match(['put', 'post'], '/maintenance', [SystemGovernanceController::class, 'updateMaintenanceMode'])->name('maintenance.update');
                Route::match(['put', 'post'], '/emergency-banner', [SystemGovernanceController::class, 'updateEmergencyBanner'])->name('emergency-banner.update');
                Route::match(['put', 'post'], '/features', [SystemGovernanceController::class, 'updateFeatureFlags'])->name('features.update');
                Route::post('/cache/clear', [SystemGovernanceController::class, 'clearGranularCache'])->name('cache.clear');

                // 3. Data Resilience & Backup
                Route::get('/backups', [SystemGovernanceController::class, 'indexBackups'])->name('backups.index');
                Route::post('/backups', [SystemGovernanceController::class, 'createBackup'])->name('backups.store');
                Route::get('/backups/{id}/download', [SystemGovernanceController::class, 'downloadBackup'])->name('backups.download');
                Route::post('/backups/{id}/restore', [SystemGovernanceController::class, 'restoreBackup'])->name('backups.restore');
                Route::delete('/backups/{id}', [SystemGovernanceController::class, 'destroyBackup'])->name('backups.destroy');
                Route::get('/queue-status', [SystemGovernanceController::class, 'queueStatus'])->name('queue-status');

                // 4. Security & Access Governance
                Route::get('/sessions', [SystemGovernanceController::class, 'indexSessions'])->name('sessions.index');
                Route::delete('/sessions/{sessionId}', [SystemGovernanceController::class, 'terminateSession'])->name('sessions.destroy');
                Route::post('/sessions/terminate-others', [SystemGovernanceController::class, 'terminateAllOtherSessions'])->name('sessions.terminate-others');
                Route::get('/ip-rules', [SystemGovernanceController::class, 'indexIpAccessRules'])->name('ip-rules.index');
                Route::post('/ip-rules', [SystemGovernanceController::class, 'storeIpAccessRule'])->name('ip-rules.store');
                Route::delete('/ip-rules/{id}', [SystemGovernanceController::class, 'destroyIpAccessRule'])->name('ip-rules.destroy');
                Route::get('/security-policies', [SystemGovernanceController::class, 'indexSecurityPolicies'])->name('security-policies.index');
                Route::match(['put', 'post'], '/security-policies', [SystemGovernanceController::class, 'updateSecurityPolicies'])->name('security-policies.update');

                // 5. Observability & Auditing
                Route::get('/audit-logs', [SystemGovernanceController::class, 'indexAuditLogs'])->name('audit-logs.index');
                Route::get('/system-logs', [SystemGovernanceController::class, 'indexSystemLogs'])->name('system-logs.index');
                Route::get('/health', [SystemGovernanceController::class, 'systemHealth'])->name('health');

                // 6. Integrations & Gateway Settings
                Route::get('/integrations', [SystemGovernanceController::class, 'indexIntegrations'])->name('integrations.index');
                Route::match(['put', 'post'], '/integrations', [SystemGovernanceController::class, 'updateIntegrations'])->name('integrations.update');
                Route::post('/integrations/{gateway}/test', [SystemGovernanceController::class, 'testIntegrationConnection'])->name('integrations.test');
            });
        });
    });
});

// 5. DISPATCHER DASHBOARD (Redirect cerdas sesuai peran pengguna setelah autentikasi)
Route::get('/dashboard', function (Request $request) use ($resolvePortalRedirect) {
    $user = $request->user();
    if ($user && $user->aktif === false) {
        try {
            Auth::guard('web')->logout();
        } catch (Throwable) {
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

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'error',
                'error_code' => 'ACCOUNT_INACTIVE',
                'message' => 'Akun Anda dinonaktifkan. Hubungi Super Admin.',
            ], 403);
        }

        $loginRoute = (bool) config('portal.hide_legacy_paths', false)
            ? route('portal.opaque.login')
            : route('internal.login');

        return redirect($loginRoute)->withErrors([
            'email' => 'Akun Anda dinonaktifkan. Hubungi Super Admin.',
        ]);
    }

    return redirect($resolvePortalRedirect((string) ($user?->role ?? 'staff'), false));
})->middleware(['auth', CheckIpAccessAndMaintenance::class])->name('dashboard');

// 7. PENGATURAN PENGGUNA (Profile, Security, Appearance)
require __DIR__.'/settings.php';
