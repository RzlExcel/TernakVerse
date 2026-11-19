<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\UatSubmission;
use App\Models\User;
use App\Services\SystemGovernanceService;
use App\Services\UatService;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

final class UatImportTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superadmin;

    protected User $admin;

    protected User $adminDinas;

    protected User $stakeholder;

    protected UatService $uatService;

    /**
     * @var list<string>
     */
    protected array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->uatService = app(UatService::class);

        // Pastikan mode pemeliharaan nonaktif selama pengujian
        if (class_exists(SystemGovernanceService::class)) {
            app(SystemGovernanceService::class)->setMaintenance(false);
        }

        // Siapkan akun pengguna pengujian
        $this->superadmin = User::firstOrCreate(
            ['email' => 'superadmin.uatimport@banyumaskab.go.id'],
            [
                'name' => 'Super Administrator UAT Import Test',
                'nama' => 'Super Administrator UAT Import Test',
                'role' => 'superadmin',
                'password' => bcrypt('UatImportPassword123!'),
                'aktif' => true,
            ]
        );

        $this->admin = User::firstOrCreate(
            ['email' => 'admin.uatimport@banyumaskab.go.id'],
            [
                'name' => 'Admin Teknis UAT Import Test',
                'nama' => 'Admin Teknis UAT Import Test',
                'role' => 'admin',
                'password' => bcrypt('UatImportPassword123!'),
                'aktif' => true,
            ]
        );

        $this->adminDinas = User::firstOrCreate(
            ['email' => 'admindinas.uatimport@banyumaskab.go.id'],
            [
                'name' => 'Admin Dinas UAT Import Test',
                'nama' => 'Admin Dinas UAT Import Test',
                'role' => 'admin_dinas',
                'password' => bcrypt('UatImportPassword123!'),
                'aktif' => true,
            ]
        );

        $this->stakeholder = User::firstOrCreate(
            ['email' => 'stakeholder.uatimport@banyumaskab.go.id'],
            [
                'name' => 'Stakeholder UAT Import Test',
                'nama' => 'Stakeholder UAT Import Test',
                'role' => 'stakeholder',
                'password' => bcrypt('UatImportPassword123!'),
                'aktif' => true,
            ]
        );
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $filePath) {
            if (is_file($filePath)) {
                @unlink($filePath);
            }
        }

        parent::tearDown();
    }

    /**
     * Header standar ekspor formulir Google Form UAT TernakVerse.
     *
     * @return array<int, string>
     */
    protected function getGoogleFormCsvHeaders(): array
    {
        return [
            'Timestamp',
            'Nama Lengkap / Inisial Penguji',
            'Instansi / Unit Kerja',
            'Peran / Kategori Penguji',
            'Perangkat yang Digunakan Pengujian',
            'Peramban Web (Browser) Utama',
            '[TC-001] Autentikasi Login Admin dan Isolasi Akses',
            '[TC-002] WebGIS Poligon Kecamatan dan Filter Sapi Perah',
            '[TC-003] Peta Citra Satelit dan Sebaran Penyakit Basemap',
            '[TC-004] EWS Surveilans Kasus Penyakit PMK Radius Zona Waspada',
            '[TC-005] Veta AI Triase Gejala Hipersalivasi dan Kuku Melepuh',
            '[TC-006] Lokasi Poskeswan Terdekat Wangon Banyumas',
            '[TC-007] Pencatatan Sensus Triwulan Populasi Kambing',
            '[TC-008] Ekspor Laporan Resmi PDF Excel Multi-sheet',
            '[TC-009] Uji Keamanan Akses Paksa URL Admin',
            '[TC-010] Uji Responsivitas Antarmuka Smartphone Tata Letak',
            '[SUS-01] Saya merasa akan sering menggunakan sistem',
            '[SUS-02] Saya merasa sistem ini terlalu rumit',
            '[SUS-03] Saya merasa sistem ini mudah untuk digunakan',
            '[SUS-04] Saya membutuhkan bantuan teknis IT',
            '[SUS-05] Fitur dalam sistem ini terintegrasi dengan baik',
            '[SUS-06] Sistem ini terlalu banyak hal yang tidak konsisten',
            '[SUS-07] Kebanyakan orang akan belajar menggunakan sistem ini dengan cepat',
            '[SUS-08] Sistem ini sangat membingungkan saat digunakan',
            '[SUS-09] Saya merasa percaya diri saat menggunakan sistem',
            '[SUS-10] Saya harus mempelajari banyak hal sebelum dapat menggunakan',
            'Rekomendasi Go-Live Peluncuran Sistem',
            'Temuan Teknis / Kendala / Catatan Perbaikan',
            'Kritik & Masukan Saran Pengembangan',
        ];
    }

    /**
     * Baris data realistis pengujian Google Form untuk penguji Dinas (Budi Santoso).
     *
     * @return array<int, string>
     */
    protected function getRealisticBudiSantosoRow(): array
    {
        return [
            '2026-11-18 08:30:00',
            'Budi Santoso, S.Pt.',
            'Diskanak Kab. Banyumas',
            'Perwakilan Pimpinan / Staf Teknis Dinas',
            'Laptop / PC Desktop (Windows), Smartphone (Android)',
            'Google Chrome',
            'Passed (Berhasil)',
            'Passed with Notes (Berhasil dengan Catatan)',
            'Passed (Berhasil)',
            'Passed (Berhasil)',
            'Passed (Berhasil)',
            'Passed (Berhasil)',
            'Passed (Berhasil)',
            'Passed (Berhasil)',
            'Passed (Berhasil)',
            'Passed (Berhasil)',
            '5 - Sangat Setuju',
            '1 - Sangat Tidak Setuju',
            '5 - Sangat Setuju',
            '1 - Sangat Tidak Setuju',
            '5 - Sangat Setuju',
            '1 - Sangat Tidak Setuju',
            '5 - Sangat Setuju',
            '1 - Sangat Tidak Setuju',
            '5 - Sangat Setuju',
            '1 - Sangat Tidak Setuju',
            'Lulus Penuh (Siap Operasional)',
            'Tampilan WebGIS sangat responsif, navigasi intuitif.',
            'Perbanyak visualisasi analitik tren penyakit antar-kecamatan.',
        ];
    }

    /**
     * Membangun string CSV yang valid dari header dan baris data.
     *
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string>>  $rows
     */
    protected function buildCsvString(array $headers, array $rows): string
    {
        $fp = fopen('php://temp', 'r+');
        if ($fp === false) {
            throw new \RuntimeException('Gagal mengalokasikan temporary memory stream');
        }

        fputcsv($fp, $headers);
        foreach ($rows as $row) {
            fputcsv($fp, $row);
        }
        rewind($fp);
        $csv = stream_get_contents($fp);
        fclose($fp);

        return $csv !== false ? $csv : '';
    }

    /**
     * Membuat berkas CSV fisik sementara untuk pengujian service dan command.
     */
    protected function createTemporaryCsvFile(string $content): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'uat_import_').'.csv';
        file_put_contents($tempFile, $content);
        $this->tempFiles[] = $tempFile;

        return $tempFile;
    }

    // =========================================================================
    // SECTION 1: UAT SERVICE CSV IMPORT & MAPPING
    // =========================================================================

    public function test_uat_service_imports_realistic_google_form_csv_with_accurate_mappings(): void
    {
        $csvContent = $this->buildCsvString(
            $this->getGoogleFormCsvHeaders(),
            [$this->getRealisticBudiSantosoRow()]
        );
        $csvPath = $this->createTemporaryCsvFile($csvContent);

        $result = $this->uatService->importGoogleFormSpreadsheet($csvPath);

        $this->assertSame(1, $result['total_rows']);
        $this->assertSame(1, $result['imported']);
        $this->assertSame(0, $result['skipped']);
        $this->assertEmpty($result['errors']);
        $this->assertCount(1, $result['submissions']);

        /** @var UatSubmission $submission */
        $submission = $result['submissions'][0];

        // Validasi pemetaan atribut utama
        $this->assertSame('Budi Santoso, S.Pt.', $submission->respondent_name);
        $this->assertSame('Diskanak Kab. Banyumas', $submission->organization);
        $this->assertSame('admin_dinas', $submission->tester_role);
        $this->assertSame('chrome', $submission->browser);
        $this->assertSame('go_live_ready', $submission->go_live_recommendation);
        $this->assertSame('Tampilan WebGIS sangat responsif, navigasi intuitif.', $submission->technical_findings);
        $this->assertSame('Perbanyak visualisasi analitik tren penyakit antar-kecamatan.', $submission->development_feedback);

        // Validasi agregasi 10 hasil pengujian fungsional
        $this->assertSame(9, $submission->passed_count);
        $this->assertSame(1, $submission->passed_with_notes_count);
        $this->assertSame(0, $submission->failed_count);
        $this->assertSame(0, $submission->blocked_count);

        // Validasi relasi perangkat (desktop, laptop, smartphone)
        $devices = $submission->devices()->pluck('device_type')->all();
        $this->assertContains('desktop', $devices);
        $this->assertContains('laptop', $devices);
        $this->assertContains('smartphone', $devices);

        // Validasi relasi 10 test results
        $this->assertSame(10, $submission->testResults()->count());
        $this->assertDatabaseHas('uat_test_results', [
            'uat_submission_id' => $submission->id,
            'test_case_code' => 'TC-001',
            'result' => 'passed',
        ]);
        $this->assertDatabaseHas('uat_test_results', [
            'uat_submission_id' => $submission->id,
            'test_case_code' => 'TC-002',
            'result' => 'passed_with_notes',
        ]);
    }

    // =========================================================================
    // SECTION 2: BANGOR ET AL. (2008) SUS SCORING ACCURACY
    // =========================================================================

    public function test_bangor_sus_calculation_accuracy_from_imported_csv(): void
    {
        $csvContent = $this->buildCsvString(
            $this->getGoogleFormCsvHeaders(),
            [$this->getRealisticBudiSantosoRow()]
        );
        $csvPath = $this->createTemporaryCsvFile($csvContent);

        $result = $this->uatService->importGoogleFormSpreadsheet($csvPath);
        $submission = $result['submissions'][0];

        // Respons: [5, 1, 5, 1, 5, 1, 5, 1, 5, 1]
        // Ganjil: 5 - 1 = 4 (5 item x 4 = 20)
        // Genap:  5 - 1 = 4 (5 item x 4 = 20)
        // Total kontribusi: 40 x 2.5 = 100.0 (Grade: Best Imaginable)
        $this->assertEquals(100.0, (float) $submission->sus_score);
        $this->assertSame('Best Imaginable', $submission->sus_grade);

        // Verifikasi rincian 10 respon SUS pada database
        $this->assertSame(10, $submission->susResponses()->count());
        for ($q = 1; $q <= 10; $q++) {
            $expectedAnswer = ($q % 2 !== 0) ? 5 : 1;
            $this->assertDatabaseHas('uat_sus_responses', [
                'uat_submission_id' => $submission->id,
                'question_number' => $q,
                'answer' => $expectedAnswer,
                'contribution_score' => 4.0,
            ]);
        }
    }

    public function test_bangor_sus_calculation_intermediate_profile_yields_excellent(): void
    {
        $headers = $this->getGoogleFormCsvHeaders();
        // Profil SUS jawaban [4, 2, 4, 2, 4, 2, 4, 2, 4, 2]
        // Ganjil: 4 - 1 = 3 (5 item x 3 = 15)
        // Genap:  5 - 2 = 3 (5 item x 3 = 15)
        // Total kontribusi: 30 x 2.5 = 75.0 (Grade: Excellent)
        $row = [
            '2026-11-18 09:15:00',
            'drh. Siti Rahmawati',
            'Poskeswan Wangon',
            'Medik Veteriner / Dokter Hewan Poskeswan',
            'Smartphone (Android)',
            'Google Chrome',
            'Passed (Berhasil)',
            'Passed (Berhasil)',
            'Passed (Berhasil)',
            'Passed (Berhasil)',
            'Passed (Berhasil)',
            'Passed (Berhasil)',
            'Passed (Berhasil)',
            'Passed (Berhasil)',
            'Passed (Berhasil)',
            'Passed (Berhasil)',
            '4', '2', '4', '2', '4', '2', '4', '2', '4', '2',
            'Lulus Penuh (Siap Operasional)',
            'Fitur triase Veta sangat membantu diagnosis lapangan.',
            'Integrasikan notifikasi WhatsApp otomatis untuk jadwal vaksin.',
        ];

        $csvContent = $this->buildCsvString($headers, [$row]);
        $csvPath = $this->createTemporaryCsvFile($csvContent);

        $result = $this->uatService->importGoogleFormSpreadsheet($csvPath);
        $this->assertSame(1, $result['imported']);

        $submission = $result['submissions'][0];
        $this->assertEquals(75.0, (float) $submission->sus_score);
        $this->assertSame('Excellent', $submission->sus_grade);
        $this->assertSame('petugas_lapangan', $submission->tester_role);
    }

    // =========================================================================
    // SECTION 3: DUPLICATE PREVENTION
    // =========================================================================

    public function test_duplicate_prevention_skips_identical_respondent_and_organization(): void
    {
        $csvContent = $this->buildCsvString(
            $this->getGoogleFormCsvHeaders(),
            [$this->getRealisticBudiSantosoRow()]
        );
        $csvPath = $this->createTemporaryCsvFile($csvContent);

        // Impor pertama: harus berhasil 1, lewati 0
        $firstResult = $this->uatService->importGoogleFormSpreadsheet($csvPath);
        $this->assertSame(1, $firstResult['imported']);
        $this->assertSame(0, $firstResult['skipped']);

        // Impor kedua dengan berkas/baris yang sama: harus lewati 1, impor 0
        $secondResult = $this->uatService->importGoogleFormSpreadsheet($csvPath);
        $this->assertSame(0, $secondResult['imported']);
        $this->assertSame(1, $secondResult['skipped']);

        // Pastikan hanya tersimpan 1 rekaman di basis data
        $count = UatSubmission::where('respondent_name', 'Budi Santoso, S.Pt.')
            ->where('organization', 'Diskanak Kab. Banyumas')
            ->count();
        $this->assertSame(1, $count);
    }

    // =========================================================================
    // SECTION 4: CONTROLLER ENDPOINT POST /admin/api/uat/import
    // =========================================================================

    public function test_controller_import_endpoint_authenticated_admin_upload_succeeds(): void
    {
        $csvContent = $this->buildCsvString(
            $this->getGoogleFormCsvHeaders(),
            [$this->getRealisticBudiSantosoRow()]
        );
        $uploadedFile = UploadedFile::fake()->createWithContent('google_form_uat.csv', $csvContent);

        $response = $this->actingAs($this->admin)->postJson('/admin/api/uat/import', [
            'file' => $uploadedFile,
        ]);

        $response->assertOk();
        $response->assertJson([
            'success' => true,
            'data' => [
                'total_rows' => 1,
                'imported' => 1,
                'skipped' => 0,
                'errors' => [],
            ],
        ]);
        $response->assertJsonStructure([
            'success',
            'message',
            'data' => [
                'total_rows',
                'imported',
                'skipped',
                'errors',
            ],
        ]);
    }

    public function test_controller_import_endpoint_authenticated_superadmin_upload_succeeds(): void
    {
        $headers = $this->getGoogleFormCsvHeaders();
        $row = $this->getRealisticBudiSantosoRow();
        $row[1] = 'Ir. H. Hendro Siswanto, M.M.';
        $row[2] = 'Dinas Pertanian dan Ketahanan Pangan';

        $csvContent = $this->buildCsvString($headers, [$row]);
        $uploadedFile = UploadedFile::fake()->createWithContent('google_form_superadmin.csv', $csvContent);

        $response = $this->actingAs($this->superadmin)->postJson('/admin/api/uat/import', [
            'file' => $uploadedFile,
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.imported', 1);
    }

    public function test_controller_import_endpoint_unauthenticated_requests_are_rejected(): void
    {
        $csvContent = $this->buildCsvString(
            $this->getGoogleFormCsvHeaders(),
            [$this->getRealisticBudiSantosoRow()]
        );
        $uploadedFile = UploadedFile::fake()->createWithContent('unauth.csv', $csvContent);

        // JSON Request tanpa otentikasi harus menghasilkan 401 Unauthorized
        $response = $this->postJson('/admin/api/uat/import', [
            'file' => $uploadedFile,
        ]);
        $this->assertSame(401, $response->status());

        // Web Request tanpa otentikasi dialihkan (302) ke login
        $webResponse = $this->post('/admin/api/uat/import', [
            'file' => $uploadedFile,
        ]);
        $this->assertTrue(in_array($webResponse->status(), [302, 401], true));
    }

    public function test_controller_import_endpoint_unauthorized_role_is_forbidden(): void
    {
        $csvContent = $this->buildCsvString(
            $this->getGoogleFormCsvHeaders(),
            [$this->getRealisticBudiSantosoRow()]
        );
        $uploadedFile = UploadedFile::fake()->createWithContent('stakeholder.csv', $csvContent);

        // Role stakeholder dilarang mengakses API admin
        $response = $this->actingAs($this->stakeholder)->postJson('/admin/api/uat/import', [
            'file' => $uploadedFile,
        ]);

        $this->assertSame(403, $response->status());
    }

    public function test_controller_import_endpoint_validation_fails_on_missing_or_invalid_file(): void
    {
        // 1. Permintaan tanpa berkas
        $missingResponse = $this->actingAs($this->admin)->postJson('/admin/api/uat/import', []);
        $missingResponse->assertStatus(422);
        $missingResponse->assertJsonValidationErrors(['file']);

        // 2. Permintaan dengan berkas ekstensi tidak didukung (misalnya PDF)
        $invalidFile = UploadedFile::fake()->create('laporan.pdf', 100, 'application/pdf');
        $extensionResponse = $this->actingAs($this->admin)->postJson('/admin/api/uat/import', [
            'file' => $invalidFile,
        ]);
        $extensionResponse->assertStatus(422);
        $extensionResponse->assertJsonValidationErrors(['file']);
    }

    // =========================================================================
    // SECTION 5: ARTISAN COMMAND uat:import-google-form
    // =========================================================================

    public function test_artisan_command_imports_valid_csv_successfully(): void
    {
        $headers = $this->getGoogleFormCsvHeaders();
        $row = $this->getRealisticBudiSantosoRow();
        $row[1] = 'Ahmad Fauzi, S.T.';
        $row[2] = 'Diskominfosandi Kab. Banyumas';

        $csvContent = $this->buildCsvString($headers, [$row]);
        $csvPath = $this->createTemporaryCsvFile($csvContent);

        $this->artisan('uat:import-google-form', ['file' => $csvPath])
            ->assertExitCode(Command::SUCCESS)
            ->expectsOutputToContain('TERNAKVERSE: Importer Hasil Pengujian UAT')
            ->expectsOutputToContain('[SELESAI] Hasil Ringkasan Impor Pengujian UAT:')
            ->expectsOutputToContain('Total Baris Data')
            ->expectsOutputToContain('Berhasil Diimpor');

        $this->assertDatabaseHas('uat_submissions', [
            'respondent_name' => 'Ahmad Fauzi, S.T.',
            'organization' => 'Diskominfosandi Kab. Banyumas',
        ]);
    }

    public function test_artisan_command_fails_gracefully_with_non_existent_file(): void
    {
        $this->artisan('uat:import-google-form', ['file' => 'berkas_tidak_ada.csv'])
            ->assertExitCode(Command::FAILURE)
            ->expectsOutputToContain('Berkas tidak ditemukan: berkas_tidak_ada.csv');
    }

    // =========================================================================
    // SECTION 6: BOUNDARY & ERROR PATH TESTING
    // =========================================================================

    public function test_import_throws_exception_when_file_does_not_exist(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Berkas spreadsheet tidak ditemukan');

        $this->uatService->importGoogleFormSpreadsheet('path_yang_pasti_tidak_ada.csv');
    }

    public function test_import_handles_empty_spreadsheet_gracefully(): void
    {
        $headers = $this->getGoogleFormCsvHeaders();
        // Berkas hanya memiliki baris header tanpa baris data
        $csvContent = $this->buildCsvString($headers, []);
        $csvPath = $this->createTemporaryCsvFile($csvContent);

        $result = $this->uatService->importGoogleFormSpreadsheet($csvPath);

        $this->assertSame(0, $result['total_rows']);
        $this->assertSame(0, $result['imported']);
        $this->assertSame(0, $result['skipped']);
        $this->assertNotEmpty($result['errors']);
        $this->assertStringContainsString('tidak memiliki baris data pengujian', $result['errors'][0]);
    }

    public function test_import_skips_blank_rows_and_rows_without_name(): void
    {
        $headers = $this->getGoogleFormCsvHeaders();
        $validRow = $this->getRealisticBudiSantosoRow();
        $validRow[1] = 'Dr. Ir. Teguh Wibowo, M.Sc.';
        $validRow[2] = 'Universitas Jenderal Soedirman';

        // Baris tanpa nama
        $noNameRow = $validRow;
        $noNameRow[1] = '   ';

        // Baris kosong semua
        $emptyRow = array_fill(0, count($headers), '');

        $csvContent = $this->buildCsvString($headers, [
            $validRow,
            $emptyRow,
            $noNameRow,
        ]);
        $csvPath = $this->createTemporaryCsvFile($csvContent);

        $result = $this->uatService->importGoogleFormSpreadsheet($csvPath);

        $this->assertSame(3, $result['total_rows']);
        $this->assertSame(1, $result['imported']);
        $this->assertSame(2, $result['skipped']);
    }
}
