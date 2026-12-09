<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ChatbotConversation;
use App\Models\ChatbotMessage;
use App\Models\PuskeswanCsContact;
use App\Models\UatSubmission;
use App\Models\User;
use App\Services\Chatbot\ToolExecutionService;
use App\Services\Chatbot\Tools\GeospatialVeterinaryTools;
use App\Services\PermissionService;
use App\Services\SystemGovernanceService;
use App\Services\UatService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

final class UnifiedAuditRemediationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        (new PermissionService)->clearPermissionCache();

        if (class_exists(SystemGovernanceService::class)) {
            app(SystemGovernanceService::class)->setMaintenance(false);
        }
    }

    protected function tearDown(): void
    {
        Cache::flush();
        (new PermissionService)->clearPermissionCache();

        parent::tearDown();
    }

    private function createActiveUser(string $role, ?string $password = 'RemediationPass123!'): User
    {
        $suffix = Str::lower(Str::random(8));

        return User::factory()->create([
            'name' => ucfirst($role).' Remed '.$suffix,
            'nama' => ucfirst($role).' Remed '.$suffix,
            'email' => "remed.{$role}.{$suffix}@banyumaskab.go.id",
            'role' => $role,
            'password' => Hash::make($password ?? 'RemediationPass123!'),
            'email_verified_at' => now(),
            'aktif' => true,
        ]);
    }

    // =========================================================================
    // 1. OPAQUE URL ROUTES & HIDE LEGACY PATHS (SEC-26)
    // =========================================================================

    public function test_opaque_portal_routes_work_and_hide_legacy_paths_returns_404(): void
    {
        $password = 'OpaquePass#2026!';
        $superadmin = $this->createActiveUser('superadmin', $password);
        $staff = $this->createActiveUser('staff', $password);

        // Guest renders opaque login
        $this->get('/p/tv-8f4a2c')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Internal/Login', false));

        // Opaque auth logs in superadmin and redirects to opaque admin shell (/p/tv-8f4a2c/ruang)
        $loginResponse = $this->post('/p/tv-8f4a2c/auth', [
            'email' => $superadmin->email,
            'password' => $password,
        ]);
        $loginResponse->assertRedirect('/p/tv-8f4a2c/ruang');
        $this->assertAuthenticatedAs($superadmin);

        // Opaque authenticated shells render cleanly
        $this->actingAs($superadmin)
            ->get('/p/tv-8f4a2c/ruang')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Internal/AdminPortal', false));

        $this->actingAs($superadmin)
            ->get('/p/tv-8f4a2c/peta')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Internal/DinasPortal', false));

        $this->actingAs($superadmin)
            ->get('/p/tv-8f4a2c/eksekutif')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Dinas/Dashboard', false));

        $this->actingAs($superadmin)
            ->get('/p/tv-8f4a2c/evaluasi')
            ->assertOk();

        $this->actingAs($superadmin)
            ->get('/p/tv-8f4a2c/audit')
            ->assertOk();

        // Hide legacy paths -> legacy login/welcome/portal shells return 404
        config(['portal.hide_legacy_paths' => true]);

        Auth::logout();
        $this->flushSession();

        $this->get('/internal/login')->assertNotFound();
        $this->post('/login', [
            'email' => $staff->email,
            'password' => $password,
        ])->assertNotFound();
        $this->get('/welcome')->assertNotFound();

        $this->actingAs($superadmin)->get('/internal/admin')->assertNotFound();
        $this->actingAs($staff)->get('/internal/dinas')->assertNotFound();
        $this->actingAs($staff)->get('/dinas/dashboard')->assertNotFound();
    }

    // =========================================================================
    // 2. SUBDOMAIN ROOT LOGIN & MAINTENANCE BYPASS (F1, F2)
    // =========================================================================

    public function test_subdomain_root_renders_internal_login_and_bypasses_maintenance_with_opaque_login(): void
    {
        config(['portal.staff_subdomain' => 'staf.ternakverse.test']);

        // Subdomain root renders Internal/Login for guest
        $this->get('http://staf.ternakverse.test/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Internal/Login', false));

        // Activate maintenance mode
        $governance = app(SystemGovernanceService::class);
        $governance->setMaintenance(true, 'Pemeliharaan Terencana Audit', '2026-12-31 23:00:00');

        try {
            // Regular public landing page is blocked with 503
            $this->get('http://localhost/')->assertStatus(503);

            // Opaque login entry bypasses maintenance mode (F1)
            $this->get('http://localhost/p/tv-8f4a2c')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('Internal/Login', false));

            // Subdomain root login bypasses maintenance mode (F2)
            $this->get('http://staf.ternakverse.test/')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('Internal/Login', false));
        } finally {
            $governance->setMaintenance(false);
        }
    }

    // =========================================================================
    // 3. ROTATE PRODUCTION PASSWORDS ARTISAN COMMAND
    // =========================================================================

    public function test_rotate_production_passwords_command_rotates_hashes_tokens_sessions_and_audits(): void
    {
        $canonicalEmail = 'superadmin@banyumaskab.go.id';
        $canonicalUser = User::query()
            ->whereRaw('LOWER(email) = ?', [$canonicalEmail])
            ->first();

        if (! $canonicalUser) {
            $canonicalUser = User::factory()->create([
                'name' => 'Super Administrator Banyumas',
                'nama' => 'Super Administrator Banyumas',
                'email' => $canonicalEmail,
                'role' => 'superadmin',
                'password' => Hash::make('OldSeedPassword123!'),
                'remember_token' => Str::random(60),
                'aktif' => true,
            ]);
        }

        $oldPasswordHash = (string) $canonicalUser->password;
        $oldRememberToken = (string) ($canonicalUser->remember_token ?? '');

        $hasSessionsTable = Schema::hasTable('sessions') && Schema::hasColumn('sessions', 'user_id');
        if ($hasSessionsTable) {
            DB::table('sessions')->insert([
                'id' => 'remed_sess_'.Str::random(24),
                'user_id' => $canonicalUser->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'RemediationTestAgent/1.0',
                'payload' => base64_encode('a:0:{}'),
                'last_activity' => time(),
            ]);
            $this->assertGreaterThan(
                0,
                DB::table('sessions')->where('user_id', $canonicalUser->id)->count()
            );
        }

        $exitCode = Artisan::call('ternakverse:rotate-production-passwords', ['--json' => true]);
        $this->assertSame(0, $exitCode);

        $decoded = json_decode(trim(Artisan::output()), true);
        $this->assertIsArray($decoded);
        $this->assertContains($decoded['status'] ?? null, ['ok', 'partial']);
        $this->assertNotEmpty($decoded['accounts'] ?? []);

        $rotatedEntry = collect($decoded['accounts'])
            ->first(fn (array $item): bool => strtolower((string) ($item['email'] ?? '')) === $canonicalEmail);
        $this->assertNotNull($rotatedEntry, 'Canonical superadmin must appear in rotated accounts JSON output.');

        $freshUser = $canonicalUser->fresh();
        $this->assertNotNull($freshUser);
        $this->assertNotSame($oldPasswordHash, $freshUser->password);
        $this->assertTrue(Hash::check((string) $rotatedEntry['password'], (string) $freshUser->password));
        $this->assertNotSame($oldRememberToken, (string) $freshUser->remember_token);
        $this->assertSame(60, strlen((string) $freshUser->remember_token));

        if ($hasSessionsTable) {
            $this->assertSame(
                0,
                DB::table('sessions')->where('user_id', $canonicalUser->id)->count(),
                'DB sessions for rotated user must be revoked.'
            );
        }

        if (Schema::hasTable('audit_logs')) {
            $this->assertTrue(
                AuditLog::query()
                    ->where('action', 'PRODUCTION_PASSWORD_ROTATED')
                    ->where('table_name', 'users')
                    ->where('record_id', $canonicalUser->id)
                    ->exists(),
                'PRODUCTION_PASSWORD_ROTATED audit log must be recorded.'
            );
        }
    }

    // =========================================================================
    // 4. SUPERADMIN SELF-DELETE, INACTIVE USER, FORGED SESSION ROLE (RECHK-01)
    // =========================================================================

    public function test_superadmin_self_delete_blocked_inactive_user_rejected_and_forged_session_role_cleared(): void
    {
        $password = 'SuperSecret#2026!';
        $superadmin = $this->createActiveUser('superadmin', $password);

        // SuperAdmin self-delete blocked on DELETE /settings/profile with 403
        $this->actingAs($superadmin)
            ->delete('/settings/profile', [
                'password' => $password,
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $superadmin->id]);

        // Inactive user rejected by EnsureUserActive on /settings/profile (JSON & Web)
        $inactiveUser = User::factory()->create([
            'name' => 'Inactive Officer',
            'nama' => 'Inactive Officer',
            'email' => 'remed.inactive.'.Str::lower(Str::random(8)).'@banyumaskab.go.id',
            'role' => 'staff',
            'password' => Hash::make($password),
            'email_verified_at' => now(),
            'aktif' => false,
        ]);

        $this->actingAs($inactiveUser)
            ->getJson('/settings/profile')
            ->assertForbidden()
            ->assertJson([
                'status' => 'error',
                'error_code' => 'ACCOUNT_INACTIVE',
            ]);
        $this->assertGuest();

        $this->actingAs($inactiveUser)
            ->get('/settings/profile')
            ->assertRedirect()
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        // Forged authenticated_role session key without active user is ignored and cleared on / and /p/tv-8f4a2c (RECHK-01)
        $publicResponse = $this->withSession([
            'authenticated_role' => 'superadmin',
            'authenticated_email' => 'forged@banyumaskab.go.id',
        ])->get('/');

        $publicResponse->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Public/Portal', false))
            ->assertSessionMissing('authenticated_role');

        $opaqueResponse = $this->withSession([
            'authenticated_role' => 'superadmin',
            'authenticated_email' => 'forged@banyumaskab.go.id',
        ])->get('/p/tv-8f4a2c');

        $opaqueResponse->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Internal/Login', false))
            ->assertSessionMissing('authenticated_role');
    }

    // =========================================================================
    // 5. UAT SIGNED RECEIPT PDF WITHOUT IP/UA LEAKAGE & IDOR BLOCK (SEC-03)
    // =========================================================================

    public function test_uat_signed_receipt_pdf_returns_pdf_without_ip_or_ua_and_unsigned_success_hides_submission(): void
    {
        $testCases = [];
        for ($i = 1; $i <= 10; $i++) {
            $testCases[] = [
                'code' => sprintf('TC-%03d', $i),
                'result' => 'passed',
                'notes' => 'Terverifikasi otomatis.',
            ];
        }

        $uatService = app(UatService::class);
        $secretIp = '203.0.113.77';
        $secretUa = 'UniqueAuditAgent/9.9.9-SecretUA';

        /** @var UatSubmission $submission */
        $submission = $uatService->storeSubmission([
            'respondent_name' => 'drh. Ratna Sari Audit',
            'organization' => 'Puskeswan Sokaraja',
            'tester_role' => 'dokter_hewan',
            'devices' => ['laptop'],
            'browser' => 'chrome',
            'test_results' => $testCases,
            'sus_answers' => [1 => 5, 2 => 1, 3 => 5, 4 => 1, 5 => 5, 6 => 1, 7 => 5, 8 => 1, 9 => 5, 10 => 1],
            'go_live_recommendation' => 'go_live_ready',
            'technical_findings' => 'Tidak ada kendala.',
            'development_feedback' => 'Siap rilis.',
        ], $secretIp, $secretUa);

        // Unsigned /uat/success/{id} hides submission from unauthenticated guest (IDOR prevented)
        $this->get("/uat/success/{$submission->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/UatSuccess', false)
                ->where('submission', null)
                ->where('pdf_download_url', null)
            );

        // Signed/encrypted receipt PDF download returns 200 application/pdf with no IP/UA leakage
        $token = Crypt::encryptString((string) $submission->id);
        $signedPdfUrl = URL::temporarySignedRoute('uat.receipt.pdf', now()->addHours(2), ['token' => $token]);

        // Unsigned receipt PDF route must be rejected with 403
        $this->get('/uat/receipt/'.urlencode($token).'/pdf')->assertForbidden();

        $pdfResponse = $this->get($signedPdfUrl);
        $pdfResponse->assertOk();
        $this->assertStringContainsString(
            'application/pdf',
            (string) $pdfResponse->headers->get('Content-Type')
        );

        $tempPdfPath = null;
        try {
            if ($pdfResponse->baseResponse instanceof BinaryFileResponse) {
                $tempPdfPath = $pdfResponse->baseResponse->getFile()->getPathname();
                $binary = (string) file_get_contents($tempPdfPath);
                $this->assertStringStartsWith('%PDF', $binary);
                $this->assertStringNotContainsString($secretIp, $binary);
                $this->assertStringNotContainsString($secretUa, $binary);
            }

            // Also verify rendered HTML for public receipt omits IP/UA PII completely
            $submission->load(['devices', 'testResults', 'susResponses']);
            $renderMethod = new ReflectionMethod(UatService::class, 'renderSingleSubmissionPdfHtml');
            $renderedHtml = (string) $renderMethod->invoke($uatService, $submission, true);
            $this->assertStringNotContainsString($secretIp, $renderedHtml);
            $this->assertStringNotContainsString($secretUa, $renderedHtml);
        } finally {
            if ($tempPdfPath !== null && is_file($tempPdfPath)) {
                @unlink($tempPdfPath);
            }
        }
    }

    // =========================================================================
    // 6. STAFF ROLE KUGI & ISO XML EXPORT ACCESS (SEC-13)
    // =========================================================================

    public function test_staff_role_receives_200_on_kugi_and_iso_xml_export_endpoints(): void
    {
        $staff = $this->createActiveUser('staff');

        $kugiResponse = $this->actingAs($staff)
            ->getJson('/api/v1/internal/admin/geospasial/ekspor-kugi');
        $kugiResponse->assertOk()
            ->assertJsonPath('type', 'FeatureCollection')
            ->assertJsonStructure(['type', 'name', 'crs', 'features']);

        $this->actingAs($staff)
            ->getJson('/api/v1/internal/admin/kugi/export')
            ->assertOk()
            ->assertJsonPath('type', 'FeatureCollection');

        $isoResponse = $this->actingAs($staff)
            ->get('/api/v1/internal/admin/geospasial/metadata-iso?tipe=PETERNAKAN');
        $isoResponse->assertOk();
        $this->assertStringContainsString(
            'application/xml',
            (string) $isoResponse->headers->get('Content-Type')
        );

        $this->actingAs($staff)
            ->get('/api/v1/internal/admin/iso-xml/export?tipe=PETERNAKAN')
            ->assertOk();
    }

    // =========================================================================
    // 7. PRODUKSI PAGE-1 PAYLOAD SIZE & NO KECAMATAN.GEOM LEAKAGE (FUNC-18)
    // =========================================================================

    public function test_admin_produksi_page_one_is_lightweight_and_excludes_kecamatan_geom(): void
    {
        $admin = $this->createActiveUser('admin');

        $response = $this->actingAs($admin)
            ->getJson('/api/v1/internal/admin/produksi?page=1');

        $response->assertOk();

        $rawBody = (string) $response->getContent();
        $this->assertLessThan(
            100000,
            strlen($rawBody),
            'GET /api/v1/internal/admin/produksi page-1 response body must stay under 100,000 bytes.'
        );

        $rows = $response->json('data');
        $this->assertIsArray($rows);

        foreach ($rows as $row) {
            $kecamatan = $row['desa']['kecamatan'] ?? null;
            if (is_array($kecamatan)) {
                $this->assertArrayNotHasKey(
                    'geom',
                    $kecamatan,
                    'Produksi listing must not serialize heavy kecamatan.geom polygon payload.'
                );
            }
        }
    }

    // =========================================================================
    // 8. CHATBOT OWNERSHIP, NON-POSTGIS RPH TOOL, AND PII MASKING (SEC-04, F6, F4, RECHK-05)
    // =========================================================================

    public function test_chatbot_feedback_authorization_for_anonymous_and_authenticated_conversations(): void
    {
        // A. Anonymous conversation allows feedback with valid X-Session-Token header
        $anonConvId = (string) Str::uuid();
        $anonToken = 'anon_valid_token_'.Str::random(24);
        ChatbotConversation::create([
            'id' => $anonConvId,
            'user_id' => null,
            'session_token' => $anonToken,
            'title' => 'Percakapan Anonim',
            'last_active_at' => now(),
        ]);
        $anonMessage = ChatbotMessage::create([
            'conversation_id' => $anonConvId,
            'role' => 'assistant',
            'content' => 'Ringkasan zonasi Banyumas.',
            'created_at' => now(),
        ]);

        $this->withHeaders(['X-Session-Token' => $anonToken])
            ->postJson('/api/v1/chatbot/feedback', [
                'message_id' => $anonMessage->id,
                'rating' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        // B. Authenticated conversation rejects another user AND rejects anonymous session_token (SEC-04, F6)
        $owner = $this->createActiveUser('staff');
        $otherUser = $this->createActiveUser('staff');

        $authConvId = (string) Str::uuid();
        $leakedToken = 'auth_conv_token_'.Str::random(24);
        ChatbotConversation::create([
            'id' => $authConvId,
            'user_id' => $owner->id,
            'session_token' => $leakedToken,
            'title' => 'Percakapan Internal Petugas',
            'last_active_at' => now(),
        ]);
        $authMessage = ChatbotMessage::create([
            'conversation_id' => $authConvId,
            'role' => 'assistant',
            'content' => 'Laporan internal populasi kecamatan.',
            'created_at' => now(),
        ]);

        // Another authenticated user -> 403
        $this->actingAs($otherUser)
            ->postJson('/api/v1/chatbot/feedback', [
                'message_id' => $authMessage->id,
                'rating' => -1,
                'session_token' => $leakedToken,
            ])
            ->assertForbidden();

        // Anonymous caller even with matching session_token -> 403
        $this->withHeaders(['X-Session-Token' => $leakedToken])
            ->postJson('/api/v1/chatbot/feedback', [
                'message_id' => $authMessage->id,
                'rating' => -1,
                'session_token' => $leakedToken,
            ])
            ->assertForbidden();

        // Conversation owner -> 200
        $this->actingAs($owner)
            ->postJson('/api/v1/chatbot/feedback', [
                'message_id' => $authMessage->id,
                'rating' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');
    }

    public function test_non_postgis_get_fasilitas_rph_tool_returns_results_without_error(): void
    {
        $result = GeospatialVeterinaryTools::getFasilitasRph([
            'tipe_fasilitas' => 'RPH',
            'latitude' => -7.4243,
            'longitude' => 109.2391,
            'radius_km' => 50,
        ]);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('fasilitas', $result);
        $this->assertArrayHasKey('total_ditemukan', $result);
        $this->assertGreaterThan(0, (int) $result['total_ditemukan']);
    }

    public function test_tool_execution_service_mask_pii_masks_private_mobile_and_preserves_active_puskeswan_hotline(): void
    {
        $activeContact = PuskeswanCsContact::query()->aktif()->first();
        if (! $activeContact) {
            $activeContact = PuskeswanCsContact::create([
                'nama_puskeswan' => 'Puskeswan Purwokerto Audit',
                'nama_petugas' => 'Petugas CS',
                'nomor_whatsapp' => '0811-2600-9911',
                'aktif' => true,
                'urutan' => 1,
            ]);
        }

        $officialHotline = (string) $activeContact->nomor_whatsapp;
        $privatePhone = '+62812.3456.7899';

        $service = app(ToolExecutionService::class);
        $method = new ReflectionMethod(ToolExecutionService::class, 'applyRbacAndMaskPii');

        /** @var array<string, mixed> $masked */
        $masked = $method->invoke($service, [
            'catatan' => "Hubungi peternak di {$privatePhone} atau hotline resmi CS Puskeswan {$officialHotline}.",
            'nomor_kontak' => $officialHotline,
            'no_hp' => $privatePhone,
        ], null);

        $this->assertStringNotContainsString($privatePhone, (string) $masked['catatan']);
        $this->assertStringContainsString('[NOMOR KONTAK DISEMBUNYIKAN]', (string) $masked['catatan']);
        $this->assertStringContainsString($officialHotline, (string) $masked['catatan']);
        $this->assertSame($officialHotline, $masked['nomor_kontak']);
        $this->assertSame('[DISEMBUNYIKAN - HAK AKSES KHUSUS PETUGAS/DINAS]', $masked['no_hp']);
    }

    // =========================================================================
    // 9. GOVERNANCE: ANTI-SELF-LOCKOUT, 503 XSS ESCAPING, THEMATIC FASILITAS, CONVERSION FACTORS
    // =========================================================================

    public function test_governance_ip_whitelist_anti_self_lockout_and_503_escaping_and_thematic_and_state(): void
    {
        $superadmin = $this->createActiveUser('superadmin');

        // A. IP whitelist anti-self-lockout returns 422 when operator IP is omitted (SEC-11)
        if (Schema::hasTable('ip_access_rules')) {
            DB::table('ip_access_rules')
                ->whereIn('rule_type', ['whitelist', 'allow'])
                ->update(['is_active' => false]);
        }

        $this->actingAs($superadmin)
            ->postJson('/admin/api/governance/ip-rules', [
                'ip_address' => '198.51.100.10',
                'rule_type' => 'whitelist',
                'description' => 'Whitelist tanpa IP operator',
                'is_active' => true,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ip_address']);

        // B. 503 maintenance view escapes <script> payload in scheduled_end (SEC-14)
        $xssPayload = '<script>alert("xss")</script>';
        $rendered503 = view('errors.503', [
            'message' => 'Pemeliharaan sistem berlangsung.',
            'scheduledEnd' => $xssPayload,
        ])->render();

        $this->assertStringNotContainsString($xssPayload, $rendered503);
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', $rendered503);

        // C. Thematic fasilitas recalculate returns 200 & upsert with id: null succeeds (FUNC-07)
        $this->actingAs($superadmin)
            ->postJson('/admin/api/governance/thematic-intervals/recalculate', [
                'kategori' => 'fasilitas',
                'method' => 'quantile',
                'classes' => 4,
                'apply' => false,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->actingAs($superadmin)
            ->putJson('/admin/api/governance/thematic-intervals', [
                'id' => null,
                'kategori' => 'fasilitas',
                'tier' => 1,
                'label' => 'Fasilitas Sangat Rendah',
                'min_value' => 0,
                'max_value' => 2,
                'color_hex' => '#10B981',
                'satuan' => 'unit',
                'calculation_mode' => 'manual',
                'is_active' => true,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        // D. indexState() returns conversion_factors including hmt_multiplier (FUNC-08)
        $stateResponse = $this->actingAs($superadmin)
            ->getJson('/admin/api/governance/state');

        $stateResponse->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonStructure([
                'status',
                'data' => [
                    'conversion_factors' => [
                        'conversion_st_sapi',
                        'conversion_st_kambing',
                        'conversion_st_unggas',
                        'hmt_multiplier',
                    ],
                ],
            ]);

        $this->assertIsNumeric($stateResponse->json('data.conversion_factors.hmt_multiplier'));
    }

    // =========================================================================
    // 10. PUBLIC PUSKESWAN CS CONTACTS (FUNC-17)
    // =========================================================================

    public function test_public_puskeswan_cs_endpoint_returns_seeded_active_contacts(): void
    {
        $response = $this->getJson('/api/v1/public/puskeswan-cs');

        $response->assertOk()
            ->assertJsonPath('status', 'success');

        $contacts = $response->json('data');
        $this->assertIsArray($contacts);
        $this->assertGreaterThanOrEqual(
            5,
            count($contacts),
            'Public /api/v1/public/puskeswan-cs must return at least 5 seeded active Puskeswan CS contacts.'
        );
    }
}
