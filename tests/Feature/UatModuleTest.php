<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\UatSubmission;
use App\Models\User;
use App\Services\SystemGovernanceService;
use App\Services\UatService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class UatModuleTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superadmin;

    protected User $admin;

    protected User $adminDinas;

    protected User $stakeholder;

    protected UatService $uatService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->uatService = app(UatService::class);

        // Pastikan mode pemeliharaan tidak aktif selama eksekusi pengujian
        if (class_exists(SystemGovernanceService::class)) {
            app(SystemGovernanceService::class)->setMaintenance(false);
        }

        // Siapkan akun pengguna pengujian dengan peran RBAC yang beragam
        $this->superadmin = User::firstOrCreate(
            ['email' => 'superadmin.uattest@banyumaskab.go.id'],
            [
                'name' => 'Super Administrator UAT Test',
                'nama' => 'Super Administrator UAT Test',
                'role' => 'superadmin',
                'password' => bcrypt('UatTestPassword123!'),
                'aktif' => true,
            ]
        );

        $this->admin = User::firstOrCreate(
            ['email' => 'admin.uattest@banyumaskab.go.id'],
            [
                'name' => 'Admin Teknis UAT Test',
                'nama' => 'Admin Teknis UAT Test',
                'role' => 'admin',
                'password' => bcrypt('UatTestPassword123!'),
                'aktif' => true,
            ]
        );

        $this->adminDinas = User::firstOrCreate(
            ['email' => 'admindinas.uattest@banyumaskab.go.id'],
            [
                'name' => 'Admin Dinas UAT Test',
                'nama' => 'Admin Dinas UAT Test',
                'role' => 'admin_dinas',
                'password' => bcrypt('UatTestPassword123!'),
                'aktif' => true,
            ]
        );

        $this->stakeholder = User::firstOrCreate(
            ['email' => 'stakeholder.uattest@banyumaskab.go.id'],
            [
                'name' => 'Stakeholder UAT Test',
                'nama' => 'Stakeholder UAT Test',
                'role' => 'stakeholder',
                'password' => bcrypt('UatTestPassword123!'),
                'aktif' => true,
            ]
        );
    }

    protected function tearDown(): void
    {
        // Bersihkan berkas laporan sementara yang dihasilkan selama pengujian
        $reportsDir = storage_path('app/private/reports');
        if (is_dir($reportsDir)) {
            $files = glob("{$reportsDir}/uat-*.*") ?: [];
            foreach ($files as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
        }

        parent::tearDown();
    }

    // =========================================================================
    // SECTION 1: UNIT TEST RUMUS FORMULA SYSTEM USABILITY SCALE (SUS)
    // =========================================================================

    public function test_sus_scoring_all_threes_produces_score_50_and_grade_ok(): void
    {
        $answers = array_fill(1, 10, 3);
        $result = $this->uatService->calculateSus($answers);

        $this->assertSame(50.0, $result['score']);
        $this->assertSame('OK', $result['grade']);
        $this->assertCount(10, $result['contributions']);
        $this->assertSame(20.0, array_sum($result['contributions']));

        foreach ($result['contributions'] as $q => $contrib) {
            $this->assertSame(2.0, $contrib, "Kontribusi pertanyaan {$q} harus bernilai 2.0");
        }
    }

    public function test_sus_scoring_all_fives_produces_score_50(): void
    {
        $answers = array_fill(1, 10, 5);
        $result = $this->uatService->calculateSus($answers);

        $this->assertSame(50.0, $result['score']);
        $this->assertSame('OK', $result['grade']);
        $this->assertSame(20.0, array_sum($result['contributions']));

        // Ganjil: 5 - 1 = 4; Genap: 5 - 5 = 0
        for ($q = 1; $q <= 10; $q++) {
            $expected = ($q % 2 !== 0) ? 4.0 : 0.0;
            $this->assertSame($expected, $result['contributions'][$q]);
        }
    }

    public function test_sus_scoring_all_ones_produces_score_50(): void
    {
        $answers = array_fill(1, 10, 1);
        $result = $this->uatService->calculateSus($answers);

        $this->assertSame(50.0, $result['score']);
        $this->assertSame('OK', $result['grade']);
        $this->assertSame(20.0, array_sum($result['contributions']));

        // Ganjil: 1 - 1 = 0; Genap: 5 - 1 = 4
        for ($q = 1; $q <= 10; $q++) {
            $expected = ($q % 2 !== 0) ? 0.0 : 4.0;
            $this->assertSame($expected, $result['contributions'][$q]);
        }
    }

    public function test_sus_scoring_odd_five_even_one_produces_score_100_and_best_imaginable(): void
    {
        $answers = [
            1 => 5, 2 => 1,
            3 => 5, 4 => 1,
            5 => 5, 6 => 1,
            7 => 5, 8 => 1,
            9 => 5, 10 => 1,
        ];

        $result = $this->uatService->calculateSus($answers);

        $this->assertSame(100.0, $result['score']);
        $this->assertSame('Best Imaginable', $result['grade']);
        $this->assertSame(40.0, array_sum($result['contributions']));

        foreach ($result['contributions'] as $q => $contrib) {
            $this->assertSame(4.0, $contrib, "Pertanyaan {$q} harus memiliki kontribusi maksimal 4.0");
        }
    }

    public function test_sus_scoring_odd_one_even_five_produces_score_0_and_grade_poor(): void
    {
        $answers = [
            1 => 1, 2 => 5,
            3 => 1, 4 => 5,
            5 => 1, 6 => 5,
            7 => 1, 8 => 5,
            9 => 1, 10 => 5,
        ];

        $result = $this->uatService->calculateSus($answers);

        $this->assertSame(0.0, $result['score']);
        $this->assertSame('Poor', $result['grade']);
        $this->assertSame(0.0, array_sum($result['contributions']));

        foreach ($result['contributions'] as $q => $contrib) {
            $this->assertSame(0.0, $contrib, "Pertanyaan {$q} harus memiliki kontribusi minimal 0.0");
        }
    }

    public function test_sus_scoring_intermediate_cases_yields_expected_grades_good_and_excellent(): void
    {
        // Kasus Grade 'Good' (Skor 70.0):
        // Ganjil semua 4 (kontribusi 3 x 5 = 15)
        // Genap 2, 4, 6 nilai 2 (kontribusi 3 x 3 = 9), 8, 10 nilai 3 (kontribusi 2 x 2 = 4) => total kontribusi = 28 * 2.5 = 70.0
        $goodAnswers = [
            1 => 4, 2 => 2,
            3 => 4, 4 => 2,
            5 => 4, 6 => 2,
            7 => 4, 8 => 3,
            9 => 4, 10 => 3,
        ];
        $goodResult = $this->uatService->calculateSus($goodAnswers);
        $this->assertSame(70.0, $goodResult['score']);
        $this->assertSame('Good', $goodResult['grade']);

        // Kasus Grade 'Excellent' (Skor 75.0):
        // Ganjil semua 4 (kontribusi 15)
        // Genap semua 2 (kontribusi 15) => total kontribusi = 30 * 2.5 = 75.0
        $excellentAnswers = [
            1 => 4, 2 => 2,
            3 => 4, 4 => 2,
            5 => 4, 6 => 2,
            7 => 4, 8 => 2,
            9 => 4, 10 => 2,
        ];
        $excellentResult = $this->uatService->calculateSus($excellentAnswers);
        $this->assertSame(75.0, $excellentResult['score']);
        $this->assertSame('Excellent', $excellentResult['grade']);
    }

    public function test_sus_scoring_handles_zero_indexed_answers_and_clamps_out_of_bounds_values(): void
    {
        // Masukan berbasis indeks 0..9
        $zeroIndexed = [5, 1, 5, 1, 5, 1, 5, 1, 5, 1];
        $result = $this->uatService->calculateSus($zeroIndexed);
        $this->assertSame(100.0, $result['score']);
        $this->assertSame('Best Imaginable', $result['grade']);

        // Masukan di luar batas 1..5 akan di-clamp (misal nilai 10 di-clamp jadi 5, -2 di-clamp jadi 1)
        $outOfBounds = [
            1 => 10, // di-clamp jadi 5 -> ganjil: 5 - 1 = 4
            2 => -2, // di-clamp jadi 1 -> genap: 5 - 1 = 4
            3 => 5,  4 => 1,
            5 => 5,  6 => 1,
            7 => 5,  8 => 1,
            9 => 5,  10 => 1,
        ];
        $clampedResult = $this->uatService->calculateSus($outOfBounds);
        $this->assertSame(100.0, $clampedResult['score']);
    }

    // =========================================================================
    // SECTION 2: FORMULIR UAT PUBLIK & SUBMISI
    // =========================================================================

    public function test_public_uat_form_renders_inertia_page_with_official_test_cases_and_sus_questions(): void
    {
        $response = $this->get('/uat');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Public/UatForm', false)
            ->has('testCases')
            ->has('testCases.TC-001')
            ->has('testCases.TC-010')
            ->has('susQuestions')
            ->has('susQuestions.1')
            ->has('susQuestions.10')
        );
    }

    public function test_public_uat_submission_creates_complete_records_and_redirects_to_success(): void
    {
        $payload = $this->validUatPayload();

        $response = $this->post('/uat', $payload);

        $response->assertSessionHasNoErrors();

        /** @var UatSubmission $submission */
        $submission = UatSubmission::where('respondent_name', 'drh. Budi Santoso, M.Si')->first();
        $this->assertNotNull($submission);

        $location = (string) $response->headers->get('Location');
        $response->assertRedirect();
        $this->assertStringContainsString('/uat/success/', $location);
        $this->assertStringContainsString('expires=', $location);
        $this->assertStringContainsString('signature=', $location);
        $this->assertStringNotContainsString("/uat/success/{$submission->id}", $location);

        // Mengikuti tautan tanda terima bertanda tangan harus menampilkan ringkasan submission & tautan PDF
        $receiptResponse = $this->get($location);
        $receiptResponse->assertOk();
        $receiptResponse->assertInertia(fn (Assert $page) => $page
            ->component('Public/UatSuccess', false)
            ->where('submission.id', $submission->id)
            ->where('submission.respondent_name', $submission->respondent_name)
            ->where('pdf_download_url', fn ($url) => is_string($url)
                && str_contains($url, '/uat/receipt/')
                && str_contains($url, 'signature='))
        );

        // Verifikasi rekaman tabel utama uat_submissions
        $this->assertSame('Dinas Perikanan dan Peternakan Banyumas', $submission->organization);
        $this->assertSame('dokter_hewan', $submission->tester_role);
        $this->assertSame('chrome', $submission->browser);
        $this->assertSame('go_live_ready', $submission->go_live_recommendation);
        $this->assertSame(100.0, (float) $submission->sus_score);
        $this->assertSame('Best Imaginable', $submission->sus_grade);
        $this->assertSame(10, $submission->passed_count);
        $this->assertSame(0, $submission->failed_count);

        // Verifikasi rekaman relasi perangkat uat_submission_devices
        $this->assertDatabaseHas('uat_submission_devices', [
            'uat_submission_id' => $submission->id,
            'device_type' => 'laptop',
        ]);
        $this->assertDatabaseHas('uat_submission_devices', [
            'uat_submission_id' => $submission->id,
            'device_type' => 'smartphone',
        ]);
        $this->assertSame(2, $submission->devices()->count());

        // Verifikasi 10 hasil uji fungsional uat_test_results
        $this->assertSame(10, $submission->testResults()->count());
        $this->assertDatabaseHas('uat_test_results', [
            'uat_submission_id' => $submission->id,
            'test_case_code' => 'TC-001',
            'result' => 'passed',
        ]);
        $this->assertDatabaseHas('uat_test_results', [
            'uat_submission_id' => $submission->id,
            'test_case_code' => 'TC-010',
            'result' => 'passed',
        ]);

        // Verifikasi 10 jawaban instrumen SUS uat_sus_responses
        $this->assertSame(10, $submission->susResponses()->count());
        $this->assertDatabaseHas('uat_sus_responses', [
            'uat_submission_id' => $submission->id,
            'question_number' => 1,
            'answer' => 5,
            'contribution_score' => 4.0,
        ]);
        $this->assertDatabaseHas('uat_sus_responses', [
            'uat_submission_id' => $submission->id,
            'question_number' => 2,
            'answer' => 1,
            'contribution_score' => 4.0,
        ]);
    }

    public function test_public_uat_submission_via_json_returns_created_response(): void
    {
        $payload = $this->validUatPayload([
            'respondent_name' => 'Ir. Hendra Gunawan',
            'organization' => 'Balai Benih Ternak Purwokerto',
            'tester_role' => 'peternak',
        ]);

        $response = $this->postJson('/uat', $payload);

        $response->assertStatus(201);
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.respondent_name', 'Ir. Hendra Gunawan');
        $response->assertJsonStructure([
            'success',
            'message',
            'data' => [
                'id',
                'respondent_name',
                'organization',
                'tester_role',
                'sus_score',
                'sus_grade',
                'devices',
                'test_results',
                'sus_responses',
            ],
        ]);
    }

    public function test_public_uat_submission_validation_fails_when_required_fields_are_missing(): void
    {
        $response = $this->post('/uat', []);

        $response->assertSessionHasErrors([
            'respondent_name',
            'organization',
            'tester_role',
            'devices',
            'browser',
            'test_results',
            'sus_answers',
            'go_live_recommendation',
        ]);
    }

    public function test_public_uat_submission_validation_fails_when_sus_answers_out_of_range(): void
    {
        $invalidPayload = $this->validUatPayload([
            'sus_answers' => [
                1 => 0, // di bawah batas minimal (1)
                2 => 6, // di atas batas maksimal (5)
                3 => 3, 4 => 3, 5 => 3,
                6 => 3, 7 => 3, 8 => 3,
                9 => 3, 10 => 3,
            ],
        ]);

        $response = $this->postJson('/uat', $invalidPayload);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['sus_answers.1', 'sus_answers.2']);
    }

    public function test_public_uat_submission_validation_fails_when_functional_test_case_count_is_not_ten(): void
    {
        $partialPayload = $this->validUatPayload();
        // Kurangi hasil uji menjadi hanya 9 kasus uji
        array_pop($partialPayload['test_results']);

        $response = $this->postJson('/uat', $partialPayload);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['test_results']);
    }

    public function test_public_uat_submission_validation_fails_when_functional_test_status_is_invalid(): void
    {
        $invalidPayload = $this->validUatPayload();
        $invalidPayload['test_results'][0]['result'] = 'unsupported_test_status';

        $response = $this->postJson('/uat', $invalidPayload);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['test_results.0.result']);
    }

    public function test_public_uat_success_page_renders_with_and_without_submission_id(): void
    {
        $submission = $this->createTestSubmission();

        // 1. Tamu tanpa tanda tangan yang mengakses ID numerik mentah harus dicegah IDOR (submission === null)
        $unsignedGuestResponse = $this->get("/uat/success/{$submission->id}");
        $unsignedGuestResponse->assertOk();
        $unsignedGuestResponse->assertInertia(fn (Assert $page) => $page
            ->component('Public/UatSuccess', false)
            ->where('submission', null)
            ->where('pdf_download_url', null)
        );

        // 2. Tautan tanda terima bertanda tangan & terenkripsi yang sah menampilkan detail submission untuk tamu
        $signedReceiptUrl = URL::temporarySignedRoute('uat.success', now()->addHours(2), [
            'id' => Crypt::encryptString((string) $submission->id),
        ]);
        $signedGuestResponse = $this->get($signedReceiptUrl);
        $signedGuestResponse->assertOk();
        $signedGuestResponse->assertInertia(fn (Assert $page) => $page
            ->component('Public/UatSuccess', false)
            ->has('submission')
            ->where('submission.id', $submission->id)
            ->where('submission.respondent_name', $submission->respondent_name)
            ->where('pdf_download_url', fn ($url) => is_string($url) && str_contains($url, '/uat/receipt/'))
        );

        // 3. Admin/Superadmin terautentikasi tetap dapat membuka detail tanda terima dengan ID submission
        $adminResponse = $this->actingAs($this->admin)->get("/uat/success/{$submission->id}");
        $adminResponse->assertOk();
        $adminResponse->assertInertia(fn (Assert $page) => $page
            ->component('Public/UatSuccess', false)
            ->where('submission.id', $submission->id)
            ->where('submission.respondent_name', $submission->respondent_name)
        );

        // 4. Sukses tanpa ID submission
        $responseWithoutId = $this->get('/uat/success');
        $responseWithoutId->assertOk();
        $responseWithoutId->assertInertia(fn (Assert $page) => $page
            ->component('Public/UatSuccess', false)
            ->where('submission', null)
        );
    }

    // =========================================================================
    // SECTION 3: OTORISASI ADMIN & API ENDPOINTS DASHBOARD UAT
    // =========================================================================

    public function test_unauthenticated_requests_to_admin_uat_endpoints_are_rejected(): void
    {
        // Route halaman shell internal admin uat
        $webResponse = $this->get('/internal/admin/uat');
        $this->assertTrue(
            in_array($webResponse->status(), [302, 401], true),
            "Permintaan unauthenticated ke /internal/admin/uat harus menghasilkan status 302 atau 401, didapatkan: {$webResponse->status()}"
        );

        // API endpoints administrasi UAT
        $apiEndpoints = [
            ['GET', '/admin/api/uat/dashboard'],
            ['GET', '/admin/api/uat/submissions'],
            ['GET', '/admin/api/uat/submissions/1'],
            ['DELETE', '/admin/api/uat/submissions/1'],
            ['GET', '/admin/api/uat/export/pdf'],
            ['GET', '/admin/api/uat/export/excel'],
        ];

        foreach ($apiEndpoints as [$method, $uri]) {
            $response = $this->json($method, $uri);
            $this->assertSame(401, $response->status(), "Endpoint {$method} {$uri} harus menolak guest dengan status 401");
        }
    }

    public function test_non_admin_role_cannot_access_admin_uat_endpoints(): void
    {
        // Role 'stakeholder' tidak memiliki akses ke rute teknis admin
        $response = $this->actingAs($this->stakeholder)->getJson('/admin/api/uat/dashboard');
        $this->assertSame(403, $response->status(), 'Role stakeholder harus menerima 403 Forbidden pada dashboard UAT');

        $webResponse = $this->actingAs($this->stakeholder)->get('/internal/admin/uat');
        $this->assertSame(403, $webResponse->status(), 'Role stakeholder harus menerima 403 Forbidden pada halaman internal admin UAT');
    }

    public function test_authenticated_admin_and_superadmin_can_access_internal_admin_uat_dashboard(): void
    {
        // 1. Super Admin
        $superadminResponse = $this->actingAs($this->superadmin)->get('/internal/admin/uat');
        $superadminResponse->assertOk();
        $superadminResponse->assertInertia(fn (Assert $page) => $page
            ->component('Internal/Admin/UatDashboard', false)
            ->has('initialMetrics')
            ->has('testCases')
            ->has('susQuestions')
        );

        // 2. Admin Teknis
        $adminResponse = $this->actingAs($this->admin)->get('/internal/admin/uat');
        $adminResponse->assertOk();
        $adminResponse->assertInertia(fn (Assert $page) => $page
            ->component('Internal/Admin/UatDashboard', false)
            ->has('initialMetrics')
        );
    }

    public function test_admin_api_dashboard_data_returns_comprehensive_metrics_payload(): void
    {
        $this->createTestSubmission([
            'respondent_name' => 'Peserta A',
            'go_live_recommendation' => 'go_live_ready',
        ]);

        $response = $this->actingAs($this->superadmin)->getJson('/admin/api/uat/dashboard');

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonStructure([
            'success',
            'data' => [
                'total_respondents',
                'functional_counts' => [
                    'total_passed',
                    'total_passed_with_notes',
                    'total_failed',
                    'total_blocked',
                    'total_executed',
                    'total_tests',
                    'effective_pass_rate',
                    'raw_pass_rate',
                ],
                'sus_metrics' => [
                    'average_sus',
                    'max_sus',
                    'min_sus',
                    'sus_distribution',
                    'sus_by_role',
                ],
                'go_live_metrics' => [
                    'go_live_ready',
                    'conditional_pass',
                    'hold',
                ],
                'functional_analytics',
            ],
        ]);
    }

    public function test_effective_pass_rate_excludes_blocked_rbac_tests_from_denominator(): void
    {
        $baselinePassed = (int) UatSubmission::sum('passed_count');
        $baselinePassedWithNotes = (int) UatSubmission::sum('passed_with_notes_count');
        $baselineFailed = (int) UatSubmission::sum('failed_count');
        $baselineBlocked = (int) UatSubmission::sum('blocked_count');

        // Peternak submission: 7 passed, 1 passed_with_notes, 0 failed, 2 blocked (e.g. TC-004 PMK, TC-007 Sensus out of scope for farmer)
        $peternakResults = [];
        $codes = [
            'TC-001', 'TC-002', 'TC-003', 'TC-004', 'TC-005',
            'TC-006', 'TC-007', 'TC-008', 'TC-009', 'TC-010',
        ];

        foreach ($codes as $index => $code) {
            if ($index < 7) {
                $peternakResults[] = ['code' => $code, 'result' => 'passed', 'notes' => 'OK'];
            } elseif ($index === 7) {
                $peternakResults[] = ['code' => $code, 'result' => 'passed_with_notes', 'notes' => 'Catatan minor'];
            } else {
                $peternakResults[] = ['code' => $code, 'result' => 'blocked', 'notes' => 'Di luar wewenang hak akses RBAC (Least Privilege)'];
            }
        }

        $this->createTestSubmission([
            'tester_role' => 'peternak',
            'test_results' => $peternakResults,
        ]);

        $response = $this->actingAs($this->superadmin)->getJson('/admin/api/uat/dashboard');
        $response->assertOk();

        $functionalCounts = $response->json('data.functional_counts');
        $this->assertSame($baselinePassed + 7, $functionalCounts['total_passed']);
        $this->assertSame($baselinePassedWithNotes + 1, $functionalCounts['total_passed_with_notes']);
        $this->assertSame($baselineFailed, $functionalCounts['total_failed']);
        $this->assertSame($baselineBlocked + 2, $functionalCounts['total_blocked']);

        $expectedExecuted = ($baselinePassed + 7) + ($baselinePassedWithNotes + 1) + $baselineFailed;
        $this->assertSame($expectedExecuted, $functionalCounts['total_executed']);

        $expectedTotal = $expectedExecuted + ($baselineBlocked + 2);
        $this->assertSame($expectedTotal, $functionalCounts['total_tests']);

        // Effective Pass Rate = (Passed + Notes) / Executed * 100
        $expectedEffectiveRate = round(((($baselinePassed + 7) + ($baselinePassedWithNotes + 1)) / $expectedExecuted) * 100, 2);
        $this->assertSame($expectedEffectiveRate, (float) $functionalCounts['effective_pass_rate']);

        // Raw Pass Rate = (Passed + Notes) / Total * 100
        $expectedRawRate = round(((($baselinePassed + 7) + ($baselinePassedWithNotes + 1)) / $expectedTotal) * 100, 2);
        $this->assertSame($expectedRawRate, (float) $functionalCounts['raw_pass_rate']);

        // Effective pass rate is strictly higher than raw pass rate due to blocked (RBAC) tests exclusion
        $this->assertGreaterThan($functionalCounts['raw_pass_rate'], $functionalCounts['effective_pass_rate']);

        // Skenario TC-009 (blocked) per test case analytics
        $tc009 = $response->json('data.functional_analytics.TC-009');
        $this->assertNotNull($tc009);
        $this->assertArrayHasKey('executed', $tc009);
        $this->assertArrayHasKey('pass_rate', $tc009);
        $this->assertArrayHasKey('raw_pass_rate', $tc009);
    }

    public function test_admin_api_submissions_listing_supports_search_and_filters(): void
    {
        // Seed 3 submission dengan profil berbeda dan token unik untuk pencarian deterministik
        $uniqueToken = uniqid('filter_', true);
        $sitiName = 'Siti Nurhaliza '.$uniqueToken;

        $subA = $this->createTestSubmission([
            'respondent_name' => $sitiName,
            'organization' => 'Dinas Banyumas',
            'tester_role' => 'dokter_hewan',
            'go_live_recommendation' => 'go_live_ready',
            'sus_answers' => [1 => 5, 2 => 1, 3 => 5, 4 => 1, 5 => 5, 6 => 1, 7 => 5, 8 => 1, 9 => 5, 10 => 1], // score 100, Best Imaginable
        ]);

        $subB = $this->createTestSubmission([
            'respondent_name' => 'Agus Priyono '.$uniqueToken,
            'organization' => 'Kelompok Ternak Sumbang',
            'tester_role' => 'peternak',
            'go_live_recommendation' => 'conditional_pass',
            'sus_answers' => array_fill(1, 10, 3), // score 50, OK
        ]);

        $subC = $this->createTestSubmission([
            'respondent_name' => 'Cahya Wibowo '.$uniqueToken,
            'organization' => 'Masyarakat Umum',
            'tester_role' => 'umum',
            'go_live_recommendation' => 'hold',
            'sus_answers' => [1 => 1, 2 => 5, 3 => 1, 4 => 5, 5 => 1, 6 => 5, 7 => 1, 8 => 5, 9 => 1, 10 => 5], // score 0, Poor
        ]);

        // 1. Filter Pencarian Nama
        $searchResponse = $this->actingAs($this->superadmin)->getJson('/admin/api/uat/submissions?search='.urlencode($sitiName));
        $searchResponse->assertOk();
        $searchData = $searchResponse->json('data.data');
        $this->assertNotEmpty($searchData);
        $searchIds = collect($searchData)->pluck('id')->all();
        $this->assertContains($subA->id, $searchIds);

        // 2. Filter Peran Penguji (Role)
        $roleResponse = $this->actingAs($this->superadmin)->getJson('/admin/api/uat/submissions?tester_role=peternak');
        $roleResponse->assertOk();
        $roleData = $roleResponse->json('data.data');
        $this->assertNotEmpty($roleData);
        $roleIds = collect($roleData)->pluck('id')->all();
        $this->assertContains($subB->id, $roleIds);
        foreach ($roleData as $item) {
            $this->assertSame('peternak', $item['tester_role']);
        }

        // 3. Filter Rekomendasi Go-Live
        $goLiveResponse = $this->actingAs($this->superadmin)->getJson('/admin/api/uat/submissions?go_live_recommendation=hold');
        $goLiveResponse->assertOk();
        $goLiveData = $goLiveResponse->json('data.data');
        $this->assertNotEmpty($goLiveData);
        $goLiveIds = collect($goLiveData)->pluck('id')->all();
        $this->assertContains($subC->id, $goLiveIds);
        foreach ($goLiveData as $item) {
            $this->assertSame('hold', $item['go_live_recommendation']);
        }

        // 4. Filter Kategori SUS Grade
        $gradeResponse = $this->actingAs($this->superadmin)->getJson('/admin/api/uat/submissions?sus_grade=Best Imaginable');
        $gradeResponse->assertOk();
        $gradeData = $gradeResponse->json('data.data');
        $this->assertNotEmpty($gradeData);
        $gradeIds = collect($gradeData)->pluck('id')->all();
        $this->assertContains($subA->id, $gradeIds);
        foreach ($gradeData as $item) {
            $this->assertSame('Best Imaginable', $item['sus_grade']);
        }

        // 5. Paginasi
        $paginatedResponse = $this->actingAs($this->superadmin)->getJson('/admin/api/uat/submissions?per_page=2');
        $paginatedResponse->assertOk();
        $this->assertCount(2, $paginatedResponse->json('data.data'));
        $this->assertGreaterThanOrEqual(3, $paginatedResponse->json('data.total'));
    }

    public function test_admin_api_submission_detail_returns_relations_or_404_when_missing(): void
    {
        $submission = $this->createTestSubmission();

        // 1. ID Valid
        $response = $this->actingAs($this->superadmin)->getJson("/admin/api/uat/submissions/{$submission->id}");
        $response->assertOk();
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.id', $submission->id);
        $response->assertJsonStructure([
            'success',
            'data' => [
                'id',
                'respondent_name',
                'devices',
                'test_results',
                'sus_responses',
            ],
        ]);
        $this->assertCount(2, $response->json('data.devices'));
        $this->assertCount(10, $response->json('data.test_results'));
        $this->assertCount(10, $response->json('data.sus_responses'));

        // 2. ID Tidak Ditemukan
        $notFoundResponse = $this->actingAs($this->superadmin)->getJson('/admin/api/uat/submissions/999999');
        $notFoundResponse->assertStatus(404);
    }

    public function test_admin_api_submission_destroy_deletes_record_and_cascades_relations(): void
    {
        $submission = $this->createTestSubmission();
        $submissionId = $submission->id;

        $response = $this->actingAs($this->superadmin)->deleteJson("/admin/api/uat/submissions/{$submissionId}");

        $response->assertOk();
        $response->assertJsonPath('success', true);

        // Verifikasi penghapusan cascade pada seluruh tabel relasi
        $this->assertDatabaseMissing('uat_submissions', ['id' => $submissionId]);
        $this->assertDatabaseMissing('uat_submission_devices', ['uat_submission_id' => $submissionId]);
        $this->assertDatabaseMissing('uat_test_results', ['uat_submission_id' => $submissionId]);
        $this->assertDatabaseMissing('uat_sus_responses', ['uat_submission_id' => $submissionId]);

        // Menghapus data yang sudah tidak ada mengembalikan 404
        $notFoundResponse = $this->actingAs($this->superadmin)->deleteJson("/admin/api/uat/submissions/{$submissionId}");
        $notFoundResponse->assertStatus(404);
    }

    // =========================================================================
    // SECTION 4: VERIFIKASI EKSPOR LAPORAN RESMI (PDF & EXCEL)
    // =========================================================================

    public function test_admin_export_executive_summary_pdf_returns_pdf_download(): void
    {
        $this->createTestSubmission();

        $response = $this->actingAs($this->superadmin)->get('/admin/api/uat/export/pdf');

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
    }

    public function test_admin_export_single_submission_pdf_returns_pdf_download(): void
    {
        $submission = $this->createTestSubmission();

        $response = $this->actingAs($this->superadmin)->get("/admin/api/uat/submissions/{$submission->id}/export/pdf");

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
    }

    public function test_admin_export_excel_returns_valid_spreadsheet_download(): void
    {
        $this->createTestSubmission();

        $response = $this->actingAs($this->superadmin)->get('/admin/api/uat/export/excel');

        $response->assertOk();
        $contentType = (string) $response->headers->get('content-type');
        $this->assertTrue(
            str_contains($contentType, 'spreadsheetml') || str_contains($contentType, 'octet-stream'),
            "Content-Type berkas Excel harus berupa spreadsheetml, didapatkan: {$contentType}"
        );
    }

    public function test_admin_export_single_submission_pdf_returns_404_for_nonexistent_id(): void
    {
        $response = $this->actingAs($this->superadmin)->get('/admin/api/uat/submissions/999999/export/pdf');

        $response->assertStatus(404);
    }

    // =========================================================================
    // SECTION 5: CAKUPAN 4 PERAN KANONIK UAT, VALIDASI, PADDING & EKSPOR
    // =========================================================================

    public function test_public_uat_form_exposes_four_canonical_role_configs_and_portal_prefix(): void
    {
        $expectedPrefix = trim((string) config('portal.opaque_prefix', 'p/tv-8f4a2c'), '/');

        $response = $this->get('/uat');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Public/UatForm', false)
            ->has('testCases', 10)
            ->has('susQuestions', 10)
            ->where('portalPrefix', $expectedPrefix)
            ->has('roleConfigs', 4)
            ->where('roleConfigs.0.value', 'publik')
            ->where('roleConfigs.0.tc_count', 5)
            ->where('roleConfigs.0.applicable_test_cases', UatService::ROLE_TEST_CASES['publik'])
            ->where('roleConfigs.1.value', 'staff')
            ->where('roleConfigs.1.tc_count', 8)
            ->where('roleConfigs.1.applicable_test_cases', UatService::ROLE_TEST_CASES['staff'])
            ->where('roleConfigs.2.value', 'admin')
            ->where('roleConfigs.2.tc_count', 9)
            ->where('roleConfigs.2.applicable_test_cases', UatService::ROLE_TEST_CASES['admin'])
            ->where('roleConfigs.3.value', 'superadmin')
            ->where('roleConfigs.3.tc_count', 10)
            ->where('roleConfigs.3.applicable_test_cases', UatService::ROLE_TEST_CASES['superadmin'])
        );
    }

    /**
     * @return array<string, array{0: string, 1: list<string>, 2: list<string>}>
     */
    public static function canonicalRoleSubmissionProvider(): array
    {
        return [
            'publik (5 applicable, 5 blocked)' => [
                'publik',
                ['TC-002', 'TC-003', 'TC-005', 'TC-009', 'TC-010'],
                ['TC-001', 'TC-004', 'TC-006', 'TC-007', 'TC-008'],
            ],
            'staff (8 applicable, 2 blocked)' => [
                'staff',
                ['TC-001', 'TC-002', 'TC-003', 'TC-004', 'TC-005', 'TC-008', 'TC-009', 'TC-010'],
                ['TC-006', 'TC-007'],
            ],
            'admin (9 applicable, 1 blocked)' => [
                'admin',
                ['TC-001', 'TC-002', 'TC-003', 'TC-004', 'TC-005', 'TC-007', 'TC-008', 'TC-009', 'TC-010'],
                ['TC-006'],
            ],
            'superadmin (10 applicable, 0 blocked)' => [
                'superadmin',
                ['TC-001', 'TC-002', 'TC-003', 'TC-004', 'TC-005', 'TC-006', 'TC-007', 'TC-008', 'TC-009', 'TC-010'],
                [],
            ],
        ];
    }

    /**
     * @param  list<string>  $applicableCodes
     * @param  list<string>  $expectedBlockedCodes
     */
    #[DataProvider('canonicalRoleSubmissionProvider')]
    public function test_canonical_role_submission_persists_exact_executed_and_blocked_padding(
        string $role,
        array $applicableCodes,
        array $expectedBlockedCodes
    ): void {
        $payload = $this->canonicalUatPayload($role);

        $response = $this->postJson('/uat', $payload);

        $response->assertStatus(201);
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('data.tester_role', $role);

        $submissionId = (int) $response->json('data.id');
        /** @var UatSubmission $submission */
        $submission = UatSubmission::with('testResults')->findOrFail($submissionId);

        $this->assertSame(10, $submission->testResults->count());
        $this->assertSame(count($applicableCodes), $submission->passed_count);
        $this->assertSame(0, $submission->failed_count);
        $this->assertSame(count($expectedBlockedCodes), $submission->blocked_count);

        $resultsByCode = $submission->testResults->keyBy('test_case_code');

        foreach ($applicableCodes as $code) {
            $this->assertTrue($resultsByCode->has($code), "Kode {$code} harus tersimpan");
            $this->assertSame('passed', $resultsByCode->get($code)->result);
        }

        foreach ($expectedBlockedCodes as $code) {
            $this->assertTrue($resultsByCode->has($code), "Kode blocked {$code} harus tersimpan");
            $this->assertSame('blocked', $resultsByCode->get($code)->result);
            $this->assertSame(
                'Di luar cakupan skenario peran (Out-of-Scope RBAC)',
                $resultsByCode->get($code)->notes
            );
        }
    }

    public function test_publik_submission_blocked_padding_is_excluded_from_dashboard_effective_pass_rate(): void
    {
        $baselinePassed = (int) UatSubmission::sum('passed_count');
        $baselinePassedWithNotes = (int) UatSubmission::sum('passed_with_notes_count');
        $baselineFailed = (int) UatSubmission::sum('failed_count');
        $baselineBlocked = (int) UatSubmission::sum('blocked_count');

        $payload = $this->canonicalUatPayload('publik');
        $postResponse = $this->postJson('/uat', $payload);
        $postResponse->assertStatus(201);

        $dashboardResponse = $this->actingAs($this->superadmin)->getJson('/admin/api/uat/dashboard');
        $dashboardResponse->assertOk();

        $counts = $dashboardResponse->json('data.functional_counts');
        $expectedPassed = $baselinePassed + 5;
        $expectedBlocked = $baselineBlocked + 5;
        $expectedExecuted = $expectedPassed + $baselinePassedWithNotes + $baselineFailed;
        $expectedTotal = $expectedExecuted + $expectedBlocked;

        $this->assertSame($expectedPassed, $counts['total_passed']);
        $this->assertSame($expectedBlocked, $counts['total_blocked']);
        $this->assertSame($expectedExecuted, $counts['total_executed']);
        $this->assertSame($expectedTotal, $counts['total_tests']);

        $expectedEffectiveRate = round((($expectedPassed + $baselinePassedWithNotes) / $expectedExecuted) * 100, 2);
        $expectedRawRate = round((($expectedPassed + $baselinePassedWithNotes) / $expectedTotal) * 100, 2);

        $this->assertSame($expectedEffectiveRate, (float) $counts['effective_pass_rate']);
        $this->assertSame($expectedRawRate, (float) $counts['raw_pass_rate']);
        $this->assertGreaterThan($counts['raw_pass_rate'], $counts['effective_pass_rate']);
    }

    public function test_canonical_role_submission_rejects_missing_required_test_case(): void
    {
        // 1. Publik menghilangkan TC-005 (hanya 4 TC)
        $publikPayload = $this->canonicalUatPayload('publik');
        $publikPayload['test_results'] = array_values(array_filter(
            $publikPayload['test_results'],
            static fn (array $item): bool => $item['code'] !== 'TC-005'
        ));

        $publikResponse = $this->postJson('/uat', $publikPayload);
        $publikResponse->assertStatus(422);
        $publikResponse->assertJsonValidationErrors(['test_results']);

        // 2. Staff menghilangkan TC-008 (7 TC, lolos aturan min:5 sehingga memicu validasi after)
        $staffPayload = $this->canonicalUatPayload('staff');
        $staffPayload['test_results'] = array_values(array_filter(
            $staffPayload['test_results'],
            static fn (array $item): bool => $item['code'] !== 'TC-008'
        ));

        $staffResponse = $this->postJson('/uat', $staffPayload);
        $staffResponse->assertStatus(422);
        $staffResponse->assertJsonValidationErrors(['test_results']);
        $staffErrors = implode(' ', (array) $staffResponse->json('errors.test_results'));
        $this->assertStringContainsString('TC-008', $staffErrors);
    }

    public function test_canonical_role_submission_rejects_duplicate_test_case_codes(): void
    {
        $payload = $this->canonicalUatPayload('publik');
        // Tambahkan duplikat TC-002 (total 6 entri dengan semua TC wajib hadir)
        $payload['test_results'][] = [
            'code' => 'TC-002',
            'result' => 'passed',
            'notes' => 'Duplikat TC-002',
        ];

        $response = $this->postJson('/uat', $payload);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['test_results']);
        $errors = implode(' ', (array) $response->json('errors.test_results'));
        $this->assertStringContainsString('duplikat', strtolower($errors));
    }

    public function test_canonical_role_submission_rejects_unexpected_out_of_scope_test_case_code(): void
    {
        $payload = $this->canonicalUatPayload('publik');
        // Publik menyertakan TC-001 yang berada di luar cakupan peran publik
        $payload['test_results'][] = [
            'code' => 'TC-001',
            'result' => 'passed',
            'notes' => 'TC di luar cakupan peran publik',
        ];

        $response = $this->postJson('/uat', $payload);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['test_results']);
        $errors = implode(' ', (array) $response->json('errors.test_results'));
        $this->assertStringContainsString('TC-001', $errors);
    }

    public function test_submission_rejects_excessive_devices_and_deduplicates_valid_devices(): void
    {
        // 1. Melebihi batas maksimal 10 perangkat -> HTTP 422 pada devices
        $excessiveDevicesPayload = $this->canonicalUatPayload('publik', [
            'devices' => array_fill(0, 11, 'desktop'),
        ]);

        $rejectedResponse = $this->postJson('/uat', $excessiveDevicesPayload);
        $rejectedResponse->assertStatus(422);
        $rejectedResponse->assertJsonValidationErrors(['devices']);

        // 2. Perangkat duplikat yang valid dideduplikasi menjadi 2 baris di uat_submission_devices
        $dedupePayload = $this->canonicalUatPayload('publik', [
            'devices' => ['desktop', 'desktop', 'smartphone'],
        ]);

        $acceptedResponse = $this->postJson('/uat', $dedupePayload);
        $acceptedResponse->assertStatus(201);

        $submissionId = (int) $acceptedResponse->json('data.id');
        /** @var UatSubmission $submission */
        $submission = UatSubmission::with('devices')->findOrFail($submissionId);
        $storedDevices = $submission->devices->pluck('device_type')->sort()->values()->all();

        $this->assertSame(['desktop', 'smartphone'], $storedDevices);
        $this->assertSame(2, $submission->devices()->count());
    }

    public function test_uat_service_store_submission_forces_out_of_scope_tc_to_blocked_for_canonical_role(): void
    {
        $payload = $this->canonicalUatPayload('publik');
        // Tambahkan TC-001 (out-of-scope untuk publik) berstatus failed saat memanggil service langsung
        $payload['test_results'][] = [
            'code' => 'TC-001',
            'result' => 'failed',
            'notes' => 'Spoofed out-of-scope failure',
        ];

        $submission = $this->uatService->storeSubmission($payload, '127.0.0.1', 'PHPUnit Service Direct Call');

        $this->assertSame(10, $submission->testResults()->count());
        $this->assertSame(5, $submission->passed_count);
        $this->assertSame(0, $submission->failed_count);
        $this->assertSame(5, $submission->blocked_count);

        $this->assertDatabaseHas('uat_test_results', [
            'uat_submission_id' => $submission->id,
            'test_case_code' => 'TC-001',
            'result' => 'blocked',
            'notes' => 'Di luar cakupan skenario peran (Out-of-Scope RBAC)',
        ]);
    }

    public function test_internal_admin_uat_dashboard_exposes_role_configs_prop(): void
    {
        $response = $this->actingAs($this->superadmin)->get('/internal/admin/uat');

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Internal/Admin/UatDashboard', false)
            ->has('testCases', 10)
            ->has('susQuestions', 10)
            ->has('roleConfigs', 4)
            ->where('roleConfigs.0.value', 'publik')
            ->where('roleConfigs.0.tc_count', 5)
            ->where('roleConfigs.1.value', 'staff')
            ->where('roleConfigs.1.tc_count', 8)
            ->where('roleConfigs.2.value', 'admin')
            ->where('roleConfigs.2.tc_count', 9)
            ->where('roleConfigs.3.value', 'superadmin')
            ->where('roleConfigs.3.tc_count', 10)
        );
    }

    public function test_admin_api_submissions_filters_canonical_roles_with_role_query_param(): void
    {
        $uniqueToken = uniqid('canon_filter_', true);

        $publikSub = $this->uatService->storeSubmission(
            $this->canonicalUatPayload('publik', ['respondent_name' => 'Responden Publik '.$uniqueToken]),
            '127.0.0.1',
            'PHPUnit'
        );
        $staffSub = $this->uatService->storeSubmission(
            $this->canonicalUatPayload('staff', ['respondent_name' => 'Responden Staff '.$uniqueToken]),
            '127.0.0.1',
            'PHPUnit'
        );
        $adminSub = $this->uatService->storeSubmission(
            $this->canonicalUatPayload('admin', ['respondent_name' => 'Responden Admin '.$uniqueToken]),
            '127.0.0.1',
            'PHPUnit'
        );
        $superadminSub = $this->uatService->storeSubmission(
            $this->canonicalUatPayload('superadmin', ['respondent_name' => 'Responden Superadmin '.$uniqueToken]),
            '127.0.0.1',
            'PHPUnit'
        );

        $expectedByRole = [
            'publik' => $publikSub->id,
            'staff' => $staffSub->id,
            'admin' => $adminSub->id,
            'superadmin' => $superadminSub->id,
        ];

        foreach ($expectedByRole as $role => $expectedId) {
            $response = $this->actingAs($this->superadmin)->getJson(
                '/admin/api/uat/submissions?role='.$role.'&search='.urlencode($uniqueToken)
            );

            $response->assertOk();
            $rows = $response->json('data.data');
            $this->assertCount(1, $rows, "Filter ?role={$role} harus mengembalikan tepat 1 baris untuk token unik");
            $this->assertSame($expectedId, $rows[0]['id']);
            $this->assertSame($role, $rows[0]['tester_role']);
        }
    }

    public function test_format_role_label_returns_canonical_indonesian_labels(): void
    {
        $this->assertSame('Publik / Peternak / Masyarakat Umum', UatService::formatRoleLabel('publik'));
        $this->assertSame('Staff Dinas (Baca-Saja & Ekspor)', UatService::formatRoleLabel('staff'));
        $this->assertSame('Admin Dinas (Operasional Panel Dinas)', UatService::formatRoleLabel('admin'));
        $this->assertSame('Super Admin (Tata Kelola & RBAC Lengkap)', UatService::formatRoleLabel('superadmin'));
        $this->assertSame('-', UatService::formatRoleLabel(null));
        $this->assertSame('-', UatService::formatRoleLabel('   '));
    }

    public function test_exports_succeed_for_canonical_roles_and_embed_formatted_role_labels(): void
    {
        $canonicalRoles = ['publik', 'staff', 'admin', 'superadmin'];
        $submissions = [];

        foreach ($canonicalRoles as $role) {
            $submissions[$role] = $this->uatService->storeSubmission(
                $this->canonicalUatPayload($role),
                '127.0.0.1',
                'PHPUnit Export Test'
            );
        }

        // 1. Single PDF untuk setiap peran kanonik
        foreach ($submissions as $role => $submission) {
            $singlePdfResponse = $this->actingAs($this->superadmin)
                ->get("/admin/api/uat/submissions/{$submission->id}/export/pdf");

            $singlePdfResponse->assertOk();
            $this->assertStringContainsString(
                'application/pdf',
                (string) $singlePdfResponse->headers->get('content-type'),
                "Single PDF untuk peran {$role} harus bertipe application/pdf"
            );
            $pdfPath = $singlePdfResponse->getFile()->getPathname();
            $this->assertStringStartsWith('%PDF-', (string) file_get_contents($pdfPath));
        }

        // 2. Executive PDF
        $execPdfResponse = $this->actingAs($this->superadmin)->get('/admin/api/uat/export/pdf');
        $execPdfResponse->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $execPdfResponse->headers->get('content-type'));

        // 3. Excel endpoint download
        $excelResponse = $this->actingAs($this->superadmin)->get('/admin/api/uat/export/excel');
        $excelResponse->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $excelResponse->headers->get('content-type'));

        // 4. Verifikasi isi Excel memuat label peran terformat dari UatService::formatRoleLabel()
        foreach ($submissions as $role => $submission) {
            $excelPath = $this->uatService->exportExcel($submission->id);
            $this->assertFileExists($excelPath);

            $spreadsheet = IOFactory::load($excelPath);
            $respondentsSheet = $spreadsheet->getSheetByName('Respondents');
            $this->assertNotNull($respondentsSheet);

            $exportedRoleLabel = (string) $respondentsSheet->getCell('E4')->getValue();
            $this->assertSame(
                UatService::formatRoleLabel($role),
                $exportedRoleLabel,
                "Sel E4 sheet Respondents untuk peran {$role} harus memakai UatService::formatRoleLabel()"
            );

            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);
        }
    }

    // =========================================================================
    // TEST DATA FACTORY HELPERS
    // =========================================================================

    /**
     * Menghasilkan muatan data formulir UAT valid standar 28 pertanyaan.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function validUatPayload(array $overrides = []): array
    {
        $testResults = [];
        $codes = [
            'TC-001', 'TC-002', 'TC-003', 'TC-004', 'TC-005',
            'TC-006', 'TC-007', 'TC-008', 'TC-009', 'TC-010',
        ];

        foreach ($codes as $code) {
            $testResults[] = [
                'code' => $code,
                'result' => 'passed',
                'notes' => "Pengujian fungsional {$code} berjalan dengan lancar tanpa error.",
            ];
        }

        $susAnswers = [
            1 => 5, 2 => 1,
            3 => 5, 4 => 1,
            5 => 5, 6 => 1,
            7 => 5, 8 => 1,
            9 => 5, 10 => 1,
        ];

        return array_merge([
            'respondent_name' => 'drh. Budi Santoso, M.Si',
            'organization' => 'Dinas Perikanan dan Peternakan Banyumas',
            'tester_role' => 'dokter_hewan',
            'devices' => ['laptop', 'smartphone'],
            'browser' => 'chrome',
            'test_results' => $testResults,
            'sus_answers' => $susAnswers,
            'go_live_recommendation' => 'go_live_ready',
            'technical_findings' => 'Visualisasi peta GeoJSON sangat lancar dan antarmuka sangat responsif.',
            'development_feedback' => 'Dapat ditambahkan ekspor data massal untuk keperluan audit tahunan.',
        ], $overrides);
    }

    /**
     * Menghasilkan muatan data formulir UAT valid untuk salah satu dari 4 peran kanonik.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function canonicalUatPayload(string $role, array $overrides = []): array
    {
        $applicableCodes = UatService::getApplicableTestCasesForRole($role);
        $testResults = [];

        foreach ($applicableCodes as $code) {
            $testResults[] = [
                'code' => $code,
                'result' => 'passed',
                'notes' => "Pengujian {$role} untuk {$code} berhasil.",
            ];
        }

        return $this->validUatPayload(array_merge([
            'respondent_name' => 'Penguji '.ucfirst($role).' '.uniqid('', true),
            'organization' => 'Unit Uji '.strtoupper($role).' Banyumas',
            'tester_role' => $role,
            'test_results' => $testResults,
        ], $overrides));
    }

    /**
     * Membuat rekaman entitas UatSubmission langsung melalui UatService.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function createTestSubmission(array $overrides = []): UatSubmission
    {
        $payload = $this->validUatPayload($overrides);

        return $this->uatService->storeSubmission($payload, '127.0.0.1', 'PHPUnit Testing Agent');
    }
}
