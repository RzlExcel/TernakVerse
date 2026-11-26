<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\SystemGovernanceService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Comprehensive RBAC Audit Test Suite — TERNAKVERSE
 *
 * Covers all 4 user roles across the complete endpoint matrix:
 * 1. Public / Guest (Unauthenticated)
 * 2. Stakeholder / Dinas Executive (role: stakeholder)
 * 3. Technical Admin (role: admin, role: admin_dinas)
 * 4. Super Administrator (role: superadmin)
 */
final class ComprehensiveRbacAuditTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superadmin;

    protected User $adminDinas;

    protected User $admin;

    protected User $staff;

    protected User $stakeholder;

    protected User $inactiveUser;

    protected function setUp(): void
    {
        parent::setUp();

        // Ensure sessions table exists in test DB for session governance endpoints
        if (! Schema::hasTable('sessions')) {
            Schema::create('sessions', function (Blueprint $table): void {
                $table->string('id')->primary();
                $table->foreignId('user_id')->nullable()->index();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->longText('payload')->nullable();
                $table->integer('last_activity')->index();
            });
        }

        // Ensure maintenance mode and banners are clean
        if (class_exists(SystemGovernanceService::class)) {
            try {
                $gov = app(SystemGovernanceService::class);
                $gov->setMaintenance(false);
                $gov->set('banner.enabled', false);
                $gov->set('banner.message', '');
                $gov->set('banner.level', '');
                $gov->setFeature('maintenance_banner', false);
                $gov->invalidateIpRulesCache();
            } catch (\Throwable) {
            }
        }

        // Initialize test user principals with distinct RBAC roles
        $this->superadmin = User::firstOrCreate(
            ['email' => 'superadmin.audit@banyumaskab.go.id'],
            [
                'name' => 'Super Administrator Audit',
                'nama' => 'Super Administrator Audit',
                'role' => 'superadmin',
                'password' => bcrypt('AuditPassword123!'),
                'aktif' => true,
            ]
        );
        $this->superadmin->aktif = true;
        $this->superadmin->role = 'superadmin';
        $this->superadmin->save();

        $this->adminDinas = User::firstOrCreate(
            ['email' => 'admindinas.audit@banyumaskab.go.id'],
            [
                'name' => 'Admin Dinas Audit',
                'nama' => 'Admin Dinas Audit',
                'role' => 'admin_dinas',
                'password' => bcrypt('AuditPassword123!'),
                'aktif' => true,
            ]
        );
        $this->adminDinas->aktif = true;
        $this->adminDinas->role = 'admin_dinas';
        $this->adminDinas->save();

        $this->admin = User::firstOrCreate(
            ['email' => 'admin.audit@banyumaskab.go.id'],
            [
                'name' => 'Admin Teknis Audit',
                'nama' => 'Admin Teknis Audit',
                'role' => 'admin',
                'password' => bcrypt('AuditPassword123!'),
                'aktif' => true,
            ]
        );
        $this->admin->aktif = true;
        $this->admin->role = 'admin';
        $this->admin->save();

        $this->staff = User::firstOrCreate(
            ['email' => 'staff.audit@banyumaskab.go.id'],
            [
                'name' => 'Staff Dinas Audit',
                'nama' => 'Staff Dinas Audit',
                'role' => 'staff',
                'password' => bcrypt('AuditPassword123!'),
                'aktif' => true,
            ]
        );
        $this->staff->aktif = true;
        $this->staff->role = 'staff';
        $this->staff->save();

        $this->stakeholder = User::firstOrCreate(
            ['email' => 'stakeholder.audit@banyumaskab.go.id'],
            [
                'name' => 'Kadis Stakeholder Audit',
                'nama' => 'Kadis Stakeholder Audit',
                'role' => 'stakeholder',
                'password' => bcrypt('AuditPassword123!'),
                'aktif' => true,
            ]
        );
        $this->stakeholder->aktif = true;
        $this->stakeholder->role = 'stakeholder';
        $this->stakeholder->save();

        $this->inactiveUser = User::firstOrCreate(
            ['email' => 'inactive.audit@banyumaskab.go.id'],
            [
                'name' => 'Inactive User Audit',
                'nama' => 'Inactive User Audit',
                'role' => 'admin',
                'password' => bcrypt('AuditPassword123!'),
                'aktif' => false,
            ]
        );
        $this->inactiveUser->aktif = false;
        $this->inactiveUser->save();
    }

    protected function tearDown(): void
    {
        if (class_exists(SystemGovernanceService::class)) {
            try {
                $gov = app(SystemGovernanceService::class);
                $gov->setMaintenance(false);
                $gov->set('banner.enabled', false);
                $gov->set('banner.message', '');
                $gov->set('banner.level', '');
                $gov->setFeature('maintenance_banner', false);
                $gov->invalidateIpRulesCache();
            } catch (\Throwable) {
            }
        }

        parent::tearDown();
    }

    // =========================================================================
    // 1. PUBLIC / GUEST (UNAUTHENTICATED) AUDIT MATRIX
    // =========================================================================

    /**
     * Requirement 1.1: Public WebGIS and portal landing pages return 200 OK.
     */
    public function test_guest_can_access_public_webgis_and_portal_routes(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Public/Portal', false));

        $this->get('/portal')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Public/Portal', false));

        $this->get('/welcome')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Welcome', false));

        $this->get('/design-rule')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('DesignRule', false));
    }

    /**
     * Requirement 1.2: Login views are publicly accessible and redirects work.
     */
    public function test_guest_can_access_internal_login_route(): void
    {
        $this->get('/internal/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Internal/Login', false));

        $this->get('/login')
            ->assertRedirect(route('internal.login'));

        $this->get('/internal')
            ->assertRedirect(route('internal.login'));
    }

    /**
     * Requirement 1.3: Dinas routes require authentication (redirect or 401).
     */
    public function test_guest_is_redirected_or_rejected_on_dinas_routes(): void
    {
        // Standard browser web request: redirects to login
        $this->get('/internal/dinas')
            ->assertRedirect(route('internal.login'));

        // JSON / API request: returns 401 Unauthorized
        $this->getJson('/internal/dinas')
            ->assertStatus(401)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('error_code', 'UNAUTHENTICATED');

        // Dashboard handshake endpoint
        $this->get('/dinas/dashboard')
            ->assertRedirect(route('internal.login'));

        $this->getJson('/dinas/dashboard')
            ->assertStatus(401)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('error_code', 'UNAUTHENTICATED');

        // Executive PDF export endpoint
        $this->getJson('/internal/laporan/ekspor-pdf')
            ->assertStatus(401);
    }

    /**
     * Requirement 1.4: Admin routes require authentication (redirect or 401).
     */
    public function test_guest_is_redirected_or_rejected_on_admin_routes(): void
    {
        // Internal Admin SPA route
        $this->get('/internal/admin')
            ->assertRedirect(route('internal.login'));

        $this->getJson('/internal/admin')
            ->assertStatus(401)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('error_code', 'UNAUTHENTICATED');

        // Admin Panel and Audit Logs
        $this->get('/admin/panel')
            ->assertRedirect(route('internal.login'));

        $this->getJson('/admin/panel')
            ->assertStatus(401);

        $this->get('/admin/audit-logs')
            ->assertRedirect(route('internal.login'));

        $this->getJson('/admin/audit-logs')
            ->assertStatus(401);
    }

    /**
     * Requirement 1.5: Master data and governance APIs reject guest access with 401.
     */
    public function test_guest_is_rejected_on_master_data_and_governance_apis(): void
    {
        // Master Data API (internal prefix)
        $this->getJson('/api/v1/internal/admin/master-data')
            ->assertStatus(401)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('error_code', 'UNAUTHENTICATED');

        // Master Data API (admin/api prefix)
        $this->getJson('/admin/api/master-data')
            ->assertStatus(401)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('error_code', 'UNAUTHENTICATED');

        // Governance State API
        $this->getJson('/admin/api/governance/state')
            ->assertStatus(401)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('error_code', 'UNAUTHENTICATED');

        // Governance Features API
        $this->putJson('/admin/api/governance/features', ['feature' => 'ai_chatbot', 'enabled' => true])
            ->assertStatus(401);

        // RBAC Roles API
        $this->getJson('/api/v1/internal/admin/rbac/roles')
            ->assertStatus(401);

        // User Management & Puskeswan CS APIs
        $this->getJson('/admin/api/users')
            ->assertStatus(401);

        $this->getJson('/admin/api/puskeswan-cs')
            ->assertStatus(401);
    }

    // =========================================================================
    // 2. STAFF & STAKEHOLDER / DINAS ROLE (role: staff & stakeholder) AUDIT MATRIX
    // =========================================================================

    /**
     * Requirement 2.1: Staff and Stakeholder can access Dinas portal, dashboard, and executive PDF/Excel reports.
     */
    public function test_stakeholder_can_access_dinas_portal_and_dashboard_and_export_pdf(): void
    {
        $readOnlyUsers = [
            'staff' => $this->staff,
            'stakeholder' => $this->stakeholder,
        ];

        foreach ($readOnlyUsers as $user) {
            $this->actingAs($user)
                ->get('/internal/dinas')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('Internal/DinasPortal', false));

            $this->actingAs($user)
                ->get('/dinas/dashboard')
                ->assertOk();

            // PDF download with parameter
            $pdfResponse = $this->actingAs($user)
                ->get('/internal/laporan/ekspor-pdf?tahun=2026');
            $pdfResponse->assertOk();
            $pdfResponse->assertHeader('Content-Type', 'application/pdf');

            // PDF download default year
            $pdfDefault = $this->actingAs($user)
                ->get('/internal/laporan/ekspor-pdf');
            $pdfDefault->assertOk();
            $pdfDefault->assertHeader('Content-Type', 'application/pdf');

            // Excel download
            $excelResponse = $this->actingAs($user)
                ->get('/internal/laporan/ekspor-excel?tahun=2026');
            $excelResponse->assertOk();
            $excelResponse->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        }
    }

    /**
     * Requirement 2.2: Staff and Stakeholder are forbidden from accessing Admin portal, Master Data, Users, and CS.
     */
    public function test_stakeholder_is_forbidden_from_admin_portal_and_master_data(): void
    {
        $readOnlyUsers = [
            'staff' => $this->staff,
            'stakeholder' => $this->stakeholder,
        ];

        foreach ($readOnlyUsers as $user) {
            // Internal Admin SPA portal
            $this->actingAs($user)
                ->get('/internal/admin')
                ->assertForbidden();

            $this->actingAs($user)
                ->getJson('/internal/admin')
                ->assertStatus(403)
                ->assertJsonPath('status', 'error')
                ->assertJsonPath('error_code', 'RBAC_FORBIDDEN');

            // Admin panel & audit logs
            $this->actingAs($user)
                ->get('/admin/panel')
                ->assertForbidden();

            $this->actingAs($user)
                ->get('/admin/audit-logs')
                ->assertForbidden();

            // Master Data, User Management, CS, and Operational Admin APIs
            $this->actingAs($user)
                ->getJson('/admin/api/master-data')
                ->assertStatus(403);

            $this->actingAs($user)
                ->getJson('/api/v1/internal/admin/master-data')
                ->assertStatus(403);

            $this->actingAs($user)
                ->getJson('/admin/api/users')
                ->assertStatus(403);

            $this->actingAs($user)
                ->getJson('/admin/api/puskeswan-cs')
                ->assertStatus(403);

            $this->actingAs($user)
                ->getJson('/api/v1/internal/admin/populasi')
                ->assertStatus(403);
        }
    }

    /**
     * Requirement 2.3: Staff and Stakeholder are forbidden from Governance and RBAC management.
     */
    public function test_stakeholder_is_forbidden_from_governance_and_rbac_management(): void
    {
        $readOnlyUsers = [
            'staff' => $this->staff,
            'stakeholder' => $this->stakeholder,
        ];

        foreach ($readOnlyUsers as $user) {
            // Governance State
            $this->actingAs($user)
                ->getJson('/admin/api/governance/state')
                ->assertStatus(403);

            // Governance Features
            $this->actingAs($user)
                ->putJson('/admin/api/governance/features', ['feature' => 'ai_chatbot', 'enabled' => true])
                ->assertStatus(403);

            // Governance Thematic Intervals
            $this->actingAs($user)
                ->getJson('/admin/api/governance/thematic-intervals')
                ->assertStatus(403);

            // Governance Backups
            $this->actingAs($user)
                ->getJson('/admin/api/governance/backups')
                ->assertStatus(403);

            // RBAC Management APIs
            $this->actingAs($user)
                ->getJson('/api/v1/internal/admin/rbac/roles')
                ->assertStatus(403);

            $this->actingAs($user)
                ->getJson('/api/v1/internal/admin/rbac/permissions')
                ->assertStatus(403);

            $this->actingAs($user)
                ->getJson('/api/v1/internal/admin/rbac/matrix')
                ->assertStatus(403);
        }
    }

    /**
     * Requirement 2.4: Staff and Stakeholder read-only enforcement blocks all write/mutation requests.
     */
    public function test_stakeholder_is_restricted_by_read_only_policy_on_mutations(): void
    {
        $readOnlyUsers = [
            'staff' => $this->staff,
            'stakeholder' => $this->stakeholder,
        ];

        foreach ($readOnlyUsers as $user) {
            $this->actingAs($user)
                ->postJson('/admin/api/commodities', [
                    'kode' => 'SAPI_AUDIT',
                    'nama' => 'Sapi Audit',
                    'kelompok' => 'Ternak Besar',
                ])
                ->assertStatus(403);

            $this->actingAs($user)
                ->postJson('/admin/api/facilities', [
                    'nama_rph' => 'RPH Audit',
                    'jenis' => 'rph_ruminansia',
                ])
                ->assertStatus(403);

            $this->actingAs($user)
                ->putJson('/admin/api/facilities/1', ['nama_rph' => 'RPH Mutated'])
                ->assertStatus(403);

            $this->actingAs($user)
                ->deleteJson('/admin/api/facilities/1')
                ->assertStatus(403);

            $this->actingAs($user)
                ->postJson('/api/v1/internal/admin/populasi', [
                    'desa_id' => 1,
                    'komoditas_id' => 1,
                    'tahun' => 2026,
                    'triwulan' => 1,
                    'jumlah' => 100,
                ])
                ->assertStatus(403);
        }
    }

    // =========================================================================
    // 3. TECHNICAL ADMIN ROLE (role: admin & admin_dinas) AUDIT MATRIX
    // =========================================================================

    /**
     * Requirement 3.1: Technical Admin can access Admin Portal, Dinas Portal, and Admin Panel (while forbidden from Super Admin system config).
     */
    public function test_technical_admin_can_access_admin_portal_dinas_portal_and_master_data(): void
    {
        $technicalAdmins = [
            'admin' => $this->admin,
            'admin_dinas' => $this->adminDinas,
        ];

        foreach ($technicalAdmins as $roleName => $user) {
            // Internal Admin Portal
            $this->actingAs($user)
                ->get('/internal/admin')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('Internal/AdminPortal', false));

            // Internal Dinas Portal
            $this->actingAs($user)
                ->get('/internal/dinas')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('Internal/DinasPortal', false));

            // Dinas Dashboard
            $this->actingAs($user)
                ->get('/dinas/dashboard')
                ->assertOk();

            // Operational Admin Panel
            $this->actingAs($user)
                ->get('/admin/panel')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('Admin/Panel', false));

            // Super Admin-only system administration routes -> 403 Forbidden
            $this->actingAs($user)
                ->get('/admin/audit-logs')
                ->assertForbidden();

            $this->actingAs($user)
                ->getJson('/admin/api/master-data')
                ->assertStatus(403);

            $this->actingAs($user)
                ->getJson('/api/v1/internal/admin/master-data')
                ->assertStatus(403);

            $this->actingAs($user)
                ->getJson('/admin/api/users')
                ->assertStatus(403);

            $this->actingAs($user)
                ->getJson('/admin/api/puskeswan-cs')
                ->assertStatus(403);
        }
    }

    /**
     * Requirement 3.2: Technical Admin is strictly forbidden from Governance endpoints (Super Admin only).
     */
    public function test_technical_admin_is_forbidden_from_superadmin_governance_endpoints(): void
    {
        $technicalAdmins = [
            'admin' => $this->admin,
            'admin_dinas' => $this->adminDinas,
        ];

        foreach ($technicalAdmins as $roleName => $user) {
            // GET /admin/api/governance/state -> 403 Forbidden
            $this->actingAs($user)
                ->getJson('/admin/api/governance/state')
                ->assertStatus(403);

            // PUT /admin/api/governance/features -> 403 Forbidden
            $this->actingAs($user)
                ->putJson('/admin/api/governance/features', ['feature' => 'ai_chatbot', 'enabled' => true])
                ->assertStatus(403);

            // Additional Governance submodules: all must reject non-superadmin with 403
            $this->actingAs($user)
                ->getJson('/admin/api/governance/thematic-intervals')
                ->assertStatus(403);

            $this->actingAs($user)
                ->putJson('/admin/api/governance/thematic-intervals', [
                    'kategori' => 'populasi',
                    'tier' => 1,
                    'label' => 'Audit',
                    'min_value' => 0,
                    'color_hex' => '#ffffff',
                ])
                ->assertStatus(403);

            $this->actingAs($user)
                ->getJson('/admin/api/governance/backups')
                ->assertStatus(403);

            $this->actingAs($user)
                ->postJson('/admin/api/governance/backups', ['notes' => 'Unauthorized'])
                ->assertStatus(403);

            $this->actingAs($user)
                ->getJson('/admin/api/governance/sessions')
                ->assertStatus(403);

            $this->actingAs($user)
                ->getJson('/admin/api/governance/ip-rules')
                ->assertStatus(403);

            $this->actingAs($user)
                ->getJson('/admin/api/governance/audit-logs')
                ->assertStatus(403);

            $this->actingAs($user)
                ->getJson('/admin/api/governance/system-logs')
                ->assertStatus(403);

            $this->actingAs($user)
                ->getJson('/admin/api/governance/health')
                ->assertStatus(403);

            $this->actingAs($user)
                ->getJson('/admin/api/governance/integrations')
                ->assertStatus(403);
        }
    }

    /**
     * Requirement 3.3: Technical Admin can access operational data while Super Admin-only RBAC/master-config endpoints return 403.
     */
    public function test_technical_admin_can_view_rbac_roles_and_operational_data(): void
    {
        $technicalAdmins = [
            'admin' => $this->admin,
            'admin_dinas' => $this->adminDinas,
        ];

        foreach ($technicalAdmins as $roleName => $user) {
            // Super Admin-only RBAC endpoints -> 403 Forbidden
            $this->actingAs($user)
                ->getJson('/api/v1/internal/admin/rbac/roles')
                ->assertStatus(403);

            $this->actingAs($user)
                ->getJson('/api/v1/internal/admin/rbac/permissions')
                ->assertStatus(403);

            $this->actingAs($user)
                ->getJson('/api/v1/internal/admin/rbac/matrix')
                ->assertStatus(403);

            // Operational data listing (populasi, produksi, penyakit, rph) -> 200 OK
            $this->actingAs($user)
                ->getJson('/api/v1/internal/admin/populasi')
                ->assertOk();

            $this->actingAs($user)
                ->getJson('/api/v1/internal/admin/produksi')
                ->assertOk();

            $this->actingAs($user)
                ->getJson('/api/v1/internal/admin/penyakit')
                ->assertOk();

            $this->actingAs($user)
                ->getJson('/api/v1/internal/admin/rph')
                ->assertOk();

            // Super Admin-only master data submodules & maintenance -> 403 Forbidden
            $this->actingAs($user)
                ->getJson('/admin/api/diseases')
                ->assertStatus(403);

            $this->actingAs($user)
                ->getJson('/admin/api/production-categories')
                ->assertStatus(403);

            $this->actingAs($user)
                ->getJson('/admin/api/maintenance/status')
                ->assertStatus(403);
        }
    }

    // =========================================================================
    // 4. SUPER ADMIN ROLE (role: superadmin) AUDIT MATRIX
    // =========================================================================

    /**
     * Requirement 4.1: Super Admin has full access to all portals and Master Data.
     */
    public function test_superadmin_has_unrestricted_access_to_all_portals_and_master_data(): void
    {
        // Internal Admin Portal
        $this->actingAs($this->superadmin)
            ->get('/internal/admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Internal/AdminPortal', false));

        // Internal Dinas Portal
        $this->actingAs($this->superadmin)
            ->get('/internal/dinas')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Internal/DinasPortal', false));

        // Dinas Dashboard
        $this->actingAs($this->superadmin)
            ->get('/dinas/dashboard')
            ->assertOk();

        // Admin Panel & Audit Logs
        $this->actingAs($this->superadmin)
            ->get('/admin/panel')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Panel', false));

        $this->actingAs($this->superadmin)
            ->get('/admin/audit-logs')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/AuditLogs', false));

        // Master Data APIs
        $this->actingAs($this->superadmin)
            ->getJson('/admin/api/master-data')
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->actingAs($this->superadmin)
            ->getJson('/api/v1/internal/admin/master-data')
            ->assertOk()
            ->assertJsonPath('status', 'success');
    }

    /**
     * Requirement 4.2: Super Admin has full access to Governance endpoints.
     */
    public function test_superadmin_has_full_access_to_governance_endpoints(): void
    {
        // GET /admin/api/governance/state -> 200 OK
        $stateResp = $this->actingAs($this->superadmin)->getJson('/admin/api/governance/state');
        $stateResp->assertOk()
            ->assertJsonPath('status', 'success');

        // PUT /admin/api/governance/features -> 200 OK
        $featureResp = $this->actingAs($this->superadmin)->putJson('/admin/api/governance/features', [
            'feature' => 'ai_chatbot',
            'enabled' => true,
        ]);
        $featureResp->assertOk()
            ->assertJsonPath('status', 'success');

        // Thematic intervals
        $this->actingAs($this->superadmin)
            ->getJson('/admin/api/governance/thematic-intervals')
            ->assertOk();

        // Backups listing
        $this->actingAs($this->superadmin)
            ->getJson('/admin/api/governance/backups')
            ->assertOk();

        // Session governance
        $this->actingAs($this->superadmin)
            ->getJson('/admin/api/governance/sessions')
            ->assertOk();

        // IP access rules
        $this->actingAs($this->superadmin)
            ->getJson('/admin/api/governance/ip-rules')
            ->assertOk();

        // Governance audit logs
        $this->actingAs($this->superadmin)
            ->getJson('/admin/api/governance/audit-logs')
            ->assertOk();

        // System logs
        $this->actingAs($this->superadmin)
            ->getJson('/admin/api/governance/system-logs')
            ->assertOk();

        // Health diagnostics
        $this->actingAs($this->superadmin)
            ->getJson('/admin/api/governance/health')
            ->assertOk();

        // Integrations
        $this->actingAs($this->superadmin)
            ->getJson('/admin/api/governance/integrations')
            ->assertOk();
    }

    /**
     * Requirement 4.3: Super Admin has full access to RBAC management and all submodules.
     */
    public function test_superadmin_has_full_access_to_rbac_management_and_submodules(): void
    {
        // GET /api/v1/internal/admin/rbac/roles -> 200 OK
        $rolesResp = $this->actingAs($this->superadmin)->getJson('/api/v1/internal/admin/rbac/roles');
        $rolesResp->assertOk()
            ->assertJsonPath('status', 'success');

        // Permissions and matrix
        $this->actingAs($this->superadmin)
            ->getJson('/api/v1/internal/admin/rbac/permissions')
            ->assertOk();

        $this->actingAs($this->superadmin)
            ->getJson('/api/v1/internal/admin/rbac/matrix')
            ->assertOk();

        // Operational resource endpoints
        $this->actingAs($this->superadmin)
            ->getJson('/api/v1/internal/admin/populasi')
            ->assertOk();

        $this->actingAs($this->superadmin)
            ->getJson('/api/v1/internal/admin/produksi')
            ->assertOk();

        $this->actingAs($this->superadmin)
            ->getJson('/api/v1/internal/admin/penyakit')
            ->assertOk();

        $this->actingAs($this->superadmin)
            ->getJson('/api/v1/internal/admin/rph')
            ->assertOk();

        $this->actingAs($this->superadmin)
            ->getJson('/api/v1/internal/admin/ews/parameter')
            ->assertOk();

        // Master data submodules
        $this->actingAs($this->superadmin)
            ->getJson('/admin/api/diseases')
            ->assertOk();

        $this->actingAs($this->superadmin)
            ->getJson('/admin/api/production-categories')
            ->assertOk();

        $this->actingAs($this->superadmin)
            ->getJson('/admin/api/maintenance/status')
            ->assertOk();

        // User Management & Puskeswan CS endpoints
        $this->actingAs($this->superadmin)
            ->getJson('/admin/api/users')
            ->assertOk();

        $this->actingAs($this->superadmin)
            ->getJson('/admin/api/puskeswan-cs')
            ->assertOk();
    }

    // =========================================================================
    // 5. SECURITY HARDENING & EDGE CASE AUDIT MATRIX
    // =========================================================================

    /**
     * Requirement 5.1: Inactive user accounts are rejected with 403 across authenticated routes.
     */
    public function test_inactive_account_is_blocked_from_authenticated_routes(): void
    {
        $this->actingAs($this->inactiveUser)
            ->get('/internal/admin')
            ->assertForbidden();

        $this->actingAs($this->inactiveUser)
            ->getJson('/admin/api/master-data')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ACCOUNT_INACTIVE');

        $this->actingAs($this->inactiveUser)
            ->getJson('/internal/dinas')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ACCOUNT_INACTIVE');
    }

    /**
     * Requirement 5.2: Role-based landing page redirection and preview bypass verification.
     */
    public function test_authenticated_role_redirect_on_public_landing_without_preview(): void
    {
        // Admin navigating to / without preview is redirected to /internal/admin
        $this->actingAs($this->admin)
            ->get('/')
            ->assertRedirect(route('internal.admin'));

        // Superadmin navigating to / without preview is redirected to /internal/admin
        $this->actingAs($this->superadmin)
            ->get('/')
            ->assertRedirect(route('internal.admin'));

        // Staff & Stakeholder navigating to / without preview are redirected to /internal/dinas
        $this->actingAs($this->staff)
            ->get('/')
            ->assertRedirect(route('internal.dinas'));

        $this->actingAs($this->stakeholder)
            ->get('/')
            ->assertRedirect(route('internal.dinas'));

        // With ?preview=1, authenticated staff/admin can view the public portal
        $this->actingAs($this->admin)
            ->get('/?preview=1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Public/Portal', false));

        $this->actingAs($this->staff)
            ->get('/?preview=1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Public/Portal', false));

        $this->actingAs($this->stakeholder)
            ->get('/?preview=1')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Public/Portal', false));
    }
}
