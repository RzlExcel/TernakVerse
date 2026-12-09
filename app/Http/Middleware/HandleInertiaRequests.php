<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\SystemGovernanceService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        if (! $user && $request->hasSession() && $request->session()->has('authenticated_user_id')) {
            try {
                $userId = (int) $request->session()->get('authenticated_user_id');
                if ($userId > 0) {
                    $user = User::where('id', $userId)->where('aktif', true)->first();
                }
            } catch (\Throwable) {
                $user = null;
            }
        }

        if ($user && $user->aktif === false) {
            $user = null;
        }

        $userData = null;

        if ($user) {
            $userData = [
                'id' => $user->id,
                'name' => $user->nama ?? $user->name,
                'nama' => $user->nama ?? $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'nip_pegawai' => $user->nip_pegawai,
                'nomor_telepon' => $user->nomor_telepon,
                'aktif' => (bool) $user->aktif,
                'preferences' => $user->preferences ?? [],
                'roles' => method_exists($user, 'getRoleNames') ? $user->getRoleNames() : [$user->role],
                'permissions' => method_exists($user, 'getPermissionSlugs') ? $user->getPermissionSlugs() : [],
                'is_admin' => in_array($user->role, ['superadmin', 'admin_dinas', 'admin'], true),
                'is_superadmin' => ($user->role === 'superadmin'),
                'is_staff' => in_array($user->role, ['staff', 'stakeholder'], true),
                'is_stakeholder' => in_array($user->role, ['staff', 'stakeholder'], true),
            ];
        }

        $opaquePrefix = trim((string) config('portal.opaque_prefix', 'p/tv-8f4a2c'), '/');
        if ($opaquePrefix === '') {
            $opaquePrefix = 'p/tv-8f4a2c';
        }

        return array_merge(parent::share($request), [
            'csrf_token' => Inertia::always(fn () => csrf_token()),
            'name' => config('app.name', 'TERNAKVERSE WebGIS Banyumas'),
            'appName' => config('app.name', 'TERNAKVERSE WebGIS Banyumas'),
            'portal_urls' => [
                'prefix' => '/'.$opaquePrefix,
                'login' => '/'.$opaquePrefix,
                'login_post' => '/'.$opaquePrefix.'/auth',
                'logout_post' => '/'.$opaquePrefix.'/keluar',
                'dinas' => '/'.$opaquePrefix.'/peta',
                'dashboard' => '/'.$opaquePrefix.'/eksekutif',
                'admin' => '/'.$opaquePrefix.'/ruang',
                'uat' => '/'.$opaquePrefix.'/evaluasi',
                'audit' => '/'.$opaquePrefix.'/audit',
            ],
            'auth' => [
                'user' => $userData,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'features' => fn () => app(SystemGovernanceService::class)->getAllFeatures(),
            'emergency_banner' => fn () => [
                'enabled' => (bool) app(SystemGovernanceService::class)->get('banner.enabled', false) || (bool) app(SystemGovernanceService::class)->isFeatureEnabled('maintenance_banner'),
                'message' => (function () {
                    $msg = (string) app(SystemGovernanceService::class)->get('banner.message', '');
                    if (trim($msg) === '') {
                        return 'Pemberitahuan: Sistem sedang dalam pemeliharaan berkala atau pemantauan operasional.';
                    }

                    return $msg;
                })(),
                'level' => (function () {
                    $lvl = (string) app(SystemGovernanceService::class)->get('banner.level', '');
                    if (trim($lvl) === '') {
                        return app(SystemGovernanceService::class)->isFeatureEnabled('maintenance_banner') ? 'warning' : 'info';
                    }

                    return $lvl;
                })(),
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'info' => fn () => $request->session()->get('info'),
            ],
        ]);
    }
}
