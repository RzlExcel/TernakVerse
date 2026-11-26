<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Desa;
use App\Models\FasilitasRph;
use App\Models\KasusPenyakit;
use App\Models\Kecamatan;
use App\Models\Komoditas;
use App\Models\ParameterZonasi;
use App\Models\Penyakit;
use App\Models\PopulasiTernak;
use App\Models\PuskeswanCsContact;
use App\Models\Role;
use App\Models\User;
use App\Models\ZonaSnapshotKecamatan;
use App\Services\CarryingCapacityService;
use App\Services\Chatbot\ToolExecutionService;
use App\Services\DatabaseBackupService;
use App\Services\PermissionService;
use App\Services\SystemGovernanceService;
use Database\Seeders\UserRoleSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ReflectionMethod;
use Tests\TestCase;

final class UserManagementAndBatchRemediationTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superadmin;

    protected User $admin;

    protected User $staff;

    /**
     * @var list<string>
     */
    protected array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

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

        $this->resetGovernanceState();

        $this->superadmin = User::factory()->create([
            'nama' => 'Super Admin Batch Test',
            'email' => 'superadmin.batch.'.Str::random(8).'@banyumaskab.go.id',
            'role' => 'superadmin',
            'aktif' => true,
        ]);

        $this->admin = User::factory()->create([
            'nama' => 'Admin Dinas Batch Test',
            'email' => 'admin.batch.'.Str::random(8).'@banyumaskab.go.id',
            'role' => 'admin',
            'aktif' => true,
        ]);

        $this->staff = User::factory()->create([
            'nama' => 'Staff Dinas Batch Test',
            'email' => 'staff.batch.'.Str::random(8).'@banyumaskab.go.id',
            'role' => 'staff',
            'aktif' => true,
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (file_exists($file)) {
                @unlink($file);
            }
        }

        $this->resetGovernanceState();

        parent::tearDown();
    }

    private function resetGovernanceState(): void
    {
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

        try {
            (new PermissionService)->clearPermissionCache();
        } catch (\Throwable) {
        }
    }

    // =========================================================================
    // BATCH 1: USER MANAGEMENT, ANTI-LOCKOUT GUARDRAILS, TOKEN & PREFS, SEEDER
    // =========================================================================

    public function test_superadmin_can_crud_users_and_non_superadmin_receives_403(): void
    {
        $email = 'crud.officer.'.strtolower(Str::random(8)).'@banyumaskab.go.id';

        // Non-superadmin (admin & staff) are strictly forbidden
        foreach ([$this->admin, $this->staff] as $nonSuperAdmin) {
            $this->actingAs($nonSuperAdmin)->getJson('/admin/api/users')->assertStatus(403);
            $this->actingAs($nonSuperAdmin)->postJson('/admin/api/users', [
                'nama' => 'Unauthorized',
                'email' => 'unauth.'.Str::random(6).'@banyumaskab.go.id',
                'password' => 'Secret1234!',
                'role' => 'staff',
            ])->assertStatus(403);
        }

        // Index returns safe payload + summary without exposing secrets
        $indexRes = $this->actingAs($this->superadmin)->getJson('/admin/api/users');
        $indexRes->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonStructure(['status', 'data', 'summary' => ['total', 'superadmin', 'admin', 'staff', 'aktif', 'nonaktif']]);
        $this->assertArrayNotHasKey('password', $indexRes->json('data.0'));
        $this->assertArrayNotHasKey('remember_token', $indexRes->json('data.0'));

        // Store creates user & syncs pivot
        $createRes = $this->actingAs($this->superadmin)->postJson('/admin/api/users', [
            'nama' => 'Petugas Uji CRUD',
            'email' => $email,
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'role' => 'admin',
            'nip_pegawai' => '199401012020011001',
            'nomor_telepon' => '081234000999',
            'aktif' => true,
        ]);
        $createRes->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.email', $email)
            ->assertJsonPath('data.role', 'admin');

        $createdId = (int) $createRes->json('data.id');
        $this->assertDatabaseHas('users', ['id' => $createdId, 'email' => $email, 'role' => 'admin']);

        // Update modifies user
        $updateRes = $this->actingAs($this->superadmin)->putJson("/admin/api/users/{$createdId}", [
            'nama' => 'Petugas Uji Updated',
            'role' => 'staff',
            'aktif' => false,
        ]);
        $updateRes->assertOk()
            ->assertJsonPath('data.nama', 'Petugas Uji Updated')
            ->assertJsonPath('data.role', 'staff')
            ->assertJsonPath('data.aktif', false);

        // Non-superadmin cannot update or delete
        $this->actingAs($this->admin)->putJson("/admin/api/users/{$createdId}", ['nama' => 'Hack'])->assertStatus(403);
        $this->actingAs($this->admin)->deleteJson("/admin/api/users/{$createdId}")->assertStatus(403);
        $this->actingAs($this->staff)->deleteJson("/admin/api/users/{$createdId}")->assertStatus(403);

        // Delete removes user
        $this->actingAs($this->superadmin)->deleteJson("/admin/api/users/{$createdId}")
            ->assertOk()
            ->assertJsonPath('status', 'success');
        $this->assertDatabaseMissing('users', ['id' => $createdId]);
    }

    public function test_user_management_enforces_all_four_anti_lockout_guardrails(): void
    {
        // 1. Self-deactivate -> 422
        $this->actingAs($this->superadmin)
            ->putJson("/admin/api/users/{$this->superadmin->id}", ['aktif' => false])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // 2. Self-demote -> 422
        $this->actingAs($this->superadmin)
            ->putJson("/admin/api/users/{$this->superadmin->id}", ['role' => 'admin'])
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // 3. Self-delete -> 422
        $this->actingAs($this->superadmin)
            ->deleteJson("/admin/api/users/{$this->superadmin->id}")
            ->assertStatus(422)
            ->assertJsonPath('status', 'error');

        // 4. Last active superadmin deactivate & delete -> 422
        User::query()
            ->where('role', 'superadmin')
            ->where('id', '!=', $this->superadmin->id)
            ->update(['aktif' => false]);

        $externalSuperAdmin = new User([
            'id' => 99999999,
            'nama' => 'External Super Admin',
            'email' => 'ext.super@banyumaskab.go.id',
            'role' => 'superadmin',
            'aktif' => true,
        ]);

        $this->actingAs($externalSuperAdmin)
            ->putJson("/admin/api/users/{$this->superadmin->id}", ['aktif' => false])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Minimal harus ada satu Super Admin aktif di dalam sistem.');

        $this->actingAs($externalSuperAdmin)
            ->deleteJson("/admin/api/users/{$this->superadmin->id}")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Minimal harus ada satu Super Admin aktif di dalam sistem.');
    }

    public function test_password_reset_and_role_change_rotate_remember_token_and_redact_audit_log(): void
    {
        $initialToken = 'init_tok_'.Str::random(20);
        $target = User::factory()->create([
            'nama' => 'Target Token Audit',
            'email' => 'target.tok.'.Str::random(8).'@banyumaskab.go.id',
            'role' => 'admin',
            'aktif' => true,
            'remember_token' => $initialToken,
        ]);

        $plaintextPassword = 'SuperSecretPassword!987';

        // Reset password rotates remember_token and redacts password in audit_logs
        $this->actingAs($this->superadmin)->putJson("/admin/api/users/{$target->id}", [
            'password' => $plaintextPassword,
            'password_confirmation' => $plaintextPassword,
        ])->assertOk();

        $afterPasswordReset = User::findOrFail($target->id);
        $this->assertNotSame($initialToken, $afterPasswordReset->remember_token);
        $this->assertNotEmpty($afterPasswordReset->remember_token);

        $audit = AuditLog::query()
            ->where('table_name', 'users')
            ->where('record_id', $target->id)
            ->where('action', 'UPDATE')
            ->orderByDesc('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertTrue((bool) ($audit->new_values['password_reset'] ?? false));
        $this->assertArrayNotHasKey('password', $audit->new_values ?? []);
        $this->assertStringNotContainsString($plaintextPassword, (string) json_encode($audit->new_values));

        // Role change rotates remember_token again
        $tokenAfterPass = $afterPasswordReset->remember_token;
        $this->actingAs($this->superadmin)->putJson("/admin/api/users/{$target->id}", [
            'role' => 'staff',
        ])->assertOk();

        $afterRoleChange = User::findOrFail($target->id);
        $this->assertNotSame($tokenAfterPass, $afterRoleChange->remember_token);
    }

    public function test_profile_preferences_persists_settings_and_ignores_role_escalation(): void
    {
        $response = $this->actingAs($this->admin)->patchJson('/admin/api/profile/preferences', [
            'notifEwsEmail' => true,
            'notifWhatsappDarurat' => false,
            'autoSyncGeoportal' => true,
            'role' => 'superadmin',
            'aktif' => false,
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('preferences.notifEwsEmail', true)
            ->assertJsonPath('preferences.notifWhatsappDarurat', false)
            ->assertJsonPath('preferences.autoSyncGeoportal', true);

        $freshAdmin = User::findOrFail($this->admin->id);
        $this->assertSame('admin', $freshAdmin->role, 'Privilege escalation via preferences must be ignored');
        $this->assertTrue((bool) $freshAdmin->aktif);
        $this->assertTrue((bool) ($freshAdmin->preferences['notifEwsEmail'] ?? false));
        $this->assertFalse((bool) ($freshAdmin->preferences['notifWhatsappDarurat'] ?? true));
        $this->assertTrue((bool) ($freshAdmin->preferences['autoSyncGeoportal'] ?? false));
    }

    public function test_user_role_seeder_guarantees_four_canonical_accounts_and_three_canonical_roles(): void
    {
        $this->seed(UserRoleSeeder::class);

        $canonicalAccounts = [
            'superadmin@banyumaskab.go.id' => 'superadmin',
            'faiz.admin@banyumaskab.go.id' => 'admin',
            'kusbiono.staff@banyumaskab.go.id' => 'staff',
            'utami.staff@banyumaskab.go.id' => 'staff',
        ];

        foreach ($canonicalAccounts as $email => $expectedRole) {
            $user = User::where('email', $email)->first();
            $this->assertNotNull($user, "Canonical user {$email} must exist");
            $this->assertSame($expectedRole, $user->role);
            $this->assertTrue((bool) $user->aktif);
        }

        foreach (['superadmin', 'admin', 'staff'] as $roleSlug) {
            $role = Role::where('slug', $roleSlug)->first();
            $this->assertNotNull($role, "Canonical role {$roleSlug} must exist");
            $this->assertTrue((bool) $role->is_system);
            $this->assertTrue((bool) $role->is_active);
        }

        $this->assertDatabaseMissing('users', ['email' => 'admin.diskanak@banyumaskab.go.id']);
        $this->assertDatabaseMissing('users', ['email' => 'drh.sulistyo@banyumaskab.go.id']);
    }

    // =========================================================================
    // BATCH 2: FIREWALL, SSRF, BACKUP, CARRYING CAPACITY, SURVEY, MULTI-YEAR MAP
    // =========================================================================

    public function test_ip_firewall_bypasses_superadmin_blocks_non_superadmin_and_rejects_self_blacklist(): void
    {
        // Self-IP blacklist (exact + CIDR) rejected with 422
        $this->actingAs($this->superadmin)
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson('/admin/api/governance/ip-rules', [
                'ip_address' => '127.0.0.1',
                'rule_type' => 'blacklist',
            ])
            ->assertStatus(422);

        $this->actingAs($this->superadmin)
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->postJson('/admin/api/governance/ip-rules', [
                'ip_address' => '127.0.0.0/24',
                'rule_type' => 'blacklist',
            ])
            ->assertStatus(422);

        // Active IP blacklist blocks non-superadmin while Super Admin bypasses
        DB::table('ip_access_rules')->insert([
            'ip_address' => '127.0.0.1',
            'rule_type' => 'blacklist',
            'description' => 'Batch 2 Firewall Test',
            'is_active' => true,
            'created_by' => $this->superadmin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(SystemGovernanceService::class)->invalidateIpRulesCache();

        $this->actingAs($this->admin)
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->getJson('/internal/dinas')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'IP_ACCESS_DENIED');

        $this->actingAs($this->superadmin)
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->getJson('/admin/api/governance/state')
            ->assertOk();
    }

    public function test_security_policies_endpoint_returns_200(): void
    {
        $this->actingAs($this->superadmin)
            ->getJson('/admin/api/governance/security-policies')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonStructure([
                'status',
                'data' => [
                    'max_login_attempts',
                    'session_lifetime_minutes',
                    'two_factor_required',
                    'password_min_length',
                    'ip_whitelist_enforced',
                ],
            ]);
    }

    public function test_test_integration_connection_rejects_loopback_and_link_local_ssrf(): void
    {
        $gov = app(SystemGovernanceService::class);
        $gov->set('integration.whatsapp_url', 'http://169.254.169.254/latest/meta-data/', 'string');
        $gov->set('integration.smtp_host', '127.0.0.1', 'string');
        $gov->set('integration.smtp_port', 2525, 'integer');

        $waProbe = $this->actingAs($this->superadmin)->postJson('/admin/api/governance/integrations/whatsapp/test');
        $waProbe->assertOk();
        $this->assertFalse(
            (bool) $waProbe->json('connected'),
            'testIntegrationConnection must reject cloud metadata / link-local SSRF URL http://169.254.169.254/'
        );

        $smtpProbe = $this->actingAs($this->superadmin)->postJson('/admin/api/governance/integrations/smtp/test');
        $smtpProbe->assertOk();
        $this->assertFalse(
            (bool) $smtpProbe->json('connected'),
            'testIntegrationConnection must reject loopback SMTP SSRF host 127.0.0.1'
        );
    }

    public function test_database_backup_service_excludes_protected_tables_and_emits_pgsql_replication_and_setval(): void
    {
        $backupDir = storage_path('app/backups');
        if (! is_dir($backupDir)) {
            @mkdir($backupDir, 0755, true);
        }

        $filepath = $backupDir.DIRECTORY_SEPARATOR.'test_dump_'.Str::random(8).'.sql';
        $this->tempFiles[] = $filepath;

        $service = new DatabaseBackupService;
        $method = new ReflectionMethod(DatabaseBackupService::class, 'generatePhpSqlDump');
        $method->invoke($service, $filepath, 'pgsql');

        $this->assertFileExists($filepath);
        $sql = (string) file_get_contents($filepath);

        $this->assertStringContainsString("SET session_replication_role = 'replica';", $sql);
        $this->assertStringContainsString("SET session_replication_role = 'origin';", $sql);
        $this->assertStringContainsString('-- Skipped protected runtime table: system_backups', $sql);
        $this->assertStringContainsString('-- Skipped protected runtime table: sessions', $sql);
        $this->assertStringContainsString('SELECT setval(pg_get_serial_sequence(', $sql);
        $this->assertStringNotContainsString('INSERT INTO "system_backups"', $sql);
        $this->assertStringNotContainsString('INSERT INTO "sessions"', $sql);
        $this->assertStringNotContainsString('TRUNCATE TABLE "system_backups"', $sql);
        $this->assertStringNotContainsString('TRUNCATE TABLE "sessions"', $sql);
    }

    public function test_carrying_capacity_service_reads_dynamic_policy_settings(): void
    {
        $gov = app(SystemGovernanceService::class);
        $gov->set('policy.hmt_multiplier', 8.5, 'float');
        $gov->set('policy.st_sapi_potong', 1.25, 'float');
        $gov->set('policy.st_kambing', 0.2, 'float');
        $gov->set('policy.st_unggas', 0.02, 'float');

        $service = new CarryingCapacityService($gov);

        $this->assertSame(8.5, $service->getHmtMultiplier());
        $this->assertSame(1.25, $service->getConversionFactor('SAPI_POTONG'));
        $this->assertSame(0.2, $service->getConversionFactor('KAMBING'));
        $this->assertSame(0.02, $service->getConversionFactor('AYAM_POTONG'));

        $kec = Kecamatan::first();
        if ($kec) {
            $result = $service->calculateKecamatan((int) $kec->id, 2026, 3);
            $expectedCapacity = round($result['luas_hmt_ha'] * 8.5, 2);
            $this->assertSame($expectedCapacity, $result['kapasitas_tampung_st']);
        }
    }

    public function test_store_survey_quarterly_persists_zero_and_exact_suspek_sembuh_without_fake_math(): void
    {
        $kec = Kecamatan::where('nama_kecamatan', 'Cilongok')->first() ?? Kecamatan::firstOrFail();
        $desa = Desa::where('kecamatan_id', $kec->id)->firstOrFail();
        $sapi = Komoditas::where('kode', 'SAPI_POTONG')->firstOrFail();
        $pmk = Penyakit::where('kode', 'PMK')->firstOrFail();
        $lsd = Penyakit::where('kode', 'LSD')->firstOrFail();

        $res = $this->actingAs($this->admin)->postJson('/admin/api/survey-quarterly', [
            'nama' => $kec->nama_kecamatan,
            'kode_kec' => $kec->kode_kecamatan,
            'tahun' => 2026,
            'triwulan' => 4,
            'sapi_potong' => 0,
            'pmk' => 10,
            'pmk_suspek' => 2,
            'pmk_sembuh' => 4,
            'pmk_mati' => 1,
            'lsd' => 0,
            'lsd_suspek' => 0,
            'lsd_sembuh' => 0,
            'lsd_mati' => 0,
        ]);

        $res->assertOk()->assertJsonPath('status', 'success');

        $pop = PopulasiTernak::where([
            'desa_id' => $desa->id,
            'komoditas_id' => $sapi->id,
            'tahun' => 2026,
            'triwulan' => 4,
        ])->first();
        $this->assertNotNull($pop);
        $this->assertSame(0, (int) $pop->jumlah_jantan);
        $this->assertSame(0, (int) $pop->jumlah_betina);

        $pmkRow = KasusPenyakit::where([
            'desa_id' => $desa->id,
            'penyakit_id' => $pmk->id,
            'tahun' => 2026,
            'triwulan' => 4,
        ])->first();
        $this->assertNotNull($pmkRow);
        $this->assertSame(10, (int) $pmkRow->kasus_positif);
        $this->assertSame(2, (int) $pmkRow->kasus_suspek);
        $this->assertSame(4, (int) $pmkRow->kasus_sembuh);
        $this->assertSame(1, (int) $pmkRow->kasus_mati);

        $lsdRow = KasusPenyakit::where([
            'desa_id' => $desa->id,
            'penyakit_id' => $lsd->id,
            'tahun' => 2026,
            'triwulan' => 4,
        ])->first();
        $this->assertNotNull($lsdRow);
        $this->assertSame(0, (int) $lsdRow->kasus_positif);
        $this->assertSame(0, (int) $lsdRow->kasus_suspek);
        $this->assertSame(0, (int) $lsdRow->kasus_sembuh);
    }

    public function test_peta_kabupaten_tahun_all_aggregates_multi_year_database_data(): void
    {
        $kec = Kecamatan::firstOrFail();
        $desa = Desa::where('kecamatan_id', $kec->id)->firstOrFail();
        $komoditas = Komoditas::where('kode', 'SAPI_POTONG')->firstOrFail();

        $baselineRes = $this->actingAs($this->staff)
            ->getJson('/api/v1/internal/peta/kabupaten?tahun=all');
        $baselineRes->assertOk()
            ->assertJsonPath('type', 'FeatureCollection')
            ->assertJsonPath('metadata.tahun', 'all');

        $baselineFeature = collect($baselineRes->json('features'))->firstWhere('id', $kec->id);
        $this->assertNotNull($baselineFeature);
        $baselineTotal = (int) ($baselineFeature['properties']['populasi']['total'] ?? 0);

        // Insert isolated future-year rows (within chk_populasi_tahun 2020..2035) across 2 distinct years
        PopulasiTernak::create([
            'desa_id' => $desa->id,
            'komoditas_id' => $komoditas->id,
            'tahun' => 2034,
            'triwulan' => 1,
            'jumlah_jantan' => 120,
            'jumlah_betina' => 80,
        ]);
        PopulasiTernak::create([
            'desa_id' => $desa->id,
            'komoditas_id' => $komoditas->id,
            'tahun' => 2035,
            'triwulan' => 1,
            'jumlah_jantan' => 150,
            'jumlah_betina' => 150,
        ]);

        $afterRes = $this->actingAs($this->staff)
            ->getJson('/api/v1/internal/peta/kabupaten?tahun=all');
        $afterRes->assertOk()->assertJsonPath('metadata.tahun', 'all');

        $afterFeature = collect($afterRes->json('features'))->firstWhere('id', $kec->id);
        $this->assertSame($baselineTotal + 500, (int) ($afterFeature['properties']['populasi']['total'] ?? 0));
    }

    // =========================================================================
    // BATCH 3: PUSKESWAN CS, TOOL MASKING, ZONASI WORST-CASE, RPH COORDS, EWS
    // =========================================================================

    public function test_puskeswan_cs_crud_rbac_and_public_endpoint_ordering_and_whatsapp_url(): void
    {
        $this->actingAs($this->admin)->getJson('/admin/api/puskeswan-cs')->assertStatus(403);
        $this->actingAs($this->admin)->postJson('/admin/api/puskeswan-cs', [
            'nama_puskeswan' => 'Blocked',
            'nama_petugas' => 'Blocked',
            'nomor_whatsapp' => '0811111111',
        ])->assertStatus(403);

        // Clear existing contacts inside transaction for deterministic ordering assertion
        PuskeswanCsContact::query()->delete();

        $inactiveRes = $this->actingAs($this->superadmin)->postJson('/admin/api/puskeswan-cs', [
            'nama_puskeswan' => 'Puskeswan Nonaktif',
            'nama_petugas' => 'Petugas Nonaktif',
            'nomor_whatsapp' => '081100000001',
            'aktif' => false,
            'urutan' => 1,
        ]);
        $inactiveRes->assertStatus(201);

        $secondRes = $this->actingAs($this->superadmin)->postJson('/admin/api/puskeswan-cs', [
            'nama_puskeswan' => 'Puskeswan Kedua',
            'nama_petugas' => 'Drh. Kedua',
            'nomor_whatsapp' => '082200000002',
            'aktif' => true,
            'urutan' => 20,
        ]);
        $secondRes->assertStatus(201);
        $secondId = (int) $secondRes->json('data.id');

        $firstRes = $this->actingAs($this->superadmin)->postJson('/admin/api/puskeswan-cs', [
            'nama_puskeswan' => 'Puskeswan Pertama',
            'nama_petugas' => 'Drh. Pertama',
            'nomor_whatsapp' => '0812-3456-0001',
            'aktif' => true,
            'urutan' => 5,
        ]);
        $firstRes->assertStatus(201)
            ->assertJsonPath('data.whatsapp_url', 'https://wa.me/6281234560001');

        // Superadmin can update
        $this->actingAs($this->superadmin)->putJson("/admin/api/puskeswan-cs/{$secondId}", [
            'nama_petugas' => 'Drh. Kedua Updated',
        ])->assertOk()->assertJsonPath('data.nama_petugas', 'Drh. Kedua Updated');

        // Public endpoint returns only active contacts sorted by urutan ASC with whatsapp_url
        $publicRes = $this->getJson('/api/v1/public/puskeswan-cs');
        $publicRes->assertOk()->assertJsonPath('status', 'success');
        $data = $publicRes->json('data');
        $this->assertCount(2, $data);
        $this->assertSame('Puskeswan Pertama', $data[0]['nama_puskeswan']);
        $this->assertSame('https://wa.me/6281234560001', $data[0]['whatsapp_url']);
        $this->assertSame('Puskeswan Kedua', $data[1]['nama_puskeswan']);

        // Superadmin can delete
        $this->actingAs($this->superadmin)->deleteJson("/admin/api/puskeswan-cs/{$secondId}")->assertOk();
        $this->assertDatabaseMissing('puskeswan_cs_contacts', ['id' => $secondId]);
    }

    public function test_tool_execution_service_preserves_active_cs_hotline_while_masking_private_mobile(): void
    {
        $kec = Kecamatan::firstOrFail();
        $suffix = Str::random(6);
        $puskeswanName = 'UPT Puskeswan Uji Resmi '.$suffix;
        $rphName = 'RPH Uji Privat '.$suffix;

        PuskeswanCsContact::query()->where('nomor_whatsapp', 'like', '%7892%')->update(['aktif' => false]);
        PuskeswanCsContact::create([
            'nama_puskeswan' => $puskeswanName,
            'nama_petugas' => 'CS Resmi',
            'nomor_whatsapp' => '0813-9988-7766',
            'aktif' => true,
            'urutan' => 1,
        ]);

        FasilitasRph::create([
            'kecamatan_id' => $kec->id,
            'nama_rph' => $puskeswanName,
            'tipe_fasilitas' => 'Puskeswan',
            'alamat_lengkap' => 'Jl. Uji Resmi No. 1',
            'status_operasional' => 'Aktif',
            'penanggung_jawab' => 'drh. Officer Privat',
            'nomor_kontak' => '0813-9988-7766',
            'geom_titik' => ['type' => 'Point', 'coordinates' => [109.12, -7.40]],
        ]);

        FasilitasRph::create([
            'kecamatan_id' => $kec->id,
            'nama_rph' => $rphName,
            'tipe_fasilitas' => 'RPH',
            'alamat_lengkap' => 'Jl. Uji Privat No. 2',
            'status_operasional' => 'Aktif',
            'penanggung_jawab' => 'drh. Bambang Privat',
            'nomor_kontak' => '0812-3456-7892',
            'geom_titik' => ['type' => 'Point', 'coordinates' => [109.13, -7.41]],
        ]);

        $toolService = new ToolExecutionService;
        $result = $toolService->executeTool('getFasilitasRph', [
            'nama_kecamatan' => $kec->nama_kecamatan,
            'tipe_fasilitas' => 'Semua',
        ], null);

        $this->assertSame('success', $result['status']);
        $facilities = collect($result['fasilitas']);

        $puskeswan = $facilities->firstWhere('nama_rph', $puskeswanName);
        $rph = $facilities->firstWhere('nama_rph', $rphName);

        $this->assertNotNull($puskeswan);
        $this->assertSame('0813-9988-7766', $puskeswan['nomor_kontak']);
        $this->assertSame('[DISEMBUNYIKAN - HAK AKSES KHUSUS PETUGAS/DINAS]', $puskeswan['penanggung_jawab']);

        $this->assertNotNull($rph);
        $this->assertSame('[DISEMBUNYIKAN - HAK AKSES KHUSUS PETUGAS/DINAS]', $rph['nomor_kontak']);
        $this->assertSame('[DISEMBUNYIKAN - HAK AKSES KHUSUS PETUGAS/DINAS]', $rph['penanggung_jawab']);
    }

    public function test_public_zonasi_ranks_worst_severity_across_diseases_same_timestamp_and_includes_tahun(): void
    {
        $kec = Kecamatan::firstOrFail();
        $pmk = Penyakit::where('kode', 'PMK')->firstOrFail();
        $lsd = Penyakit::where('kode', 'LSD')->firstOrFail();
        $sharedTimestamp = now();

        ZonaSnapshotKecamatan::updateOrCreate(
            ['kecamatan_id' => $kec->id, 'penyakit_id' => $pmk->id, 'tahun' => 2098, 'triwulan' => 4],
            ['status_zona' => 'MERAH', 'total_kasus_aktif' => 15, 'waktu_kalkulasi' => $sharedTimestamp]
        );
        ZonaSnapshotKecamatan::updateOrCreate(
            ['kecamatan_id' => $kec->id, 'penyakit_id' => $lsd->id, 'tahun' => 2098, 'triwulan' => 4],
            ['status_zona' => 'HIJAU', 'total_kasus_aktif' => 0, 'waktu_kalkulasi' => $sharedTimestamp]
        );

        $res = $this->getJson('/api/v1/public/zonasi');
        $res->assertOk()
            ->assertJsonPath('type', 'FeatureCollection')
            ->assertJsonPath('metadata.tahun', 2098);

        $feature = collect($res->json('features'))->firstWhere('id', $kec->id);
        $this->assertNotNull($feature);
        $this->assertSame('MERAH', $feature['properties']['status_zona']);
        $this->assertSame(2098, $feature['properties']['tahun']);
    }

    public function test_pasar_hewan_cilongok_absent_and_verified_facility_coordinates_present(): void
    {
        $res = $this->getJson('/api/v1/public/rph');
        $res->assertOk()->assertJsonPath('type', 'FeatureCollection');

        $features = collect($res->json('features'));
        $this->assertFalse(
            $features->contains(fn (array $f): bool => str_contains(strtolower((string) ($f['properties']['nama_rph'] ?? '')), 'pasar hewan cilongok')),
            'Pasar Hewan Cilongok must not exist in /api/v1/public/rph'
        );

        $expectedCoords = [
            'Pasar Hewan Ajibarang' => [109.07420, -7.40690],
            'Pasar Hewan Sokaraja' => [109.28810, -7.45810],
            'UPT Puskeswan Banyumas' => [109.29830, -7.51860],
            'UPT Puskeswan Cilongok' => [109.12119, -7.40444],
        ];

        foreach ($expectedCoords as $name => [$expectedLng, $expectedLat]) {
            $match = $features->first(fn (array $f): bool => str_contains((string) ($f['properties']['nama_rph'] ?? ''), $name));
            $this->assertNotNull($match, "Expected facility '{$name}' to exist in /api/v1/public/rph");

            $coords = $match['geometry']['coordinates'] ?? null;
            $this->assertIsArray($coords);
            $this->assertEqualsWithDelta($expectedLng, (float) $coords[0], 0.001, "Longitude mismatch for {$name}");
            $this->assertEqualsWithDelta($expectedLat, (float) $coords[1], 0.001, "Latitude mismatch for {$name}");
        }
    }

    public function test_ambang_merah_min_is_persisted_and_enforced_strictly_greater_than_ambang_kuning_maks(): void
    {
        $kode = 'TEST_EWS_'.strtoupper(Str::random(5));

        // Create rejected when ambang_merah_min <= ambang_kuning_maks
        $this->actingAs($this->superadmin)->postJson('/admin/api/diseases', [
            'kode' => $kode,
            'nama' => 'Penyakit Uji Ambang',
            'tingkat_bahaya' => 'Tinggi',
            'ambang_kuning_maks' => 5,
            'ambang_merah_min' => 5,
        ])->assertStatus(422)->assertJsonValidationErrors(['ambang_merah_min']);

        // Create succeeds when ambang_merah_min > ambang_kuning_maks
        $createRes = $this->actingAs($this->superadmin)->postJson('/admin/api/diseases', [
            'kode' => $kode,
            'nama' => 'Penyakit Uji Ambang',
            'tingkat_bahaya' => 'Tinggi',
            'ambang_kuning_maks' => 5,
            'ambang_merah_min' => 9,
            'jendela_hari_aktif' => 14,
        ]);
        $createRes->assertStatus(201)
            ->assertJsonPath('data.parameter_zonasi.ambang_kuning_maks', 5)
            ->assertJsonPath('data.parameter_zonasi.ambang_merah_min', 9);

        $diseaseId = (int) $createRes->json('data.id');
        $paramId = (int) $createRes->json('data.parameter_zonasi.id');

        // Update rejected when ambang_merah_min <= ambang_kuning_maks
        $this->actingAs($this->superadmin)->putJson("/admin/api/diseases/{$diseaseId}", [
            'ambang_kuning_maks' => 10,
            'ambang_merah_min' => 10,
        ])->assertStatus(422)->assertJsonValidationErrors(['ambang_merah_min']);

        // Update succeeds and persists ambang_merah_min
        $this->actingAs($this->superadmin)->putJson("/admin/api/diseases/{$diseaseId}", [
            'ambang_kuning_maks' => 10,
            'ambang_merah_min' => 15,
        ])->assertOk()->assertJsonPath('data.parameter_zonasi.ambang_merah_min', 15);

        $this->assertDatabaseHas('parameter_zonasi', [
            'id' => $paramId,
            'ambang_kuning_maks' => 10,
            'ambang_merah_min' => 15,
        ]);

        // EWS parameter endpoint also enforces ambang_merah_min > ambang_kuning_maks
        $this->actingAs($this->admin)->putJson('/api/v1/internal/admin/ews/parameter', [
            'id' => $paramId,
            'ambang_kuning_maks' => 6,
            'ambang_merah_min' => 6,
        ])->assertStatus(422)->assertJsonValidationErrors(['ambang_merah_min']);

        $this->actingAs($this->admin)->putJson('/api/v1/internal/admin/ews/parameter', [
            'id' => $paramId,
            'ambang_kuning_maks' => 6,
            'ambang_merah_min' => 11,
        ])->assertOk();

        $this->assertSame(11, (int) ParameterZonasi::findOrFail($paramId)->ambang_merah_min);
    }
}
