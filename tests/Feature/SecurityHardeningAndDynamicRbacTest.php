<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\Internal\DinasDashboardController;
use App\Http\Controllers\Internal\RbacManagementController;
use App\Http\Middleware\EnsureUserRole;
use App\Models\Role;
use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;
use InvalidArgumentException;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

final class SecurityHardeningAndDynamicRbacTest extends TestCase
{
    private ?string $originalDbConnection = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalDbConnection = (string) config('database.default');
        (new PermissionService)->clearPermissionCache();

        Route::middleware([EnsureUserRole::class])
            ->prefix('internal')
            ->group(function () {
                Route::prefix('peta')->group(function () {
                    Route::get('/kabupaten', [DinasDashboardController::class, 'getPetaKabupaten']);
                });
                Route::prefix('analitik')->group(function () {
                    Route::get('/data', [DinasDashboardController::class, 'getAnalitikData']);
                });
                Route::prefix('admin/rbac')->group(function () {
                    Route::get('/roles', [RbacManagementController::class, 'indexRoles']);
                });
                Route::prefix('api/rbac')->group(function () {
                    Route::get('/roles', [RbacManagementController::class, 'indexRoles']);
                    Route::get('/permissions', [RbacManagementController::class, 'indexPermissions']);
                    Route::get('/matrix', [RbacManagementController::class, 'matrix']);
                });
            });

