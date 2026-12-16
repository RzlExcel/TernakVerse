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
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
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

    // =========================================================================
    // SECTION 7: 4-ROLE 32-TC BRANCHED GOOGLE FORM (CSV & XLSX) + SECURITY
    // =========================================================================

    /**
     * Header 52 kolom persis sesuai Timestamp + seluruh 51 item pada
     * docs/uat/generate_uat_google_form.gs (termasuk 32 kolom TC bercabang
     * lintas Bagian 2A/2B/2C/2D dan kolom opsional Bukti Screenshot).
     *
     * @return list<string>
     */
    protected function getBranchedFourRoleGoogleFormHeaders(): array
    {
        return [
            // Timestamp + Bagian 1 (5 item)
            'Timestamp',
            'Nama Lengkap Penguji',
            'Instansi / Unit Kerja / Kelompok Ternak',
            'Perangkat Uji yang Digunakan',
            'Peramban (Browser) Utama yang Digunakan',
            'Peran Penguji (Menentukan Skenario Pengujian)',

            // Bagian 2A — Publik / Peternak (5 TC)
            '[TC-002] Eksplorasi Peta WebGIS Publik & Filter Layer Tematik Peternakan',
            '[TC-003] Visualisasi Sebaran Penyakit Hewan & Zonasi Risiko Penyakit',
            '[TC-005] Interaksi Asisten AI Veteriner VETA & Layanan CS Puskeswan',
            '[TC-009] Uji Keamanan Akses Publik & Penolakan URL Admin/Internal',
            '[TC-010] Responsivitas Mobile, Tata Letak UI & Kinerja Lintas Peramban',

            // Bagian 2B — Staff Dinas Mode Baca-Saja (8 TC)
            '[TC-001] Autentikasi Staff Dinas & Isolasi Hak Akses RBAC',
            '[TC-002] Eksplorasi Peta WebGIS Dinas & Filter Layer Tematik',
            '[TC-003] Visualisasi Sebaran Penyakit Hewan & Zonasi Risiko EWS',
            '[TC-004] Rekapitulasi Statistik Populasi & Dashboard Eksekutif',
            '[TC-005] Interaksi Asisten AI Veteriner VETA & Rujukan Data Internal',
            '[TC-008] Ekspor Laporan Analitik & Matriks CSV di Dashboard Eksekutif',
            '[TC-009] Uji Keamanan Batasan Mode Baca-Saja (Penolakan URL Admin & Audit)',
            '[TC-010] Responsivitas Mobile, Tata Letak UI & Kinerja Lintas Peramban',

            // Bagian 2C — Admin Dinas Operasional (9 TC)
            '[TC-001] Autentikasi Admin Dinas & Isolasi Menu Operasional RBAC',
            '[TC-002] Eksplorasi Peta WebGIS, Monitoring EWS & Fasilitas RPH',
            '[TC-003] Visualisasi Sebaran Penyakit Hewan, Pencatatan Kasus & Zonasi Risiko EWS',
            '[TC-004] Rekapitulasi Statistik Populasi, Data Peternakan & Produksi Komoditas',
            '[TC-005] Interaksi Asisten AI Veteriner VETA & Verifikasi Jawaban Operasional',
            '[TC-007] Pencatatan Survei Triwulanan, Input Data Baru & Data Fasilitas RPH',
            '[TC-008] Ekspor Laporan Resmi Lintas Modul & Evaluasi UAT',
            '[TC-009] Uji Keamanan Batasan Akses Super Admin (Tata Kelola, Manajemen Akun & Audit)',
            '[TC-010] Responsivitas Mobile, Tata Letak UI & Kinerja Lintas Peramban',

            // Bagian 2D — Super Admin Tata Kelola Lengkap (10 TC)
            '[TC-001] Autentikasi Super Admin & Verifikasi Akses Penuh RBAC',
            '[TC-002] Eksplorasi Peta WebGIS, Drill-Down Kecamatan & Layer Fasilitas',
            '[TC-003] Visualisasi Sebaran Penyakit Hewan, Monitoring EWS & Zonasi Risiko',
            '[TC-004] Rekapitulasi Statistik Populasi, Produksi Komoditas & Dashboard Eksekutif',
            '[TC-005] Interaksi Asisten AI Veteriner VETA & Integrasi CS Puskeswan',
            '[TC-006] Pengelolaan Master Data (Komoditas, Penyakit, RPH) & CS Puskeswan',
            '[TC-007] Pencatatan Survei Triwulanan & Pembaruan Populasi',
            '[TC-008] Ekspor Laporan Resmi Lintas Modul & Manajemen Evaluasi UAT',
            '[TC-009] Tata Kelola Kebijakan Sistem, Firewall IP, RBAC (39/39 Izin / 10 Modul + Evaluasi UAT) & Audit Trail',
            '[TC-010] Responsivitas Mobile, Tata Letak UI & Kinerja Lintas Peramban',

            // Bagian 3 — 10 item SUS + Rekomendasi + Temuan + Bukti Screenshot + Kritik/Saran
            '[SUS-01] Saya berpikir bahwa saya ingin sering menggunakan sistem ini (TernakVerse).',
            '[SUS-02] Saya merasa sistem ini terlalu rumit untuk digunakan.',
            '[SUS-03] Saya merasa sistem ini mudah digunakan.',
            '[SUS-04] Saya membutuhkan bantuan teknis dari orang lain untuk dapat menggunakan sistem ini.',
            '[SUS-05] Saya merasa berbagai fungsi dalam sistem ini terintegrasi dengan sangat baik.',
            '[SUS-06] Saya merasa ada terlalu banyak hal yang tidak konsisten pada sistem ini.',
            '[SUS-07] Saya membayangkan bahwa kebanyakan orang akan belajar menggunakan sistem ini dengan sangat cepat.',
            '[SUS-08] Saya merasa sistem ini sangat membingungkan / canggung saat digunakan.',
            '[SUS-09] Saya merasa sangat percaya diri menggunakan sistem ini.',
            '[SUS-10] Saya perlu mempelajari banyak hal terlebih dahulu sebelum dapat menggunakan sistem ini.',
            'Rekomendasi Kelayakan Peluncuran Sistem (Go-Live)',
            'Temuan Teknis / Kendala / Bug yang Ditemukan (Opsional)',
            'Bukti Screenshot / Dokumentasi Pengujian (Opsional)',
            'Kritik, Saran, dan Masukan Pengembangan TernakVerse',
        ];
    }

    /**
     * Membangun 1 baris respons 52 kolom yang hanya mengisi kolom cabang peran
     * yang diminta sementara 3 cabang lainnya tetap kosong ('').
     *
     * @param  array{
     *     timestamp?: string,
     *     name: string,
     *     organization: string,
     *     devices?: string,
     *     browser?: string,
     *     role: string,
     *     section_2a?: array<string, string>,
     *     section_2b?: array<string, string>,
     *     section_2c?: array<string, string>,
     *     section_2d?: array<string, string>,
     *     sus?: list<string>,
     *     recommendation?: string,
     *     findings?: string,
     *     evidence?: string,
     *     feedback?: string
     * }  $spec
     * @return list<string>
     */
    protected function buildBranchedFourRoleRow(array $spec): array
    {
        $sec2AOrder = ['TC-002', 'TC-003', 'TC-005', 'TC-009', 'TC-010'];
        $sec2BOrder = ['TC-001', 'TC-002', 'TC-003', 'TC-004', 'TC-005', 'TC-008', 'TC-009', 'TC-010'];
        $sec2COrder = ['TC-001', 'TC-002', 'TC-003', 'TC-004', 'TC-005', 'TC-007', 'TC-008', 'TC-009', 'TC-010'];
        $sec2DOrder = ['TC-001', 'TC-002', 'TC-003', 'TC-004', 'TC-005', 'TC-006', 'TC-007', 'TC-008', 'TC-009', 'TC-010'];

        $sec2AValues = array_map(
            static fn (string $code): string => $spec['section_2a'][$code] ?? '',
            $sec2AOrder
        );
        $sec2BValues = array_map(
            static fn (string $code): string => $spec['section_2b'][$code] ?? '',
            $sec2BOrder
        );
        $sec2CValues = array_map(
            static fn (string $code): string => $spec['section_2c'][$code] ?? '',
            $sec2COrder
        );
        $sec2DValues = array_map(
            static fn (string $code): string => $spec['section_2d'][$code] ?? '',
            $sec2DOrder
        );

        $susValues = $spec['sus'] ?? ['5', '1', '5', '1', '5', '1', '5', '1', '5', '1'];

        return array_merge(
            [
                $spec['timestamp'] ?? '2026-12-15 09:00:00',
                $spec['name'],
                $spec['organization'],
                $spec['devices'] ?? 'Laptop / PC Desktop (Windows)',
                $spec['browser'] ?? 'Google Chrome',
                $spec['role'],
            ],
            $sec2AValues,
            $sec2BValues,
            $sec2CValues,
            $sec2DValues,
            $susValues,
            [
                $spec['recommendation'] ?? 'LULUS PENUH (Go-Live Ready) — Siap digunakan operasional dinas & publik tanpa kendala kritis',
                $spec['findings'] ?? '',
                $spec['evidence'] ?? '',
                $spec['feedback'] ?? 'Pengujian berjalan lancar.',
            ]
        );
    }

    public function test_branched_four_role_32_tc_column_csv_imports_all_roles_and_evidence_urls(): void
    {
        $headers = $this->getBranchedFourRoleGoogleFormHeaders();
        $passed = 'Passed (Berhasil Sesuai Ekspektasi)';
        $notes = 'Passed with Notes (Berhasil dengan Catatan Minor)';
        $failed = 'Failed (Gagal / Ditemukan Error)';

        $rows = [
            $this->buildBranchedFourRoleRow([
                'name' => 'T11 Publik Rina Kusuma',
                'organization' => 'Kelompok Ternak Sapi Perah Baturraden',
                'devices' => 'Smartphone (Android)',
                'browser' => 'Google Chrome',
                'role' => 'Publik / Peternak / Masyarakat Umum (5 Kasus Uji — Tanpa Login)',
                'section_2a' => [
                    'TC-002' => $passed,
                    'TC-003' => $failed,
                    'TC-005' => $notes,
                    'TC-009' => $passed,
                    'TC-010' => $passed,
                ],
                'findings' => 'Marker PMK pada peta publik sedikit bertumpuk saat zoom rendah.',
                'evidence' => 'https://drive.google.com/open?id=publikEvidence001',
            ]),
            $this->buildBranchedFourRoleRow([
                'name' => 'T11 Staff Hendra Wijaya',
                'organization' => 'Dinpertan KP Banyumas — Bidang Peternakan',
                'devices' => 'Laptop / PC Desktop (Windows)',
                'browser' => 'Microsoft Edge',
                'role' => 'Staff Dinas — Mode Baca-Saja & Ekspor (8 Kasus Uji)',
                'section_2b' => [
                    'TC-001' => $passed,
                    'TC-002' => $passed,
                    'TC-003' => $passed,
                    'TC-004' => $passed,
                    'TC-005' => $passed,
                    'TC-008' => $notes,
                    'TC-009' => $passed,
                    'TC-010' => $passed,
                ],
                'findings' => '',
                'evidence' => 'https://drive.google.com/open?id=staffEvidence002',
            ]),
            $this->buildBranchedFourRoleRow([
                'name' => 'T11 Admin Dwi Pratiwi',
                'organization' => 'Dinpertan KP Banyumas — Panel Operasional',
                'devices' => 'Laptop / PC Desktop (macOS / Linux)',
                'browser' => 'Mozilla Firefox',
                'role' => 'Admin Dinas — Operasional Panel Dinas (9 Kasus Uji)',
                'section_2c' => [
                    'TC-001' => $passed,
                    'TC-002' => $passed,
                    'TC-003' => $passed,
                    'TC-004' => $passed,
                    'TC-005' => $passed,
                    'TC-007' => $notes,
                    'TC-008' => $passed,
                    'TC-009' => $passed,
                    'TC-010' => $passed,
                ],
                'findings' => 'Input survei triwulanan mendukung angka nol dengan baik.',
                'evidence' => '',
            ]),
            $this->buildBranchedFourRoleRow([
                'name' => 'T11 SuperAdmin Agus Pratama',
                'organization' => 'Diskominfosandi & Dinpertan KP Banyumas',
                'devices' => 'Laptop / PC Desktop (Windows), Smartphone (iOS / iPhone)',
                'browser' => 'Google Chrome',
                'role' => 'Super Admin — Tata Kelola & RBAC Lengkap (10 Kasus Uji)',
                'section_2d' => [
                    'TC-001' => $passed,
                    'TC-002' => $passed,
                    'TC-003' => $passed,
                    'TC-004' => $passed,
                    'TC-005' => $passed,
                    'TC-006' => $notes,
                    'TC-007' => $passed,
                    'TC-008' => $passed,
                    'TC-009' => $passed,
                    'TC-010' => $passed,
                ],
                'findings' => 'Seluruh modul tata kelola, RBAC, dan audit trail terverifikasi.',
                'evidence' => 'https://drive.google.com/open?id=superAdminEvidence004',
            ]),
        ];

        $csvContent = $this->buildCsvString($headers, $rows);
        $csvPath = $this->createTemporaryCsvFile($csvContent);

        $result = $this->uatService->importGoogleFormSpreadsheet($csvPath);

        $this->assertSame(4, $result['total_rows']);
        $this->assertSame(4, $result['imported']);
        $this->assertSame(0, $result['skipped']);
        $this->assertSame([], $result['errors']);
        $this->assertCount(4, $result['submissions']);

        /** @var array<string, UatSubmission> $byRole */
        $byRole = [];
        foreach ($result['submissions'] as $submission) {
            $byRole[$submission->tester_role] = $submission;
        }

        $this->assertSame(['publik', 'staff', 'admin', 'superadmin'], array_keys($byRole));

        // 1. Publik (5 dieksekusi, 5 blocked; TC-003 Failed dari 2A tidak tertimpa kolom kosong 2D)
        $publik = $byRole['publik'];
        $this->assertSame(3, $publik->passed_count);
        $this->assertSame(1, $publik->passed_with_notes_count);
        $this->assertSame(1, $publik->failed_count);
        $this->assertSame(5, $publik->blocked_count);
        $this->assertDatabaseHas('uat_test_results', [
            'uat_submission_id' => $publik->id,
            'test_case_code' => 'TC-003',
            'result' => 'failed',
        ]);
        $this->assertDatabaseHas('uat_test_results', [
            'uat_submission_id' => $publik->id,
            'test_case_code' => 'TC-005',
            'result' => 'passed_with_notes',
        ]);
        $this->assertDatabaseHas('uat_test_results', [
            'uat_submission_id' => $publik->id,
            'test_case_code' => 'TC-001',
            'result' => 'blocked',
        ]);
        $this->assertSame(
            "Marker PMK pada peta publik sedikit bertumpuk saat zoom rendah.\n\nLampiran Bukti: https://drive.google.com/open?id=publikEvidence001",
            $publik->technical_findings
        );

        // 2. Staff Dinas (8 dieksekusi, 2 blocked)
        $staff = $byRole['staff'];
        $this->assertSame(7, $staff->passed_count);
        $this->assertSame(1, $staff->passed_with_notes_count);
        $this->assertSame(0, $staff->failed_count);
        $this->assertSame(2, $staff->blocked_count);
        $this->assertDatabaseHas('uat_test_results', [
            'uat_submission_id' => $staff->id,
            'test_case_code' => 'TC-008',
            'result' => 'passed_with_notes',
        ]);
        $this->assertDatabaseHas('uat_test_results', [
            'uat_submission_id' => $staff->id,
            'test_case_code' => 'TC-006',
            'result' => 'blocked',
        ]);
        $this->assertDatabaseHas('uat_test_results', [
            'uat_submission_id' => $staff->id,
            'test_case_code' => 'TC-007',
            'result' => 'blocked',
        ]);
        $this->assertSame(
            'Lampiran Bukti: https://drive.google.com/open?id=staffEvidence002',
            $staff->technical_findings
        );

        // 3. Admin Dinas (9 dieksekusi, 1 blocked)
        $admin = $byRole['admin'];
        $this->assertSame(8, $admin->passed_count);
        $this->assertSame(1, $admin->passed_with_notes_count);
        $this->assertSame(0, $admin->failed_count);
        $this->assertSame(1, $admin->blocked_count);
        $this->assertDatabaseHas('uat_test_results', [
            'uat_submission_id' => $admin->id,
            'test_case_code' => 'TC-007',
            'result' => 'passed_with_notes',
        ]);
        $this->assertDatabaseHas('uat_test_results', [
            'uat_submission_id' => $admin->id,
            'test_case_code' => 'TC-006',
            'result' => 'blocked',
        ]);

        // 4. Super Admin (10 dieksekusi, 0 blocked)
        $superAdmin = $byRole['superadmin'];
        $this->assertSame(9, $superAdmin->passed_count);
        $this->assertSame(1, $superAdmin->passed_with_notes_count);
        $this->assertSame(0, $superAdmin->failed_count);
        $this->assertSame(0, $superAdmin->blocked_count);
        $this->assertDatabaseHas('uat_test_results', [
            'uat_submission_id' => $superAdmin->id,
            'test_case_code' => 'TC-006',
            'result' => 'passed_with_notes',
        ]);
        $this->assertSame(
            "Seluruh modul tata kelola, RBAC, dan audit trail terverifikasi.\n\nLampiran Bukti: https://drive.google.com/open?id=superAdminEvidence004",
            $superAdmin->technical_findings
        );
    }

    public function test_backtracked_branch_values_are_forced_blocked_and_unsafe_evidence_urls_filtered(): void
    {
        $headers = $this->getBranchedFourRoleGoogleFormHeaders();
        $passed = 'Passed (Berhasil Sesuai Ekspektasi)';
        $failed = 'Failed (Gagal / Ditemukan Error)';

        $row = $this->buildBranchedFourRoleRow([
            'name' => 'T11 Backtrack Sari Melati',
            'organization' => 'Kelompok Ternak Kambing Wangon',
            'role' => 'Publik / Peternak / Masyarakat Umum (5 Kasus Uji — Tanpa Login)',
            'section_2a' => [
                'TC-002' => $passed,
                'TC-003' => $passed,
                'TC-005' => $passed,
                'TC-009' => $passed,
                'TC-010' => $passed,
            ],
            // Simulasi responden sempat berpindah cabang ke 2D lalu kembali ke Publik
            'section_2d' => [
                'TC-001' => $failed,
                'TC-006' => $passed,
            ],
            'findings' => 'Semua fitur portal publik tampil normal.',
            'evidence' => 'javascript:alert(1) https://drive.google.com/file/d/abc123',
        ]);

        $csvContent = $this->buildCsvString($headers, [$row]);
        $csvPath = $this->createTemporaryCsvFile($csvContent);

        $result = $this->uatService->importGoogleFormSpreadsheet($csvPath);

        $this->assertSame(1, $result['imported']);
        $this->assertSame(0, $result['skipped']);
        $this->assertSame([], $result['errors']);

        /** @var UatSubmission $submission */
        $submission = $result['submissions'][0];

        $this->assertSame('publik', $submission->tester_role);
        $this->assertSame(5, $submission->passed_count);
        $this->assertSame(0, $submission->failed_count);
        $this->assertSame(5, $submission->blocked_count);

        $this->assertDatabaseHas('uat_test_results', [
            'uat_submission_id' => $submission->id,
            'test_case_code' => 'TC-001',
            'result' => 'blocked',
        ]);
        $this->assertDatabaseHas('uat_test_results', [
            'uat_submission_id' => $submission->id,
            'test_case_code' => 'TC-006',
            'result' => 'blocked',
        ]);

        $this->assertNotNull($submission->technical_findings);
        $this->assertStringContainsString(
            'Lampiran Bukti: https://drive.google.com/file/d/abc123',
            $submission->technical_findings
        );
        $this->assertStringNotContainsString('javascript:alert(1)', $submission->technical_findings);
    }

    public function test_three_key_role_aware_deduplication_imports_distinct_roles_and_skips_same_role_reimport(): void
    {
        $headers = $this->getBranchedFourRoleGoogleFormHeaders();
        $passed = 'Passed (Berhasil Sesuai Ekspektasi)';
        $respondentName = 'T11 MultiRole Fajar Nugroho';
        $organization = 'Dinpertan KP Banyumas — Tim Evaluasi';

        $staffRow = $this->buildBranchedFourRoleRow([
            'name' => $respondentName,
            'organization' => $organization,
            'role' => 'Staff Dinas — Mode Baca-Saja & Ekspor (8 Kasus Uji)',
            'section_2b' => [
                'TC-001' => $passed,
                'TC-002' => $passed,
                'TC-003' => $passed,
                'TC-004' => $passed,
                'TC-005' => $passed,
                'TC-008' => $passed,
                'TC-009' => $passed,
                'TC-010' => $passed,
            ],
        ]);

        $adminRow = $this->buildBranchedFourRoleRow([
            'name' => $respondentName,
            'organization' => $organization,
            'role' => 'Admin Dinas — Operasional Panel Dinas (9 Kasus Uji)',
            'section_2c' => [
                'TC-001' => $passed,
                'TC-002' => $passed,
                'TC-003' => $passed,
                'TC-004' => $passed,
                'TC-005' => $passed,
                'TC-007' => $passed,
                'TC-008' => $passed,
                'TC-009' => $passed,
                'TC-010' => $passed,
            ],
        ]);

        $bothRolesPath = $this->createTemporaryCsvFile($this->buildCsvString($headers, [$staffRow, $adminRow]));
        $firstResult = $this->uatService->importGoogleFormSpreadsheet($bothRolesPath);

        $this->assertSame(2, $firstResult['total_rows']);
        $this->assertSame(2, $firstResult['imported']);
        $this->assertSame(0, $firstResult['skipped']);
        $this->assertSame([], $firstResult['errors']);

        // Impor ulang baris Staff Dinas yang sama harus dilewati oleh deduplikasi 3 kunci
        $staffOnlyPath = $this->createTemporaryCsvFile($this->buildCsvString($headers, [$staffRow]));
        $secondResult = $this->uatService->importGoogleFormSpreadsheet($staffOnlyPath);

        $this->assertSame(1, $secondResult['total_rows']);
        $this->assertSame(0, $secondResult['imported']);
        $this->assertSame(1, $secondResult['skipped']);
        $this->assertSame([], $secondResult['errors']);

        $storedRoles = UatSubmission::where('respondent_name', $respondentName)
            ->where('organization', $organization)
            ->orderBy('tester_role')
            ->pluck('tester_role')
            ->all();

        $this->assertSame(['admin', 'staff'], $storedRoles);
    }

    public function test_binary_xlsx_import_handles_formula_injection_safely_and_truncates_oversized_cells(): void
    {
        $headers = $this->getBranchedFourRoleGoogleFormHeaders();
        $passed = 'Passed (Berhasil Sesuai Ekspektasi)';
        $oversizedName = 'T11-XLSX-Name-'.str_repeat('N', 306);
        $oversizedOrganization = 'T11-XLSX-Org-'.str_repeat('O', 307);
        $formulaPayload = "=CMD|'/C calc'!A0";

        $this->assertSame(320, mb_strlen($oversizedName));
        $this->assertSame(320, mb_strlen($oversizedOrganization));

        $row = $this->buildBranchedFourRoleRow([
            'name' => $oversizedName,
            'organization' => $oversizedOrganization,
            'role' => 'Super Admin — Tata Kelola & RBAC Lengkap (10 Kasus Uji)',
            'section_2d' => [
                'TC-001' => $passed,
                'TC-002' => $passed,
                'TC-003' => $passed,
                'TC-004' => $passed,
                'TC-005' => $passed,
                'TC-006' => $passed,
                'TC-007' => $passed,
                'TC-008' => $passed,
                'TC-009' => $passed,
                'TC-010' => $passed,
            ],
            'findings' => $formulaPayload,
        ]);

        $xlsxPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'uat_import_'.bin2hex(random_bytes(8)).'.xlsx';

        try {
            $spreadsheet = new Spreadsheet;
            $sheet = $spreadsheet->getActiveSheet();

            foreach ($headers as $colIndex => $headerValue) {
                $colLetter = Coordinate::stringFromColumnIndex($colIndex + 1);
                $sheet->setCellValue("{$colLetter}1", $headerValue);
            }

            foreach ($row as $colIndex => $cellValue) {
                $colLetter = Coordinate::stringFromColumnIndex($colIndex + 1);
                // Biarkan formula '=CMD|...' ditulis sebagai formula cell asli di XLSX
                // untuk memastikan importer tidak mengeksekusi evaluasi formula saat load.
                $sheet->setCellValue("{$colLetter}2", $cellValue);
            }

            $writer = new Xlsx($spreadsheet);
            $writer->setPreCalculateFormulas(false);
            $writer->save($xlsxPath);
            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);

            $result = $this->uatService->importGoogleFormSpreadsheet($xlsxPath);

            $this->assertSame(1, $result['total_rows']);
            $this->assertSame(1, $result['imported']);
            $this->assertSame(0, $result['skipped']);
            $this->assertSame([], $result['errors']);

            /** @var UatSubmission $submission */
            $submission = $result['submissions'][0];

            $this->assertSame('superadmin', $submission->tester_role);
            $this->assertSame(10, $submission->passed_count);
            $this->assertSame(0, $submission->blocked_count);
            $this->assertLessThanOrEqual(255, mb_strlen($submission->respondent_name));
            $this->assertLessThanOrEqual(255, mb_strlen($submission->organization));
            $this->assertSame(mb_substr($oversizedName, 0, 255), $submission->respondent_name);
            $this->assertSame(mb_substr($oversizedOrganization, 0, 255), $submission->organization);
            $this->assertSame($formulaPayload, $submission->technical_findings);
        } finally {
            if (is_file($xlsxPath)) {
                @unlink($xlsxPath);
            }
        }

        $this->assertFileDoesNotExist($xlsxPath);
    }
}