        Fortify::registerView(function () {
            if (app()->environment('production')) {
                abort(403, 'Pendaftaran mandiri dinonaktifkan di lingkungan produksi. Akun baru hanya dapat dibuat oleh Super Admin.');
            }

            return Inertia::render('auth/Register');
        });
    }

    protected function tearDown(): void
    {
        (new PermissionService)->clearPermissionCache();

        if ($this->originalDbConnection !== null && config('database.default') !== $this->originalDbConnection) {
            config(['database.default' => $this->originalDbConnection]);
            DB::purge();
        }

        parent::tearDown();
    }

    private function setupTestDatabase(): void
    {
        config(['database.default' => 'sqlite']);
        config(['database.connections.sqlite.database' => ':memory:']);
        DB::purge();

        if (! Schema::hasTable('roles')) {
            Schema::create('roles', function ($table) {
                $table->id();
                $table->string('name');
                $table->string('slug')->unique();
                $table->text('description')->nullable();
                $table->boolean('is_system')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('permissions')) {
            Schema::create('permissions', function ($table) {
                $table->id();
                $table->string('name');
                $table->string('slug')->unique();
                $table->string('module');
                $table->text('description')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('role_permissions')) {
            Schema::create('role_permissions', function ($table) {
                $table->foreignId('role_id');
                $table->foreignId('permission_id');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('audit_logs')) {
            Schema::create('audit_logs', function ($table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('action');
                $table->string('table_name');
                $table->unsignedBigInteger('record_id')->nullable();
                $table->json('old_values')->nullable();
                $table->json('new_values')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }

        Role::firstOrCreate(
            ['slug' => 'superadmin'],
            ['name' => 'Super Administrator', 'is_system' => true, 'is_active' => true]
        );

        Role::firstOrCreate(
            ['slug' => 'admin'],
            ['name' => 'Admin Dinas', 'is_system' => true, 'is_active' => true]
        );

        Role::firstOrCreate(
            ['slug' => 'staff'],
            ['name' => 'Staff Dinas (Read-Only)', 'is_system' => true, 'is_active' => true]
        );

        Role::firstOrCreate(
            ['slug' => 'stakeholder'],
            ['name' => 'Pimpinan & Pemangku Kepentingan', 'is_system' => true, 'is_active' => true]
        );
    }

    /**
     * 1. Unauthenticated GET request to internal APIs with Accept: application/json returns HTTP 401 with UNAUTHENTICATED.
     */
    public function test_anonymous_access_to_internal_api_is_rejected_with_401(): void
    {
        $endpoints = [
            '/internal/peta/kabupaten',
            '/internal/analitik/data',
            '/internal/admin/rbac/roles',
        ];

        foreach ($endpoints as $uri) {
            $response = $this->withHeaders(['Accept' => 'application/json'])->get($uri);
            $response->assertStatus(401)
                ->assertJson([
                    'status' => 'error',
                    'error_code' => 'UNAUTHENTICATED',
                ]);
            $this->assertStringContainsString('Sesi autentikasi tidak ditemukan', (string) $response->json('message'));
        }

        // Also verify the api/v1 prefix variants
        $v1Endpoints = [
            '/api/v1/internal/peta/kabupaten',
            '/api/v1/internal/analitik/data',
            '/api/v1/internal/admin/rbac/roles',
        ];

        foreach ($v1Endpoints as $uri) {
            $response = $this->withHeaders(['Accept' => 'application/json'])->get($uri);
            $response->assertStatus(401)
                ->assertJson([
                    'status' => 'error',
                    'error_code' => 'UNAUTHENTICATED',
                ]);
        }
    }

    /**
     * 2. In web request mode, verify /internal/admin and /internal/dinas are protected by EnsureUserRole.
     */
    public function test_spa_view_shell_routes_are_protected_by_rbac_middleware(): void
    {
        // 1. Verify route definitions are protected by EnsureUserRole
        $adminRoute = Route::getRoutes()->getByName('internal.admin');
        $this->assertNotNull($adminRoute);
        $this->assertTrue(
            collect($adminRoute->middleware())->contains(fn ($m) => str_contains((string) $m, EnsureUserRole::class)),
            'internal.admin must be protected by EnsureUserRole'
        );

        $dinasRoute = Route::getRoutes()->getByName('internal.dinas');
        $this->assertNotNull($dinasRoute);
        $this->assertTrue(
            collect($dinasRoute->middleware())->contains(fn ($m) => str_contains((string) $m, EnsureUserRole::class)),
            'internal.dinas must be protected by EnsureUserRole'
        );

        // 2. Staff and Stakeholder accessing admin portal are rejected with 403
        $staffUser = new User([
            'id' => 11,
            'name' => 'Staff Dinas',
            'email' => 'staff@banyumaskab.go.id',
            'role' => 'staff',
            'aktif' => true,
        ]);

        $this->actingAs($staffUser)
            ->get('/internal/admin')
            ->assertStatus(403);

        $stakeholderUser = new User([
            'id' => 10,
            'name' => 'Pimpinan Dinas',
            'email' => 'pimpinan@banyumaskab.go.id',
            'role' => 'stakeholder',
            'aktif' => true,
        ]);

        $this->actingAs($stakeholderUser)
            ->get('/internal/admin')
            ->assertStatus(403);

        // 3. Super Admin and operational Admin accessing admin portal succeed with 200
        $superadminUser = new User([
            'id' => 1,
            'name' => 'Super Admin',
            'email' => 'superadmin@banyumaskab.go.id',
            'role' => 'superadmin',
            'aktif' => true,
        ]);

        $this->actingAs($superadminUser)
            ->get('/internal/admin')
            ->assertOk();

        $adminUser = new User([
            'id' => 12,
            'name' => 'Admin Dinas',
            'email' => 'admin@banyumaskab.go.id',
            'role' => 'admin',
            'aktif' => true,
        ]);

        $this->actingAs($adminUser)
            ->get('/internal/admin')
            ->assertOk();

        // 4. Staff and Stakeholder accessing dinas portal succeed with 200
        $this->actingAs($staffUser)
            ->get('/internal/dinas')
            ->assertOk();

        $this->actingAs($stakeholderUser)
            ->get('/internal/dinas')
            ->assertOk();
    }

    /**
     * 3. Temporarily set app()['env'] = 'production', GET /register and POST /register aborts with 403.
     */
    public function test_public_self_registration_is_blocked_in_production_environment(): void
    {
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->get('/register')
                ->assertStatus(403);

            $this->withoutMiddleware(ValidateCsrfToken::class)
                ->post('/register', [
                    'name' => 'Untrusted User',
                    'email' => 'untrusted@example.com',
                    'password' => 'Secret1234!',
                    'password_confirmation' => 'Secret1234!',
                ])->assertStatus(403);
        } finally {
            $this->app['env'] = $originalEnv;
        }

        // In testing environment, registration screen can be rendered
        $this->get('/register')->assertOk();
    }

    /**
     * 4. Verify PermissionService default catalog has 39 permissions across 10 modules and role defaults.
     */
    public function test_permission_service_catalog_and_system_role_defaults(): void
    {
        $service = new PermissionService;

        $catalog = $service->getDefaultCatalog();
        $this->assertCount(39, $catalog, 'Permission catalog must contain exactly 39 permissions');

        $modules = array_unique(array_column($catalog, 'module'));
        $this->assertCount(10, $modules, 'Permission catalog must span across exactly 10 modules');
        $this->assertNotContains('UAT Management', $modules, 'Permission catalog must not include UAT Management module');

        $adminDefaults = $service->getOperationalAdminDefaultSlugs();
        $this->assertCount(28, $adminDefaults, 'Operational admin defaults must contain exactly 28 permission slugs');
        foreach (['uat.view', 'uat.export', 'uat.import', 'uat.delete'] as $uatSlug) {
            $this->assertNotContains($uatSlug, $adminDefaults, "Operational admin defaults must not include '{$uatSlug}'");
        }

        $this->assertTrue(
            $service->hasPermission('superadmin', 'population.create'),
            "Super Admin must have 'population.create'"
        );
        $this->assertTrue(
            $service->hasPermission('superadmin', 'rbac.manage_permissions'),
            "Super Admin must have 'rbac.manage_permissions'"
        );
        $this->assertTrue(
            $service->hasPermission('admin', 'population.create'),
            "Operational Admin must have 'population.create'"
        );
        $this->assertFalse(
            $service->hasPermission('admin', 'rbac.manage_permissions'),
            "Operational Admin must not have 'rbac.manage_permissions'"
        );
        $this->assertTrue(
            $service->hasPermission('staff', 'dashboard.analytics'),
            "Staff must have 'dashboard.analytics'"
        );
        $this->assertTrue(
            $service->hasPermission('staff', 'population.view'),
            "Staff must have 'population.view'"
        );
        $this->assertFalse(
            $service->hasPermission('staff', 'population.create'),
            "Staff must not have 'population.create' (read-only)"
        );
        $this->assertFalse(
            $service->hasPermission('staff', 'rbac.manage_permissions'),
            "Staff must not have 'rbac.manage_permissions'"
        );
        $this->assertTrue(
            $service->hasPermission('stakeholder', 'dashboard.analytics'),
            "Stakeholder must have 'dashboard.analytics'"
        );
        $this->assertTrue(
            $service->hasPermission('stakeholder', 'population.view'),
            "Stakeholder must have 'population.view'"
        );
        $this->assertFalse(
            $service->hasPermission('stakeholder', 'population.create'),
            "Stakeholder must not have 'population.create' (read-only)"
        );
        $this->assertFalse(
            $service->hasPermission('stakeholder', 'rbac.manage_permissions'),
            "Stakeholder must not have 'rbac.manage_permissions'"
        );
    }

    /**
     * 5. Stakeholder read-only security guardrail prevents granting operational write permissions.
     */
    public function test_stakeholder_read_only_security_guardrail_prevents_granting_operational_write_permissions(): void
    {
        $this->setupTestDatabase();
        $service = new PermissionService;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Kebijakan Keamanan: Role Stakeholder diwajibkan Read-Only dan tidak dapat diberikan izin operasional tulis atau administratif.');

        $service->assignPermissionsToRole('stakeholder', ['dashboard.view', 'population.create']);
    }

    /**
     * 5b. Staff read-only security guardrail prevents granting operational write permissions.
     */
    public function test_staff_read_only_security_guardrail_prevents_granting_operational_write_permissions(): void
    {
        $this->setupTestDatabase();
        $service = new PermissionService;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Kebijakan Keamanan: Role Stakeholder diwajibkan Read-Only dan tidak dapat diberikan izin operasional tulis atau administratif.');

        $service->assignPermissionsToRole('staff', ['dashboard.view', 'population.create']);
    }

    /**
     * 5c. Operational admin cannot be assigned Super Admin permissions (rbac.*, users.*, audit.*).
     */
    public function test_operational_admin_cannot_be_assigned_superadmin_permissions(): void
    {
        $this->setupTestDatabase();
        $service = new PermissionService;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Kebijakan Keamanan: Role Admin Teknis tidak dapat diberikan izin Super Admin (RBAC, Users, Audit).');

        $service->assignPermissionsToRole('admin', ['dashboard.view', 'rbac.manage_permissions']);
    }

    /**
     * 6. Super Admin fundamental permissions cannot be revoked.
     */
    public function test_super_admin_fundamental_permissions_cannot_be_revoked(): void
    {
        $this->setupTestDatabase();
        $service = new PermissionService;

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Kebijakan Keamanan: Izin fundamental (rbac.manage_permissions, rbac.view, dashboard.view) tidak dapat dicabut dari Super Admin.');

        $service->assignPermissionsToRole('superadmin', ['dashboard.view']);
    }

    /**
     * 7. Verify routes /api/v1/internal/admin/rbac/roles, /api/v1/internal/admin/rbac/permissions, /api/v1/internal/admin/rbac/matrix return expected JSON.
     */
    public function test_rbac_management_controller_api_contracts(): void
    {
        $superadmin = new User([
            'id' => 1,
            'name' => 'Super Administrator',
            'email' => 'superadmin@ternakverse.test',
            'role' => 'superadmin',
            'aktif' => true,
        ]);

        // 1. GET /api/v1/internal/admin/rbac/roles
        $rolesRes = $this->actingAs($superadmin)
            ->withHeaders(['Accept' => 'application/json'])
            ->get('/api/v1/internal/admin/rbac/roles');

        $rolesRes->assertOk()
            ->assertJson([
                'status' => 'success',
            ]);
        $rolesData = $rolesRes->json('data');
        $this->assertIsArray($rolesData);
        $this->assertNotEmpty($rolesData);
        $this->assertTrue(collect($rolesData)->contains('slug', 'superadmin'));
        $this->assertTrue(collect($rolesData)->contains('slug', 'admin'));
        $this->assertTrue(collect($rolesData)->contains('slug', 'staff'));

        // 2. GET /api/v1/internal/admin/rbac/permissions
        $permsRes = $this->actingAs($superadmin)
            ->withHeaders(['Accept' => 'application/json'])
            ->get('/api/v1/internal/admin/rbac/permissions');

        $permsRes->assertOk()
            ->assertJson([
                'status' => 'success',
            ]);
        $permsData = $permsRes->json('data');
        $this->assertIsArray($permsData);
        $this->assertArrayHasKey('Dashboard', $permsData);
        $this->assertArrayHasKey('WebGIS', $permsData);
        $this->assertArrayHasKey('RBAC Management', $permsData);

        // 3. GET /api/v1/internal/admin/rbac/matrix
        $matrixRes = $this->actingAs($superadmin)
            ->withHeaders(['Accept' => 'application/json'])
            ->get('/api/v1/internal/admin/rbac/matrix');

        $matrixRes->assertOk()
            ->assertJson([
                'status' => 'success',
            ]);
        $matrixData = $matrixRes->json('data');
        $this->assertIsArray($matrixData);
        $this->assertArrayHasKey('roles', $matrixData);
        $this->assertArrayHasKey('permissions_by_module', $matrixData);
        $this->assertArrayHasKey('matrix', $matrixData);
        $this->assertArrayHasKey('superadmin', $matrixData['matrix']);
        $this->assertArrayHasKey('admin', $matrixData['matrix']);
        $this->assertArrayHasKey('staff', $matrixData['matrix']);

        // 4. Operational admin and staff are strictly forbidden from /api/v1/internal/admin/rbac/*
        $operationalAdmin = new User([
            'id' => 2,
            'name' => 'Admin Dinas',
            'email' => 'admin@ternakverse.test',
            'role' => 'admin',
            'aktif' => true,
        ]);

        $this->actingAs($operationalAdmin)
            ->withHeaders(['Accept' => 'application/json'])
            ->get('/api/v1/internal/admin/rbac/roles')
            ->assertStatus(403);

        $this->actingAs($operationalAdmin)
            ->withHeaders(['Accept' => 'application/json'])
            ->get('/api/v1/internal/admin/rbac/matrix')
            ->assertStatus(403);

        $staff = new User([
            'id' => 3,
            'name' => 'Staff Dinas',
            'email' => 'staff@ternakverse.test',
            'role' => 'staff',
            'aktif' => true,
        ]);

        $this->actingAs($staff)
            ->withHeaders(['Accept' => 'application/json'])
            ->get('/api/v1/internal/admin/rbac/roles')
            ->assertStatus(403);

        $this->actingAs($staff)
            ->withHeaders(['Accept' => 'application/json'])
            ->postJson('/api/v1/internal/admin/populasi', [])
            ->assertStatus(403);
    }

    /**
     * 8. Verify Frontend Admin RBAC tab contracts and toggle buttons.
     */
    public function test_frontend_admin_rbac_tab_contracts_and_toggle_buttons(): void
    {
        // 1. Assert resources/js/components/ternakverse/admin/rbac/AdminRbacTab.vue exists
        $rbacTabPath = resource_path('js/components/ternakverse/admin/rbac/AdminRbacTab.vue');
        $this->assertFileExists($rbacTabPath);

        $rbacTabContent = (string) file_get_contents($rbacTabPath);

        // 2. Assert it contains role="switch" (confirming toggle button on/off)
        $this->assertStringContainsString(
            'role="switch"',
            $rbacTabContent,
            'AdminRbacTab.vue must contain accessible toggle switches with role="switch"'
        );

        // 3. Assert it contains Manajemen Role & Hak Akses (Dynamic RBAC)
        $this->assertTrue(
            str_contains($rbacTabContent, 'Manajemen Role &amp; Hak Akses (Dynamic RBAC)') ||
            str_contains($rbacTabContent, 'Manajemen Role & Hak Akses (Dynamic RBAC)'),
            'AdminRbacTab.vue must contain title "Manajemen Role & Hak Akses (Dynamic RBAC)"'
        );

        // 4. Assert it contains Matriks Izin (Permission Matrix)
        $this->assertStringContainsStringIgnoringCase(
            'Matriks Izin (Permission Matrix)',
            $rbacTabContent,
            'AdminRbacTab.vue must contain "Matriks Izin (Permission Matrix)"'
        );

        // 5. Assert it contains Terkunci (Read-Only Policy)
        $this->assertStringContainsString(
            'Terkunci (Read-Only Policy)',
            $rbacTabContent,
            'AdminRbacTab.vue must contain "Terkunci (Read-Only Policy)"'
        );

        // 6. Assert it contains Wajib Sistem
        $this->assertStringContainsString(
            'Wajib Sistem',
            $rbacTabContent,
            'AdminRbacTab.vue must contain "Wajib Sistem"'
        );

        // 7. Assert AdminSidebarNav.vue contains Role & Permission
        $sidebarPath = resource_path('js/components/ternakverse/admin/AdminSidebarNav.vue');
        $this->assertFileExists($sidebarPath);
        $sidebarContent = (string) file_get_contents($sidebarPath);
        $this->assertStringContainsString(
            'Role & Permission',
            $sidebarContent,
            'AdminSidebarNav.vue must contain navigation item "Role & Permission"'
        );

        // 8. Assert AdminPortal.vue mounts AdminRbacTab
        $adminPortalPath = resource_path('js/Pages/Internal/AdminPortal.vue');
        $this->assertFileExists($adminPortalPath);
        $adminPortalContent = (string) file_get_contents($adminPortalPath);
        $this->assertStringContainsString(
            'AdminRbacTab',
            $adminPortalContent,
            'AdminPortal.vue must import and mount AdminRbacTab'
        );
    }

    /**
     * 9. Dynamic RBAC toggle via API persists to role_permissions and reflects in Inertia auth.user.permissions.
     */
    public function test_dynamic_rbac_toggle_persists_to_database_and_inertia_auth_props(): void
    {
        DB::beginTransaction();

        try {
            $superadmin = User::where('role', 'superadmin')->where('aktif', true)->first()
                ?? new User([
                    'id' => 1,
                    'name' => 'Super Administrator',
                    'email' => 'superadmin@ternakverse.test',
                    'role' => 'superadmin',
                    'aktif' => true,
                ]);

            $admin = User::where('role', 'admin')->where('aktif', true)->first()
                ?? new User([
                    'id' => 2,
                    'name' => 'Admin Dinas',
                    'email' => 'admin@ternakverse.test',
                    'role' => 'admin',
                    'aktif' => true,
                ]);

            $adminRole = Role::where('slug', 'admin')->with('permissions')->firstOrFail();
            $initialSlugs = $adminRole->permissions->pluck('slug')->all();
            if ($initialSlugs === []) {
                $initialSlugs = (new PermissionService)->getOperationalAdminDefaultSlugs();
            }

            $updatedPermissions = array_values(array_filter(
                $initialSlugs,
                static fn (string $slug): bool => $slug !== 'dashboard.analytics'
            ));
            if (! in_array('dashboard.view', $updatedPermissions, true)) {
                $updatedPermissions[] = 'dashboard.view';
            }

            $assignResponse = $this->actingAs($superadmin)
                ->withHeaders(['Accept' => 'application/json'])
                ->postJson('/api/v1/internal/admin/rbac/assign', [
                    'role_slug' => 'admin',
                    'permissions' => $updatedPermissions,
                ]);

            $assignResponse->assertOk()
                ->assertJson([
                    'status' => 'success',
                ]);

            $persistedSlugs = DB::table('role_permissions')
                ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
                ->where('role_permissions.role_id', $adminRole->id)
                ->pluck('permissions.slug')
                ->all();

            $this->assertNotContains(
                'dashboard.analytics',
                $persistedSlugs,
                "role_permissions for 'admin' must no longer contain 'dashboard.analytics' after revoke"
            );
            $this->assertContains(
                'dashboard.view',
                $persistedSlugs,
                "role_permissions for 'admin' must retain 'dashboard.view'"
            );

            $this->actingAs($admin)
                ->get('/internal/admin')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Internal/AdminPortal', false)
                    ->where('auth.user.permissions', function (mixed $permissions): bool {
                        $list = $permissions instanceof Collection ? $permissions->all() : (array) $permissions;

                        return ! in_array('dashboard.analytics', $list, true)
                            && in_array('dashboard.view', $list, true);
                    })
                );
        } finally {
            DB::rollBack();
            Cache::forget('rbac_role_permissions_admin');
            Cache::forget('rbac_role_permissions_admin_dinas');
            (new PermissionService)->clearPermissionCache();
        }
    }

    /**
     * 10. SEC-1 regression: report export routes enforce format-specific EnsurePermission guardrails.
     */
    public function test_report_export_routes_enforce_format_specific_ensure_permission_guardrails(): void
    {
        DB::beginTransaction();
        $generatedPdfPath = null;

        try {
            $superadmin = User::where('role', 'superadmin')->where('aktif', true)->first()
                ?? new User([
                    'id' => 1,
                    'name' => 'Super Administrator',
                    'email' => 'superadmin@ternakverse.test',
                    'role' => 'superadmin',
                    'aktif' => true,
                ]);

            $admin = User::where('role', 'admin')->where('aktif', true)->first()
                ?? new User([
                    'id' => 2,
                    'name' => 'Admin Dinas',
                    'email' => 'admin@ternakverse.test',
                    'role' => 'admin',
                    'aktif' => true,
                ]);

            $adminRole = Role::where('slug', 'admin')->with('permissions')->firstOrFail();
            $initialSlugs = $adminRole->permissions->pluck('slug')->all();
            if ($initialSlugs === []) {
                $initialSlugs = (new PermissionService)->getOperationalAdminDefaultSlugs();
            }

            // Step 1: Revoke reports.export_excel while keeping reports.export_pdf
            $withoutExcel = array_values(array_filter(
                $initialSlugs,
                static fn (string $slug): bool => $slug !== 'reports.export_excel'
            ));
            if (! in_array('reports.export_pdf', $withoutExcel, true)) {
                $withoutExcel[] = 'reports.export_pdf';
            }

            $this->actingAs($superadmin)
                ->withHeaders(['Accept' => 'application/json'])
                ->postJson('/api/v1/internal/admin/rbac/assign', [
                    'role_slug' => 'admin',
                    'permissions' => $withoutExcel,
                ])
                ->assertOk();

            $this->actingAs($admin)
                ->get('/internal/laporan/ekspor-excel')
                ->assertStatus(403);

            $this->actingAs($admin)
                ->withHeaders(['Accept' => 'application/json'])
                ->get('/api/v1/internal/laporan/ekspor-excel')
                ->assertStatus(403)
                ->assertJson([
                    'status' => 'error',
                    'error_code' => 'PERMISSION_DENIED',
                ]);

            // Query parameter ?format=excel on PDF route must STILL force PDF (cannot bypass Excel permission)
            $pdfResponse = $this->actingAs($admin)
                ->get('/internal/laporan/ekspor-pdf?format=excel');

            $pdfResponse->assertOk();
            $contentType = (string) $pdfResponse->headers->get('Content-Type');
            $this->assertStringContainsString(
                'application/pdf',
                $contentType,
                'GET /internal/laporan/ekspor-pdf?format=excel must force PDF output, never Excel'
            );
            $this->assertStringNotContainsString(
                'spreadsheetml',
                $contentType,
                'GET /internal/laporan/ekspor-pdf?format=excel must not serve Excel content type'
            );

            if ($pdfResponse->baseResponse instanceof BinaryFileResponse) {
                $generatedPdfPath = $pdfResponse->baseResponse->getFile()->getPathname();
            }

            // Step 2: Revoke reports.export_pdf as well -> PDF export route returns 403
            $withoutExcelAndPdf = array_values(array_filter(
                $withoutExcel,
                static fn (string $slug): bool => $slug !== 'reports.export_pdf'
            ));

            $this->actingAs($superadmin)
                ->withHeaders(['Accept' => 'application/json'])
                ->postJson('/api/v1/internal/admin/rbac/assign', [
                    'role_slug' => 'admin',
                    'permissions' => $withoutExcelAndPdf,
                ])
                ->assertOk();

            $this->actingAs($admin)
                ->get('/internal/laporan/ekspor-pdf')
                ->assertStatus(403);

            $this->actingAs($admin)
                ->withHeaders(['Accept' => 'application/json'])
                ->get('/api/v1/internal/laporan/ekspor-pdf')
                ->assertStatus(403)
                ->assertJson([
                    'status' => 'error',
                    'error_code' => 'PERMISSION_DENIED',
                ]);
        } finally {
            if ($generatedPdfPath !== null && is_file($generatedPdfPath)) {
                @unlink($generatedPdfPath);
            }
            DB::rollBack();
            Cache::forget('rbac_role_permissions_admin');
            Cache::forget('rbac_role_permissions_admin_dinas');
            (new PermissionService)->clearPermissionCache();
        }
    }
}
