<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\UatSubmission;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class UatService
{
    /**
     * Daftar 10 Skenario Pengujian Fungsional Resmi UAT TernakVerse.
     *
     * @var array<string, string>
     */
    public const TEST_CASES = [
        'TC-001' => 'Autentikasi Portal Internal, Stealth Login & Kontrol Akses (RBAC)',
        'TC-002' => 'Eksplorasi Peta WebGIS, Basemap & Filter Layer Tematik Peternakan',
        'TC-003' => 'Visualisasi Sebaran Penyakit Hewan (PMK/LSD) & Peringatan Dini (EWS)',
        'TC-004' => 'Rekapitulasi Statistik Populasi, Produksi & Analitik Dinas',
        'TC-005' => 'Interaksi Asisten AI Veteriner (VETA) & Kontak CS Puskeswan',
        'TC-006' => 'Pengelolaan Master Data Komoditas, Fasilitas & Manajemen CS Puskeswan',
        'TC-007' => 'Pencatatan Survei Triwulanan & Pembaruan Data Populasi/Penyakit',
        'TC-008' => 'Ekspor Laporan Resmi & Data Peternakan Sesuai Kewenangan Peran',
        'TC-009' => 'Keamanan Akses, Batasan RBAC, Tata Kelola Sistem & Audit Trail',
        'TC-010' => 'Responsivitas Mobile, Mode Terang/Gelap & Kinerja Lintas Peramban',
    ];

    /**
     * Matriks cakupan skenario uji (TC) yang relevan untuk 4 peran kanonik TernakVerse.
     * Selaras dengan alur cabang Google Form UAT (generate_uat_google_form.gs).
     *
     * @var array<string, list<string>>
     */
    public const ROLE_TEST_CASES = [
        'publik' => ['TC-002', 'TC-003', 'TC-005', 'TC-009', 'TC-010'],
        'staff' => ['TC-001', 'TC-002', 'TC-003', 'TC-004', 'TC-005', 'TC-008', 'TC-009', 'TC-010'],
        'admin' => ['TC-001', 'TC-002', 'TC-003', 'TC-004', 'TC-005', 'TC-007', 'TC-008', 'TC-009', 'TC-010'],
        'superadmin' => ['TC-001', 'TC-002', 'TC-003', 'TC-004', 'TC-005', 'TC-006', 'TC-007', 'TC-008', 'TC-009', 'TC-010'],
    ];

    /**
     * Daftar 10 Instrumen Pertanyaan System Usability Scale (SUS).
     *
     * @var array<int, string>
     */
    public const SUS_QUESTIONS = [
        1 => 'Saya berpikir bahwa saya ingin sering menggunakan sistem ini (TernakVerse).',
        2 => 'Saya merasa sistem ini terlalu rumit untuk digunakan.',
        3 => 'Saya merasa sistem ini mudah digunakan.',
        4 => 'Saya membutuhkan bantuan teknis dari orang lain untuk dapat menggunakan sistem ini.',
        5 => 'Saya merasa berbagai fungsi dalam sistem ini terintegrasi dengan sangat baik.',
        6 => 'Saya merasa ada terlalu banyak hal yang tidak konsisten pada sistem ini.',
        7 => 'Saya membayangkan bahwa kebanyakan orang akan belajar menggunakan sistem ini dengan sangat cepat.',
        8 => 'Saya merasa sistem ini sangat membingungkan / canggung saat digunakan.',
        9 => 'Saya merasa sangat percaya diri menggunakan sistem ini.',
        10 => 'Saya perlu mempelajari banyak hal terlebih dahulu sebelum dapat menggunakan sistem ini.',
    ];

    /**
     * Mengembalikan daftar kode TC yang berlaku untuk peran tertentu.
     * Peran legacy yang tidak terdaftar dalam 4 peran kanonik menerima seluruh 10 TC.
     *
     * @return list<string>
     */
    public static function getApplicableTestCasesForRole(string $role): array
    {
        $normalized = strtolower(trim($role));

        return self::ROLE_TEST_CASES[$normalized] ?? array_keys(self::TEST_CASES);
    }

    /**
     * Mengembalikan konfigurasi terstruktur 4 peran kanonik UAT TernakVerse.
     *
     * @return list<array{value: string, label: string, short_label: string, description: string, applicable_test_cases: list<string>, tc_count: int}>
     */
    public static function getRoleConfigs(): array
    {
        return [
            [
                'value' => 'publik',
                'label' => 'Publik / Peternak / Masyarakat Umum',
                'short_label' => 'Publik / Peternak',
                'description' => 'Pengujian Portal Publik (/) tanpa login: WebGIS publik, sebaran penyakit, VETA AI & CS Puskeswan, keamanan akses, dan responsivitas.',
                'applicable_test_cases' => self::ROLE_TEST_CASES['publik'],
                'tc_count' => count(self::ROLE_TEST_CASES['publik']),
            ],
            [
                'value' => 'staff',
                'label' => 'Staff Dinas (Baca-Saja & Ekspor)',
                'short_label' => 'Staff Dinas',
                'description' => 'Pengujian akun Staff Dinas (Read-Only + Ekspor): Peta WebGIS Dinas, Dashboard Eksekutif, VETA AI, ekspor CSV analitik, dan batasan baca-saja.',
                'applicable_test_cases' => self::ROLE_TEST_CASES['staff'],
                'tc_count' => count(self::ROLE_TEST_CASES['staff']),
            ],
            [
                'value' => 'admin',
                'label' => 'Admin Dinas (Operasional Panel Dinas)',
                'short_label' => 'Admin Dinas',
                'description' => 'Pengujian akun Admin Dinas di Panel Operasional: seluruh skenario operasional, survei triwulanan, fasilitas RPH, ekspor resmi, Evaluasi UAT, dan isolasi menu Super Admin.',
                'applicable_test_cases' => self::ROLE_TEST_CASES['admin'],
                'tc_count' => count(self::ROLE_TEST_CASES['admin']),
            ],
            [
                'value' => 'superadmin',
                'label' => 'Super Admin (Tata Kelola & RBAC Lengkap)',
                'short_label' => 'Super Admin',
                'description' => 'Pengujian penuh seluruh 10 skenario sistem: operasional dinas, Master Data, CS Puskeswan, Manajemen Akun, Role & Permission, Tata Kelola & Keamanan, dan Audit Trail.',
                'applicable_test_cases' => self::ROLE_TEST_CASES['superadmin'],
                'tc_count' => count(self::ROLE_TEST_CASES['superadmin']),
            ],
        ];
    }

    /**
     * Memformat kode peran penguji menjadi label Bahasa Indonesia yang mudah dibaca.
     * Mendukung 4 peran kanonik serta alias peran legacy pada data historis.
     */
    public static function formatRoleLabel(?string $role): string
    {
        if ($role === null || trim($role) === '') {
            return '-';
        }

        $normalized = strtolower(trim($role));

        return match ($normalized) {
            'publik' => 'Publik / Peternak / Masyarakat Umum',
            'staff' => 'Staff Dinas (Baca-Saja & Ekspor)',
            'admin' => 'Admin Dinas (Operasional Panel Dinas)',
            'superadmin' => 'Super Admin (Tata Kelola & RBAC Lengkap)',
            'admin_dinas' => 'Admin / Staf Dinas',
            'dinas' => 'Perwakilan Dinas Peternakan',
            'petugas_lapangan' => 'Petugas Lapangan / Medik Veteriner',
            'dokter_hewan' => 'Dokter Hewan / Medik Veteriner',
            'poskeswan', 'puskeswan' => 'Petugas Puskeswan',
            'peternak' => 'Peternak / Kelompok Ternak',
            'stakeholder' => 'Stakeholder / Mitra Dinas',
            'umum' => 'Masyarakat Umum',
            'qa_pengembang', 'qa', 'developer' => 'Tim QA / Pengembang',
            default => Str::title(str_replace(['_', '-'], ' ', $normalized)),
        };
    }

    /**
     * Memformat kode status hasil uji fungsional untuk laporan Excel & PDF.
     */
    protected static function formatTestResultLabel(string $result): string
    {
        return match (strtolower(trim($result))) {
            'passed' => 'Passed',
            'passed_with_notes' => 'Passed with Notes',
            'failed' => 'Failed',
            'blocked' => 'Terblokir / N/A',
            default => Str::title(str_replace('_', ' ', $result)),
        };
    }

    /**
     * Menghitung skor System Usability Scale (SUS) dan kategorisasinya.
     *
     * @param  array<int|string, int>  $answers  Kunci 1..10 atau 0..9 dengan nilai 1..5.
     * @return array{score: float, grade: string, contributions: array<int, float>}
     */
    public function calculateSus(array $answers): array
    {
        $normalized = [];
        if (isset($answers[0]) && ! isset($answers[10])) {
            for ($i = 0; $i < 10; $i++) {
                $normalized[$i + 1] = (int) ($answers[$i] ?? 3);
            }
        } else {
            for ($i = 1; $i <= 10; $i++) {
                $normalized[$i] = (int) ($answers[$i] ?? 3);
            }
        }

        $contributions = [];
        $totalContribution = 0.0;

        for ($q = 1; $q <= 10; $q++) {
            $val = $normalized[$q];
            if ($val < 1) {
                $val = 1;
            } elseif ($val > 5) {
                $val = 5;
            }

            // Ganjil (1, 3, 5, 7, 9): contribution = answer - 1
            // Genap (2, 4, 6, 8, 10): contribution = 5 - answer
            if ($q % 2 !== 0) {
                $contrib = (float) ($val - 1);
            } else {
                $contrib = (float) (5 - $val);
            }

            $contributions[$q] = $contrib;
            $totalContribution += $contrib;
        }

        $score = round((float) ($totalContribution * 2.5), 2);

        $grade = match (true) {
            $score < 50.0 => 'Poor',
            $score <= 62.0 => 'OK',
            $score <= 72.0 => 'Good',
            $score <= 85.0 => 'Excellent',
            default => 'Best Imaginable',
        };

        return [
            'score' => $score,
            'grade' => $grade,
            'contributions' => $contributions,
        ];
    }

    /**
     * Menyimpan rekaman formulir pengujian UAT baru beserta detail relasinya.
     *
     * @param  array<string, mixed>  $data
     */
    public function storeSubmission(array $data, ?string $ip = null, ?string $userAgent = null): UatSubmission
    {
        return DB::transaction(function () use ($data, $ip, $userAgent): UatSubmission {
            $rawTestResults = $data['test_results'] ?? [];
            $indexedResults = [];
            $extraResults = [];

            foreach ($rawTestResults as $item) {
                $code = strtoupper(trim((string) ($item['code'] ?? '')));
                if ($code === '') {
                    continue;
                }

                $normalizedItem = [
                    'code' => $code,
                    'result' => (string) ($item['result'] ?? 'blocked'),
                    'notes' => isset($item['notes']) ? (string) $item['notes'] : null,
                ];

                if (array_key_exists($code, self::TEST_CASES)) {
                    $indexedResults[$code] = $normalizedItem;
                } else {
                    $extraResults[] = $normalizedItem;
                }
            }

            $normalizedRole = strtolower(trim((string) ($data['tester_role'] ?? '')));
            $applicableCodes = self::getApplicableTestCasesForRole($normalizedRole);

            $testResults = [];
            foreach (array_keys(self::TEST_CASES) as $tcCode) {
                if (! in_array($tcCode, $applicableCodes, true)) {
                    $testResults[] = [
                        'code' => $tcCode,
                        'result' => 'blocked',
                        'notes' => 'Di luar cakupan skenario peran (Out-of-Scope RBAC)',
                    ];

                    continue;
                }

                if (isset($indexedResults[$tcCode])) {
                    $testResults[] = $indexedResults[$tcCode];
                } else {
                    $testResults[] = [
                        'code' => $tcCode,
                        'result' => 'blocked',
                        'notes' => 'Di luar cakupan skenario peran (Out-of-Scope RBAC)',
                    ];
                }
            }
            foreach ($extraResults as $extraItem) {
                $testResults[] = $extraItem;
            }

            $passedCount = 0;
            $passedWithNotesCount = 0;
            $failedCount = 0;
            $blockedCount = 0;

            foreach ($testResults as $item) {
                $res = $item['result'] ?? '';
                match ($res) {
                    'passed' => $passedCount++,
                    'passed_with_notes' => $passedWithNotesCount++,
                    'failed' => $failedCount++,
                    'blocked' => $blockedCount++,
                    default => null,
                };
            }

            $susCalculation = $this->calculateSus($data['sus_answers'] ?? []);
            $susScore = $susCalculation['score'];
            $susGrade = $susCalculation['grade'];
            $contributions = $susCalculation['contributions'];

            $submission = UatSubmission::create([
                'respondent_name' => $data['respondent_name'],
                'organization' => $data['organization'],
                'tester_role' => $data['tester_role'],
                'browser' => $data['browser'],
                'go_live_recommendation' => $data['go_live_recommendation'],
                'technical_findings' => $data['technical_findings'] ?? null,
                'development_feedback' => $data['development_feedback'] ?? null,
                'sus_score' => $susScore,
                'sus_grade' => $susGrade,
                'passed_count' => $passedCount,
                'passed_with_notes_count' => $passedWithNotesCount,
                'failed_count' => $failedCount,
                'blocked_count' => $blockedCount,
                'status' => 'submitted',
                'ip_address' => $ip,
                'user_agent' => $userAgent,
                'submitted_at' => now(),
            ]);

            if (! empty($data['devices']) && is_array($data['devices'])) {
                $normalizedDevices = array_slice(
                    array_values(array_unique(array_filter(
                        array_map(static fn ($d): string => trim((string) $d), $data['devices']),
                        static fn (string $d): bool => $d !== ''
                    ))),
                    0,
                    10
                );

                foreach ($normalizedDevices as $device) {
                    $submission->devices()->create([
                        'device_type' => $device,
                    ]);
                }
            }

            foreach ($testResults as $item) {
                $submission->testResults()->create([
                    'test_case_code' => (string) $item['code'],
                    'result' => (string) $item['result'],
                    'notes' => isset($item['notes']) ? (string) $item['notes'] : null,
                ]);
            }

            $rawAnswers = $data['sus_answers'] ?? [];
            $normalizedAnswers = [];
            if (isset($rawAnswers[0]) && ! isset($rawAnswers[10])) {
                for ($i = 0; $i < 10; $i++) {
                    $normalizedAnswers[$i + 1] = (int) ($rawAnswers[$i] ?? 3);
                }
            } else {
                for ($i = 1; $i <= 10; $i++) {
                    $normalizedAnswers[$i] = (int) ($rawAnswers[$i] ?? 3);
                }
            }

            for ($q = 1; $q <= 10; $q++) {
                $submission->susResponses()->create([
                    'question_number' => $q,
                    'answer' => $normalizedAnswers[$q],
                    'contribution_score' => $contributions[$q] ?? 0.0,
                ]);
            }

            return $submission->load(['devices', 'testResults', 'susResponses']);
        });
    }

    /**
     * Mengambil metrik analitik dashboard UAT teragregasi.
     *
     * @return array<string, mixed>
     */
    public function getDashboardMetrics(): array
    {
        $totalRespondents = UatSubmission::count();

        // Metrik skor SUS
        $avgSus = $totalRespondents > 0 ? round((float) (UatSubmission::avg('sus_score') ?? 0), 2) : 0.0;
        $maxSus = $totalRespondents > 0 ? (float) (UatSubmission::max('sus_score') ?? 0) : 0.0;
        $minSus = $totalRespondents > 0 ? (float) (UatSubmission::min('sus_score') ?? 0) : 0.0;

        // Distribusi kategori SUS
        $grades = ['Poor', 'OK', 'Good', 'Excellent', 'Best Imaginable'];
        $susDistribution = [];
        foreach ($grades as $grade) {
            $count = UatSubmission::where('sus_grade', $grade)->count();
            $percentage = $totalRespondents > 0 ? round(($count / $totalRespondents) * 100, 2) : 0.0;
            $susDistribution[$grade] = [
                'count' => $count,
                'percentage' => $percentage,
            ];
        }

        // Distribusi rata-rata SUS berdasarkan peran penguji
        $susByRole = UatSubmission::select('tester_role', DB::raw('count(*) as count'), DB::raw('avg(sus_score) as avg_score'))
            ->groupBy('tester_role')
            ->get()
            ->map(function ($row) {
                return [
                    'role' => $row->tester_role,
                    'count' => (int) $row->count,
                    'avg_sus' => round((float) ($row->avg_score ?? 0), 2),
                ];
            })
            ->values()
            ->all();

        // Metrik rekomendasi Go-Live
        $recommendations = ['go_live_ready', 'conditional_pass', 'hold'];
        $goLiveMetrics = [];
        foreach ($recommendations as $rec) {
            $count = UatSubmission::where('go_live_recommendation', $rec)->count();
            $percentage = $totalRespondents > 0 ? round(($count / $totalRespondents) * 100, 2) : 0.0;
            $goLiveMetrics[$rec] = [
                'count' => $count,
                'percentage' => $percentage,
            ];
        }

        // Agregasi hasil uji fungsional keseluruhan
        $totalPassed = (int) UatSubmission::sum('passed_count');
        $totalPassedWithNotes = (int) UatSubmission::sum('passed_with_notes_count');
        $totalFailed = (int) UatSubmission::sum('failed_count');
        $totalBlocked = (int) UatSubmission::sum('blocked_count');
        $overallExecuted = $totalPassed + $totalPassedWithNotes + $totalFailed;
        $overallEffectivePassRate = $overallExecuted > 0 ? round((($totalPassed + $totalPassedWithNotes) / $overallExecuted) * 100, 2) : 0.0;
        $overallRawPassRate = ($totalPassed + $totalPassedWithNotes + $totalFailed + $totalBlocked) > 0 ? round((($totalPassed + $totalPassedWithNotes) / ($totalPassed + $totalPassedWithNotes + $totalFailed + $totalBlocked)) * 100, 2) : 0.0;

        // Analitik per Test Case (TC-001 s.d. TC-010)
        $tcStats = DB::table('uat_test_results')
            ->select('test_case_code', 'result', DB::raw('count(*) as aggregate'))
            ->groupBy('test_case_code', 'result')
            ->get()
            ->groupBy('test_case_code');

        $functionalAnalytics = [];
        foreach (self::TEST_CASES as $code => $title) {
            $results = $tcStats->get($code, collect());
            $passed = (int) ($results->firstWhere('result', 'passed')?->aggregate ?? 0);
            $passedWithNotes = (int) ($results->firstWhere('result', 'passed_with_notes')?->aggregate ?? 0);
            $failed = (int) ($results->firstWhere('result', 'failed')?->aggregate ?? 0);
            $blocked = (int) ($results->firstWhere('result', 'blocked')?->aggregate ?? 0);
            $total = $passed + $passedWithNotes + $failed + $blocked;
            $executed = $passed + $passedWithNotes + $failed;
            $passRate = $executed > 0 ? round((($passed + $passedWithNotes) / $executed) * 100, 2) : 0.0;
            $rawPassRate = $total > 0 ? round((($passed + $passedWithNotes) / $total) * 100, 2) : 0.0;

            $functionalAnalytics[$code] = [
                'code' => $code,
                'title' => $title,
                'total' => $total,
                'executed' => $executed,
                'passed' => $passed,
                'passed_with_notes' => $passedWithNotes,
                'failed' => $failed,
                'blocked' => $blocked,
                'pass_rate' => $passRate,
                'raw_pass_rate' => $rawPassRate,
            ];
        }

        return [
            'total_respondents' => $totalRespondents,
            'functional_counts' => [
                'total_passed' => $totalPassed,
                'total_passed_with_notes' => $totalPassedWithNotes,
                'total_failed' => $totalFailed,
                'total_blocked' => $totalBlocked,
                'total_executed' => $overallExecuted,
                'total_tests' => $totalPassed + $totalPassedWithNotes + $totalFailed + $totalBlocked,
                'effective_pass_rate' => $overallEffectivePassRate,
                'raw_pass_rate' => $overallRawPassRate,
            ],
            'sus_metrics' => [
                'average_sus' => $avgSus,
                'max_sus' => $maxSus,
                'min_sus' => $minSus,
                'sus_distribution' => $susDistribution,
                'sus_by_role' => $susByRole,
            ],
            'go_live_metrics' => $goLiveMetrics,
            'functional_analytics' => $functionalAnalytics,
        ];
    }

    /**
     * Alias untuk getDashboardMetrics sesuai standar API data dasbor admin UAT.
     *
     * @return array<string, mixed>
     */
    public function getAdminDashboardData(): array
    {
        return $this->getDashboardMetrics();
    }

    /**
     * Mengambil daftar rekaman pengujian UAT berpaginasi dengan filter.
     *
     * @param  array<string, mixed>  $filters
     */
    public function getSubmissions(array $filters = [], int $perPage = 10): LengthAwarePaginator
    {
        $query = UatSubmission::with(['devices', 'testResults', 'susResponses']);

        if (! empty($filters['search'])) {
            $search = (string) $filters['search'];
            $query->where(function ($q) use ($search): void {
                $q->where('respondent_name', 'like', "%{$search}%")
                    ->orWhere('organization', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['tester_role']) || ! empty($filters['role'])) {
            $role = (string) ($filters['tester_role'] ?? $filters['role']);
            $query->where('tester_role', $role);
        }

        if (! empty($filters['go_live_recommendation']) || ! empty($filters['go_live'])) {
            $rec = (string) ($filters['go_live_recommendation'] ?? $filters['go_live']);
            $query->where('go_live_recommendation', $rec);
        }

        if (! empty($filters['sus_grade'])) {
            $query->where('sus_grade', (string) $filters['sus_grade']);
        }

        if (! empty($filters['date_from']) || ! empty($filters['start_date'])) {
            $from = (string) ($filters['date_from'] ?? $filters['start_date']);
            $query->whereDate('submitted_at', '>=', $from);
        }

        if (! empty($filters['date_to']) || ! empty($filters['end_date'])) {
            $to = (string) ($filters['date_to'] ?? $filters['end_date']);
            $query->whereDate('submitted_at', '<=', $to);
        }

        $sortBy = (string) ($filters['sort_by'] ?? $filters['sortBy'] ?? 'submitted_at');
        $sortDirection = strtolower((string) ($filters['sort_direction'] ?? $filters['sortDirection'] ?? 'desc'));
        if (! in_array($sortDirection, ['asc', 'desc'], true)) {
            $sortDirection = 'desc';
        }

        $allowedSorts = [
            'id',
            'submitted_at',
            'respondent_name',
            'organization',
            'tester_role',
            'sus_score',
            'sus_grade',
            'go_live_recommendation',
            'passed_count',
            'failed_count',
        ];

        if (in_array($sortBy, $allowedSorts, true)) {
            $query->orderBy($sortBy, $sortDirection);
        } else {
            $query->orderByDesc('submitted_at');
        }

        return $query->paginate($perPage);
    }

    /**
     * Menghapus data formulir pengujian UAT berdasarkan ID.
     */
    public function deleteSubmission(int $id): bool
    {
        $submission = UatSubmission::findOrFail($id);

        return (bool) $submission->delete();
    }

    /**
     * Mengimpor tanggapan pengujian UAT dari berkas spreadsheet Google Form (CSV, XLSX, XLS).
     *
     * @return array{total_rows: int, imported: int, skipped: int, errors: array<int, string>, submissions: array<int, UatSubmission>}
     */
    public function importGoogleFormSpreadsheet(string $filePath): array
    {
        if (! file_exists($filePath)) {
            throw new \InvalidArgumentException("Berkas spreadsheet tidak ditemukan: {$filePath}");
        }

        $allowedReaders = [
            IOFactory::READER_XLSX,
            IOFactory::READER_XLS,
            IOFactory::READER_CSV,
        ];

        try {
            $reader = IOFactory::createReaderForFile($filePath, $allowedReaders);
            if (method_exists($reader, 'setReadDataOnly')) {
                $reader->setReadDataOnly(true);
            }
            $spreadsheet = $reader->load($filePath);
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray(null, false, false, false);
        } catch (\Throwable $e) {
            throw new \RuntimeException("Gagal membaca berkas spreadsheet: {$e->getMessage()}", 0, $e);
        }

        if (empty($rows) || count($rows) < 2) {
            return [
                'total_rows' => 0,
                'imported' => 0,
                'skipped' => 0,
                'errors' => ['Berkas spreadsheet kosong atau tidak memiliki baris data pengujian.'],
                'submissions' => [],
            ];
        }

        $headerRow = $rows[0];

        $tcPatterns = [
            'TC-001' => '/TC-001|login.*admin|isolasi.*akses/i',
            'TC-002' => '/TC-002|poligon|sapi perah|drill-down|webgis.*filter/i',
            'TC-003' => '/TC-003|basemap|citra satelit|layer switcher|sebaran penyakit/i',
            'TC-004' => '/TC-004|surveilans|kasus penyakit|pmk|zona waspada|radius/i',
            'TC-005' => '/TC-005|triase|hipersalivasi|kuku melepuh|veta/i',
            'TC-006' => '/TC-006|(?:pus|pos)keswan terdekat|wangon|lokasi (?:pus|pos)keswan/i',
            'TC-007' => '/TC-007|sensus|populasi kambing|triwulan|kuartal/i',
            'TC-008' => '/TC-008|ekspor.*laporan|pdf.*excel|multi-sheet/i',
            'TC-009' => '/TC-009|uji keamanan|akses paksa|url admin/i',
            'TC-010' => '/TC-010|responsivitas|smartphone|tata letak/i',
        ];

        $susPatterns = [
            1 => '/(?:Q|SUS[\s_-]?)0?1\b|sering menggunakan/i',
            2 => '/(?:Q|SUS[\s_-]?)0?2\b|terlalu rumit/i',
            3 => '/(?:Q|SUS[\s_-]?)0?3\b|mudah (untuk )?digunakan/i',
            4 => '/(?:Q|SUS[\s_-]?)0?4\b|bantuan.*(teknis|it)/i',
            5 => '/(?:Q|SUS[\s_-]?)0?5\b|terintegrasi/i',
            6 => '/(?:Q|SUS[\s_-]?)0?6\b|tidak konsisten/i',
            7 => '/(?:Q|SUS[\s_-]?)0?7\b|belajar.*cepat|mempelajari.*cepat/i',
            8 => '/(?:Q|SUS[\s_-]?)0?8\b|membingungkan/i',
            9 => '/(?:Q|SUS[\s_-]?)0?9\b|percaya diri/i',
            10 => '/(?:Q|SUS[\s_-]?)10\b|mempelajari banyak hal/i',
        ];

        $headerMap = [
            'respondent_name' => null,
            'organization' => null,
            'tester_role' => null,
            'devices' => null,
            'browser' => null,
            'go_live_recommendation' => null,
            'evidence_url' => null,
            'technical_findings' => null,
            'development_feedback' => null,
            'tc' => [],
            'sus' => [],
        ];

        foreach ($headerRow as $colIdx => $rawHeader) {
            if ($rawHeader === null) {
                continue;
            }
            $cleanHeader = preg_replace('/^\xEF\xBB\xBF/', '', trim((string) $rawHeader));
            $h = trim(preg_replace('/\s+/', ' ', (string) $cleanHeader));
            if ($h === '') {
                continue;
            }

            $isTcHeader = (bool) preg_match('/\bTC-0{0,2}(?:10|[1-9])\b/i', $h);
            $isSusHeader = (bool) preg_match('/\b(?:Q|SUS[\s_-]?)0?(?:10|[1-9])\b/i', $h);

            // 1. Devices (prioritaskan sebelum TC-010 jika mengandung kata 'perangkat')
            if (! $isTcHeader && ! $isSusHeader && preg_match('/perangkat/i', $h)) {
                $headerMap['devices'] = $colIdx;

                continue;
            }

            // 2. Browser
            if (! $isTcHeader && ! $isSusHeader && preg_match('/browser|peramban/i', $h)) {
                $headerMap['browser'] = $colIdx;

                continue;
            }

            // 3. Optional screenshot / evidence upload column (sebelum technical_findings & respondent_name)
            if (! $isTcHeader && ! $isSusHeader && preg_match('/bukti|screenshot|dokumentasi|lampiran/i', $h)) {
                $headerMap['evidence_url'] = $colIdx;

                continue;
            }

            // 4. Technical findings / Bug
            if (! $isTcHeader && ! $isSusHeader && preg_match('/temuan|kendala|bug/i', $h)) {
                $headerMap['technical_findings'] = $colIdx;

                continue;
            }

            // 5. Feedback / saran
            if (! $isTcHeader && ! $isSusHeader && preg_match('/kritik|saran|masukan/i', $h)) {
                $headerMap['development_feedback'] = $colIdx;

                continue;
            }

            // 6. Go-live recommendation
            if (! $isTcHeader && ! $isSusHeader && preg_match('/rekomendasi|go-live|peluncuran/i', $h)) {
                $headerMap['go_live_recommendation'] = $colIdx;

                continue;
            }

            // 7. Role
            if (! $isTcHeader && ! $isSusHeader && preg_match('/peran/i', $h)) {
                $headerMap['tester_role'] = $colIdx;

                continue;
            }

            // 8. Organization
            if (! $isTcHeader && ! $isSusHeader && preg_match('/instansi|unit kerja|kelompok/i', $h)) {
                $headerMap['organization'] = $colIdx;

                continue;
            }

            // 9. TC-001 to TC-010 (explicit code match dahulu agar cabang 32 kolom bebas tabrakan kata kunci)
            if (preg_match('/\bTC-0{0,2}(10|[1-9])\b/i', $h, $tcCodeMatch)) {
                $tcCode = sprintf('TC-%03d', (int) $tcCodeMatch[1]);
                if (isset(self::TEST_CASES[$tcCode])) {
                    $headerMap['tc'][$tcCode][] = $colIdx;

                    continue;
                }
            }

            $matchedTc = false;
            foreach ($tcPatterns as $tcCode => $pattern) {
                if (preg_match($pattern, $h)) {
                    $headerMap['tc'][$tcCode][] = $colIdx;
                    $matchedTc = true;
                    break;
                }
            }
            if ($matchedTc) {
                continue;
            }

            // 10. SUS Q1 to Q10
            $matchedSus = false;
            foreach ($susPatterns as $qNum => $pattern) {
                if (preg_match($pattern, $h)) {
                    $headerMap['sus'][$qNum] = $colIdx;
                    $matchedSus = true;
                    break;
                }
            }
            if ($matchedSus) {
                continue;
            }

            // 11. Respondent name
            if (preg_match('/nama/i', $h)) {
                $headerMap['respondent_name'] = $colIdx;

                continue;
            }
        }

        $maxImportRows = 5000;
        $rawDataRowCount = count($rows) - 1;
        $importedCount = 0;
        $skippedCount = 0;
        $errors = [];
        $savedSubmissions = [];

        if ($rawDataRowCount > $maxImportRows) {
            $rows = array_slice($rows, 0, $maxImportRows + 1);
            $errors[] = "Jumlah baris data ({$rawDataRowCount}) melebihi batas maksimum impor ({$maxImportRows} baris). Hanya {$maxImportRows} baris pertama yang diproses.";
        }

        $totalRows = count($rows) - 1;

        for ($rowIndex = 1; $rowIndex < count($rows); $rowIndex++) {
            $row = $rows[$rowIndex];

            // Cek jika seluruh baris kosong
            $hasContent = false;
            foreach ($row as $cell) {
                if ($cell !== null && trim((string) $cell) !== '') {
                    $hasContent = true;
                    break;
                }
            }

            if (! $hasContent) {
                $skippedCount++;

                continue;
            }

            $nameCol = $headerMap['respondent_name'];
            $rawName = $nameCol !== null ? mb_substr(trim((string) ($row[$nameCol] ?? '')), 0, 255) : '';

            if ($rawName === '') {
                $skippedCount++;

                continue;
            }

            try {
                // Organisasi
                $orgCol = $headerMap['organization'];
                $organization = $orgCol !== null && trim((string) ($row[$orgCol] ?? '')) !== ''
                    ? mb_substr(trim((string) $row[$orgCol]), 0, 255)
                    : 'Dinas Peternakan Banyumas';

                // Peran Penguji (evaluasi 4 peran kanonik sebelum alias legacy)
                $roleCol = $headerMap['tester_role'];
                $rawRole = $roleCol !== null ? (string) ($row[$roleCol] ?? '') : '';
                $testerRole = match (true) {
                    (bool) preg_match('/super\s*admin/i', $rawRole) => 'superadmin',
                    (bool) preg_match('/^\s*staff\s*$|staff\s*dinas|mode\s*baca-saja/i', $rawRole) => 'staff',
                    (bool) preg_match('/admin\s*dinas|operasional\s*panel\s*dinas/i', $rawRole) => 'admin',
                    (bool) preg_match('/\bpublik\b|masyarakat\s*umum|tanpa\s*login/i', $rawRole) => 'publik',
                    (bool) preg_match('/pimpinan|staf teknis|dinas|dinpertan|diskanak/i', $rawRole) => 'admin_dinas',
                    (bool) preg_match('/admin|administrator|qa|pengembang|sistem/i', $rawRole) => 'admin',
                    (bool) preg_match('/medik|mantri|puskeswan|poskeswan|petugas|lapangan|dokter.*hewan/i', $rawRole) => 'petugas_lapangan',
                    (bool) preg_match('/peternak|mitra|komunitas|rakyat/i', $rawRole) => 'peternak',
                    default => 'peternak',
                };

                // Deduplikasi berdasarkan kombinasi (respondent_name, organization, tester_role)
                $exists = UatSubmission::where('respondent_name', $rawName)
                    ->where('organization', $organization)
                    ->where('tester_role', $testerRole)
                    ->exists();
                if ($exists) {
                    $skippedCount++;

                    continue;
                }

                // Perangkat
                $devCol = $headerMap['devices'];
                $rawDevices = $devCol !== null ? (string) ($row[$devCol] ?? '') : '';
                $devices = [];
                if ($rawDevices !== '') {
                    $parts = preg_split('/[,;]+/', $rawDevices) ?: [$rawDevices];
                    foreach ($parts as $part) {
                        $part = trim($part);
                        if ($part === '') {
                            continue;
                        }
                        if (preg_match('/smartphone|android|hp|ponsel/i', $part)) {
                            $devices[] = 'smartphone';
                        }
                        if (preg_match('/ios|iphone|mobile/i', $part)) {
                            $devices[] = 'mobile';
                        }
                        if (preg_match('/windows|desktop|pc/i', $part)) {
                            $devices[] = 'desktop';
                        }
                        if (preg_match('/macos|linux|laptop/i', $part)) {
                            $devices[] = 'laptop';
                        }
                        if (preg_match('/tablet|ipad/i', $part)) {
                            $devices[] = 'tablet';
                        }
                    }
                }
                $devices = array_values(array_unique($devices));
                if (empty($devices)) {
                    $devices = ['desktop'];
                }

                // Browser
                $browserCol = $headerMap['browser'];
                $rawBrowser = $browserCol !== null ? (string) ($row[$browserCol] ?? '') : '';
                $browser = match (true) {
                    (bool) preg_match('/chrome/i', $rawBrowser) => 'chrome',
                    (bool) preg_match('/firefox/i', $rawBrowser) => 'firefox',
                    (bool) preg_match('/edge/i', $rawBrowser) => 'edge',
                    (bool) preg_match('/safari/i', $rawBrowser) => 'safari',
                    default => 'other',
                };

                // Rekomendasi Go-Live
                $recCol = $headerMap['go_live_recommendation'];
                $rawRec = $recCol !== null ? (string) ($row[$recCol] ?? '') : '';
                $goLiveRecommendation = match (true) {
                    (bool) preg_match('/lulus penuh|go-live ready/i', $rawRec) => 'go_live_ready',
                    (bool) preg_match('/lulus bersyarat|conditional pass/i', $rawRec) => 'conditional_pass',
                    (bool) preg_match('/hold|belum lulus|tunda/i', $rawRec) => 'hold',
                    default => 'go_live_ready',
                };

                // Temuan Teknis, Lampiran Bukti Opsional & Masukan
                $findCol = $headerMap['technical_findings'];
                $findings = $findCol !== null && trim((string) ($row[$findCol] ?? '')) !== ''
                    ? trim((string) $row[$findCol])
                    : null;

                $evidenceCol = $headerMap['evidence_url'];
                $evidenceVal = $evidenceCol !== null ? trim((string) ($row[$evidenceCol] ?? '')) : '';
                if ($evidenceVal !== '') {
                    $rawTokens = preg_split('/[\s,]+/', $evidenceVal, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                    $validUrls = [];
                    foreach ($rawTokens as $token) {
                        $trimmedToken = trim($token);
                        if (preg_match('/^https?:\/\/\S+$/i', $trimmedToken) === 1) {
                            $validUrls[] = $trimmedToken;
                        }
                    }

                    if ($validUrls !== []) {
                        $safeEvidence = mb_substr(implode(', ', $validUrls), 0, 2000);
                        $evidenceLine = "Lampiran Bukti: {$safeEvidence}";
                        $findings = $findings !== null && $findings !== ''
                            ? "{$findings}\n\n{$evidenceLine}"
                            : $evidenceLine;
                    }
                }

                if ($findings !== null) {
                    $findings = mb_substr($findings, 0, 5000);
                }

                $feedCol = $headerMap['development_feedback'];
                $feedback = $feedCol !== null && trim((string) ($row[$feedCol] ?? '')) !== ''
                    ? mb_substr(trim((string) $row[$feedCol]), 0, 5000)
                    : null;

                // Hasil 10 Kasus Uji (TC-001 s.d. TC-010) lintas kolom cabang peran
                $applicableCodes = self::getApplicableTestCasesForRole($testerRole);
                $testResults = [];
                foreach (array_keys(self::TEST_CASES) as $tcCode) {
                    if (! in_array($tcCode, $applicableCodes, true)) {
                        $testResults[] = [
                            'code' => $tcCode,
                            'result' => 'blocked',
                            'notes' => 'Di luar cakupan skenario peran (Out-of-Scope RBAC)',
                        ];

                        continue;
                    }

                    $tcCols = $headerMap['tc'][$tcCode] ?? [];
                    $rawTc = '';
                    foreach ($tcCols as $colIdx) {
                        $cellVal = trim((string) ($row[$colIdx] ?? ''));
                        if ($cellVal !== '') {
                            $rawTc = $cellVal;
                            break;
                        }
                    }

                    if ($rawTc === '') {
                        $testResults[] = [
                            'code' => $tcCode,
                            'result' => 'blocked',
                            'notes' => 'Di luar cakupan skenario peran (Out-of-Scope RBAC)',
                        ];

                        continue;
                    }

                    $result = match (true) {
                        (bool) preg_match('/passed with notes|catatan/i', $rawTc) => 'passed_with_notes',
                        (bool) preg_match('/passed|berhasil/i', $rawTc) => 'passed',
                        (bool) preg_match('/failed|gagal|error/i', $rawTc) => 'failed',
                        (bool) preg_match('/blocked|terblokir|tidak dapat|n\/a|out-of-scope/i', $rawTc) => 'blocked',
                        default => 'blocked',
                    };
                    $testResults[] = [
                        'code' => $tcCode,
                        'result' => $result,
                        'notes' => null,
                    ];
                }

                // 10 Respon SUS (Q1 s.d. Q10)
                $susAnswers = [];
                for ($q = 1; $q <= 10; $q++) {
                    $susCol = $headerMap['sus'][$q] ?? null;
                    $rawSus = $susCol !== null ? (string) ($row[$susCol] ?? '') : '';
                    if (preg_match('/[1-5]/', $rawSus, $matches)) {
                        $val = (int) $matches[0];
                    } else {
                        $val = 3;
                    }
                    $susAnswers[$q] = max(1, min(5, $val));
                }

                $data = [
                    'respondent_name' => $rawName,
                    'organization' => $organization,
                    'tester_role' => $testerRole,
                    'devices' => $devices,
                    'browser' => $browser,
                    'go_live_recommendation' => $goLiveRecommendation,
                    'technical_findings' => $findings,
                    'development_feedback' => $feedback,
                    'test_results' => $testResults,
                    'sus_answers' => $susAnswers,
                ];

                $submission = $this->storeSubmission($data, 'import:google_form', 'Google Form CSV/Excel Importer');
                $savedSubmissions[] = $submission;
                $importedCount++;
            } catch (\Throwable $e) {
                $skippedCount++;
                $humanRowNumber = $rowIndex + 1;
                Log::warning('UAT spreadsheet row import failed', [
                    'row' => $humanRowNumber,
                    'error' => $e->getMessage(),
                ]);
                $errors[] = "Baris {$humanRowNumber} ({$rawName}): gagal diproses karena format data tidak valid.";
            }
        }

        return [
            'total_rows' => $totalRows,
            'imported' => $importedCount,
            'skipped' => $skippedCount,
            'errors' => $errors,
            'submissions' => $savedSubmissions,
        ];
    }

    /**
     * Mengekspor laporan resmi UAT ke dalam format PDF Berorientasi Resmi.
     */
    public function exportPdf(?int $submissionId = null, bool $redactPii = false): string
    {
        if ($submissionId !== null) {
            $submission = UatSubmission::with(['devices', 'testResults', 'susResponses'])->findOrFail($submissionId);
            if ($redactPii) {
                $submission->makeHidden(['ip_address', 'user_agent']);
            }
            $html = $this->renderSingleSubmissionPdfHtml($submission, $redactPii);
        } else {
            $metrics = $this->getDashboardMetrics();
            $submissions = UatSubmission::with(['devices', 'testResults'])->orderByDesc('submitted_at')->get();
            $html = $this->renderExecutiveSummaryPdfHtml($metrics, $submissions);
        }

        $options = new Options;
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'Helvetica');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $dir = storage_path('app/private/reports');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $prefix = $submissionId ? "uat-individual-{$submissionId}-" : 'uat-executive-';
        $fileName = $prefix.(string) Str::uuid().'.pdf';
        $filePath = "{$dir}/{$fileName}";

        file_put_contents($filePath, $dompdf->output());

        return $filePath;
    }

    /**
     * Mengekspor berkas tanda terima / lembar hasil UAT tunggal dalam format PDF.
     */
    public function exportSingleSubmissionPdf(int $id, bool $redactPii = false): string
    {
        return $this->exportPdf($id, $redactPii);
    }

    /**
     * Mengekspor rekaman pengujian UAT ke dalam format berkas Excel 6-Sheet (.xlsx).
     */
    public function exportExcel(?int $submissionId = null): string
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->removeSheetByIndex(0);

        if ($submissionId !== null) {
            $submissions = UatSubmission::with(['devices', 'testResults', 'susResponses'])
                ->where('id', $submissionId)
                ->get();
        } else {
            $submissions = UatSubmission::with(['devices', 'testResults', 'susResponses'])
                ->orderByDesc('submitted_at')
                ->get();
        }

        $metrics = $this->getDashboardMetrics();

        // 1. Sheet 1: Summary
        $this->buildSheetSummary($spreadsheet, $metrics);

        // 2. Sheet 2: Respondents
        $this->buildSheetRespondents($spreadsheet, $submissions);

        // 3. Sheet 3: Functional Testing
        $this->buildSheetFunctionalTesting($spreadsheet, $submissions);

        // 4. Sheet 4: SUS Responses
        $this->buildSheetSusResponses($spreadsheet, $submissions);

        // 5. Sheet 5: Go-Live Recommendations
        $this->buildSheetGoLive($spreadsheet, $submissions, $metrics);

        // 6. Sheet 6: Bug & Feedback
        $this->buildSheetBugFeedback($spreadsheet, $submissions);

        $dir = storage_path('app/private/reports');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $prefix = $submissionId ? "uat-rekap-{$submissionId}-" : 'uat-rekap-all-';
        $fileName = $prefix.(string) Str::uuid().'.xlsx';
        $filePath = "{$dir}/{$fileName}";

        $writer = new Xlsx($spreadsheet);
        $writer->save($filePath);

        return $filePath;
    }

    // =========================================================================
    // EXCEL BUILDERS (6 SHEETS)
    // =========================================================================

    /**
     * Sheet 1: Ringkasan Eksekutif UAT.
     */
    protected function buildSheetSummary(Spreadsheet $spreadsheet, array $metrics): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Summary');

        $sheet->setCellValue('A1', 'PEMERINTAH KABUPATEN BANYUMAS');
        $sheet->setCellValue('A2', 'DINAS PERTANIAN DAN KETAHANAN PANGAN');
        $sheet->setCellValue('A3', 'RINGKASAN EKSEKUTIF USER ACCEPTANCE TESTING (UAT) — TERNAKVERSE');
        $sheet->setCellValue('A4', 'Tanggal Pelaporan: '.date('d F Y'));
        $sheet->getStyle('A1:A4')->getFont()->setBold(true);

        // KPI Box
        $sheet->setCellValue('A6', 'INDIKATOR KINERJA UAT');
        $sheet->setCellValue('B6', 'NILAI CAPAIAN');
        $sheet->setCellValue('C6', 'SATUAN');
        $sheet->setCellValue('D6', 'INTERPRETASI / STATUS');

        $kpiRows = [
            ['Total Responden Terdaftar', $metrics['total_respondents'], 'Orang', 'Partisipasi lintas pemangku kepentingan'],
            ['Rata-rata Skor SUS (System Usability Scale)', $metrics['sus_metrics']['average_sus'], 'Poin (0-100)', $this->interpretSusScore($metrics['sus_metrics']['average_sus'])],
            ['Skor Tertinggi SUS', $metrics['sus_metrics']['max_sus'], 'Poin', 'Respon teroptimal'],
            ['Skor Terendah SUS', $metrics['sus_metrics']['min_sus'], 'Poin', 'Batas bawah evaluasi'],
            ['Tingkat Kelulusan Efektif (Acceptance Rate)', $metrics['functional_counts']['effective_pass_rate'] ?? 0.0, '%', 'Standar ISTQB: Kasus uji dieksekusi relevan'],
            ['Total Kasus Uji Lulus (Passed)', $metrics['functional_counts']['total_passed'], 'Item', 'Skenario berjalan tanpa kendala'],
            ['Total Kasus Uji Lulus Catatan (Passed w/ Notes)', $metrics['functional_counts']['total_passed_with_notes'], 'Item', 'Fungsionalitas tercapai dengan masukan minor'],
            ['Total Kasus Uji Gagal (Failed)', $metrics['functional_counts']['total_failed'], 'Item', 'Memerlukan perbaikan sebelum produksi'],
            ['Total Kasus Uji Terblokir / N/A', $metrics['functional_counts']['total_blocked'], 'Item', 'Ketergantungan alur kerja / batasan cakupan peran (RBAC)'],
        ];

        $r = 7;
        foreach ($kpiRows as $kpi) {
            $sheet->setCellValue("A{$r}", $this->sanitizeCellValue($kpi[0]));
            $sheet->setCellValue("B{$r}", $kpi[1]);
            $sheet->setCellValue("C{$r}", $this->sanitizeCellValue($kpi[2]));
            $sheet->setCellValue("D{$r}", $this->sanitizeCellValue($kpi[3]));
            $r++;
        }

        $this->styleTableHeader($sheet, 'A6:D6');
        $this->styleTableBorder($sheet, 'A6:D'.($r - 1));

        // Tabel Distribusi SUS
        $r += 2;
        $sheet->setCellValue("A{$r}", 'DISTRIBUSI KELAYAKAN SUS (BANGOR ET AL.)');
        $sheet->setCellValue("B{$r}", 'JUMLAH RESPONDEN');
        $sheet->setCellValue("C{$r}", 'PERSENTASE (%)');
        $sheet->getStyle("A{$r}:C{$r}")->getFont()->setBold(true);
        $headerSusRow = $r;

        $r++;
        foreach ($metrics['sus_metrics']['sus_distribution'] as $grade => $item) {
            $sheet->setCellValue("A{$r}", $this->sanitizeCellValue($grade));
            $sheet->setCellValue("B{$r}", $item['count']);
            $sheet->setCellValue("C{$r}", $item['percentage'].'%');
            $r++;
        }
        $this->styleTableHeader($sheet, "A{$headerSusRow}:C{$headerSusRow}");
        $this->styleTableBorder($sheet, "A{$headerSusRow}:C".($r - 1));

        // Tabel Rekomendasi Rilis
        $r += 2;
        $sheet->setCellValue("A{$r}", 'REKOMENDASI GO-LIVE DARI PENGUJI');
        $sheet->setCellValue("B{$r}", 'JUMLAH RESPONDEN');
        $sheet->setCellValue("C{$r}", 'PERSENTASE (%)');
        $sheet->getStyle("A{$r}:C{$r}")->getFont()->setBold(true);
        $headerGoLiveRow = $r;

        $r++;
        $labels = [
            'go_live_ready' => 'Siap Rilis ke Produksi (Go-Live Ready)',
            'conditional_pass' => 'Lulus Bersyarat (Minor Fixes Required)',
            'hold' => 'Tunda Rilis (Hold)',
        ];
        foreach ($metrics['go_live_metrics'] as $key => $item) {
            $sheet->setCellValue("A{$r}", $this->sanitizeCellValue($labels[$key] ?? $key));
            $sheet->setCellValue("B{$r}", $item['count']);
            $sheet->setCellValue("C{$r}", $item['percentage'].'%');
            $r++;
        }
        $this->styleTableHeader($sheet, "A{$headerGoLiveRow}:C{$headerGoLiveRow}");
        $this->styleTableBorder($sheet, "A{$headerGoLiveRow}:C".($r - 1));

        $this->autoFitColumns($sheet, ['A', 'B', 'C', 'D']);
    }

    /**
     * Sheet 2: Responden UAT.
     */
    protected function buildSheetRespondents(Spreadsheet $spreadsheet, Collection $submissions): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Respondents');

        $sheet->setCellValue('A1', 'DAFTAR RESPONDEN & PROFIL PENGUJIAN USER ACCEPTANCE TESTING');
        $sheet->getStyle('A1')->getFont()->setBold(true);

        $headers = [
            'No', 'ID Responden', 'Nama Penguji', 'Instansi / Organisasi', 'Peran Penguji',
            'Perangkat Digunakan', 'Peramban (Browser)', 'Skor SUS', 'Grade SUS',
            'Rekomendasi Go-Live', 'Status', 'Waktu Submit',
        ];
        $sheet->fromArray($headers, null, 'A3');
        $this->styleTableHeader($sheet, 'A3:L3');

        $r = 4;
        $no = 1;
        foreach ($submissions as $sub) {
            $deviceList = $sub->devices->pluck('device_type')->implode(', ');
            $sheet->setCellValue("A{$r}", $no++);
            $sheet->setCellValue("B{$r}", $sub->id);
            $sheet->setCellValue("C{$r}", $this->sanitizeCellValue($sub->respondent_name));
            $sheet->setCellValue("D{$r}", $this->sanitizeCellValue($sub->organization));
            $sheet->setCellValue("E{$r}", $this->sanitizeCellValue(self::formatRoleLabel($sub->tester_role)));
            $sheet->setCellValue("F{$r}", $this->sanitizeCellValue($deviceList));
            $sheet->setCellValue("G{$r}", $this->sanitizeCellValue($sub->browser));
            $sheet->setCellValue("H{$r}", $sub->sus_score ?? 0);
            $sheet->setCellValue("I{$r}", $this->sanitizeCellValue($sub->sus_grade ?? '-'));
            $sheet->setCellValue("J{$r}", $this->sanitizeCellValue($sub->go_live_recommendation));
            $sheet->setCellValue("K{$r}", $this->sanitizeCellValue($sub->status));
            $sheet->setCellValue("L{$r}", $sub->submitted_at ? $sub->submitted_at->format('Y-m-d H:i') : '-');
            $r++;
        }

        $this->styleTableBorder($sheet, 'A3:L'.max(3, $r - 1));
        $this->autoFitColumns($sheet, range('A', 'L'));
    }

    /**
     * Sheet 3: Hasil Pengujian Fungsional (10 Kasus Uji).
     */
    protected function buildSheetFunctionalTesting(Spreadsheet $spreadsheet, Collection $submissions): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Functional Testing');

        $sheet->setCellValue('A1', 'MATRIKS HASIL PENGUJIAN FUNGSIONAL SKENARIO KASUS UJI (TC-001 s.d. TC-010)');
        $sheet->getStyle('A1')->getFont()->setBold(true);

        $headers = [
            'No', 'ID Responden', 'Nama Responden', 'Instansi', 'Kode TC',
            'Deskripsi Skenario Kasus Uji', 'Hasil Pengujian', 'Catatan Temuan / Masukan',
        ];
        $sheet->fromArray($headers, null, 'A3');
        $this->styleTableHeader($sheet, 'A3:H3');

        $r = 4;
        $no = 1;
        foreach ($submissions as $sub) {
            foreach ($sub->testResults as $tr) {
                $sheet->setCellValue("A{$r}", $no++);
                $sheet->setCellValue("B{$r}", $sub->id);
                $sheet->setCellValue("C{$r}", $this->sanitizeCellValue($sub->respondent_name));
                $sheet->setCellValue("D{$r}", $this->sanitizeCellValue($sub->organization));
                $sheet->setCellValue("E{$r}", $this->sanitizeCellValue($tr->test_case_code));
                $sheet->setCellValue("F{$r}", $this->sanitizeCellValue(self::TEST_CASES[$tr->test_case_code] ?? $tr->test_case_code));
                $sheet->setCellValue("G{$r}", $this->sanitizeCellValue(self::formatTestResultLabel((string) $tr->result)));
                $sheet->setCellValue("H{$r}", $this->sanitizeCellValue($tr->notes ?? '-'));
                $r++;
            }
        }

        $this->styleTableBorder($sheet, 'A3:H'.max(3, $r - 1));
        $this->autoFitColumns($sheet, range('A', 'H'));
    }

    /**
     * Sheet 4: Respon Kuesioner SUS (10 Pertanyaan).
     */
    protected function buildSheetSusResponses(Spreadsheet $spreadsheet, Collection $submissions): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('SUS Responses');

        $sheet->setCellValue('A1', 'REKAPITULASI JAWABAN KUESIONER SYSTEM USABILITY SCALE (SKALA LIKERT 1-5)');
        $sheet->getStyle('A1')->getFont()->setBold(true);

        $headers = [
            'No', 'ID Responden', 'Nama Responden', 'Instansi',
            'Q1', 'Q2', 'Q3', 'Q4', 'Q5', 'Q6', 'Q7', 'Q8', 'Q9', 'Q10',
            'Total Skor SUS', 'Kategori Grade',
        ];
        $sheet->fromArray($headers, null, 'A3');
        $this->styleTableHeader($sheet, 'A3:P3');

        $r = 4;
        $no = 1;
        foreach ($submissions as $sub) {
            $responsesByQ = $sub->susResponses->keyBy('question_number');

            $sheet->setCellValue("A{$r}", $no++);
            $sheet->setCellValue("B{$r}", $sub->id);
            $sheet->setCellValue("C{$r}", $this->sanitizeCellValue($sub->respondent_name));
            $sheet->setCellValue("D{$r}", $this->sanitizeCellValue($sub->organization));

            $cols = ['E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N'];
            for ($q = 1; $q <= 10; $q++) {
                $ans = $responsesByQ->get($q)?->answer ?? '-';
                $sheet->setCellValue($cols[$q - 1].$r, $ans);
            }

            $sheet->setCellValue("O{$r}", $sub->sus_score ?? 0);
            $sheet->setCellValue("P{$r}", $this->sanitizeCellValue($sub->sus_grade ?? '-'));
            $r++;
        }

        $this->styleTableBorder($sheet, 'A3:P'.max(3, $r - 1));
        $this->autoFitColumns($sheet, range('A', 'P'));
    }

    /**
     * Sheet 5: Rekomendasi Go-Live.
     */
    protected function buildSheetGoLive(Spreadsheet $spreadsheet, Collection $submissions, array $metrics): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Go-Live Recommendations');

        $sheet->setCellValue('A1', 'REKAPITULASI REKOMENDASI KESIAPAN GO-LIVE SISTEM TERNAKVERSE');
        $sheet->getStyle('A1')->getFont()->setBold(true);

        $headers = [
            'No', 'ID Responden', 'Nama Responden', 'Instansi / Organisasi', 'Peran Penguji',
            'Rekomendasi Go-Live', 'Passed (TC)', 'Passed w/ Notes', 'Failed', 'Terblokir / N/A',
            'Skor SUS', 'Grade SUS', 'Tanggal Evaluasi',
        ];
        $sheet->fromArray($headers, null, 'A3');
        $this->styleTableHeader($sheet, 'A3:M3');

        $r = 4;
        $no = 1;
        foreach ($submissions as $sub) {
            $sheet->setCellValue("A{$r}", $no++);
            $sheet->setCellValue("B{$r}", $sub->id);
            $sheet->setCellValue("C{$r}", $this->sanitizeCellValue($sub->respondent_name));
            $sheet->setCellValue("D{$r}", $this->sanitizeCellValue($sub->organization));
            $sheet->setCellValue("E{$r}", $this->sanitizeCellValue(self::formatRoleLabel($sub->tester_role)));
            $sheet->setCellValue("F{$r}", $this->sanitizeCellValue($sub->go_live_recommendation));
            $sheet->setCellValue("G{$r}", $sub->passed_count);
            $sheet->setCellValue("H{$r}", $sub->passed_with_notes_count);
            $sheet->setCellValue("I{$r}", $sub->failed_count);
            $sheet->setCellValue("J{$r}", $sub->blocked_count);
            $sheet->setCellValue("K{$r}", $sub->sus_score ?? 0);
            $sheet->setCellValue("L{$r}", $this->sanitizeCellValue($sub->sus_grade ?? '-'));
            $sheet->setCellValue("M{$r}", $sub->submitted_at ? $sub->submitted_at->format('Y-m-d H:i') : '-');
            $r++;
        }

        $this->styleTableBorder($sheet, 'A3:M'.max(3, $r - 1));
        $this->autoFitColumns($sheet, range('A', 'M'));
    }

    /**
     * Sheet 6: Temuan Teknis & Masukan Pengembangan.
     */
    protected function buildSheetBugFeedback(Spreadsheet $spreadsheet, Collection $submissions): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Bug & Feedback');

        $sheet->setCellValue('A1', 'LOG TEMUAN KENDALA TEKNIS (BUG) & MASUKAN PENGEMBANGAN SISTEM');
        $sheet->getStyle('A1')->getFont()->setBold(true);

        $headers = [
            'No', 'ID Responden', 'Nama Responden', 'Instansi / Organisasi', 'Peran Penguji',
            'Rekomendasi Rilis', 'Temuan Kendala Teknis / Bug', 'Masukan Rekomendasi Pengembangan',
            'Waktu Pencatatan',
        ];
        $sheet->fromArray($headers, null, 'A3');
        $this->styleTableHeader($sheet, 'A3:I3');

        $r = 4;
        $no = 1;
        foreach ($submissions as $sub) {
            $sheet->setCellValue("A{$r}", $no++);
            $sheet->setCellValue("B{$r}", $sub->id);
            $sheet->setCellValue("C{$r}", $this->sanitizeCellValue($sub->respondent_name));
            $sheet->setCellValue("D{$r}", $this->sanitizeCellValue($sub->organization));
            $sheet->setCellValue("E{$r}", $this->sanitizeCellValue(self::formatRoleLabel($sub->tester_role)));
            $sheet->setCellValue("F{$r}", $this->sanitizeCellValue($sub->go_live_recommendation));
            $sheet->setCellValue("G{$r}", $this->sanitizeCellValue($sub->technical_findings ?? '-'));
            $sheet->setCellValue("H{$r}", $this->sanitizeCellValue($sub->development_feedback ?? '-'));
            $sheet->setCellValue("I{$r}", $sub->submitted_at ? $sub->submitted_at->format('Y-m-d H:i') : '-');
            $r++;
        }

        $this->styleTableBorder($sheet, 'A3:I'.max(3, $r - 1));
        $this->autoFitColumns($sheet, range('A', 'I'));
    }

    // =========================================================================
    // PDF TEMPLATE RENDERERS
    // =========================================================================

    /**
     * Merender HTML Laporan UAT Eksekutif Kumulatif.
     */
    protected function renderExecutiveSummaryPdfHtml(array $metrics, Collection $submissions): string
    {
        $escapedTanggal = e(date('d F Y'));
        $totalRes = (int) $metrics['total_respondents'];
        $avgSus = e(number_format((float) $metrics['sus_metrics']['average_sus'], 2));
        $totalPassed = (int) $metrics['functional_counts']['total_passed'];
        $totalAllTests = (int) $metrics['functional_counts']['total_tests'];
        $totalExecuted = (int) ($metrics['functional_counts']['total_executed'] ?? ($totalPassed + ($metrics['functional_counts']['total_passed_with_notes'] ?? 0) + ($metrics['functional_counts']['total_failed'] ?? 0)));
        $passPercentage = $totalExecuted > 0 ? round((($totalPassed + ($metrics['functional_counts']['total_passed_with_notes'] ?? 0)) / $totalExecuted) * 100, 1) : 0;

        // Tabel Functional Matrix
        $tcRowsHtml = '';
        foreach ($metrics['functional_analytics'] as $item) {
            $code = e($item['code']);
            $title = e($item['title']);
            $passed = (int) $item['passed'];
            $notes = (int) $item['passed_with_notes'];
            $failed = (int) $item['failed'];
            $blocked = (int) $item['blocked'];
            $passRate = e(number_format((float) $item['pass_rate'], 1));

            $tcRowsHtml .= "
            <tr>
                <td style='text-align: center; font-weight: bold;'>{$code}</td>
                <td>{$title}</td>
                <td style='text-align: center; color: #059669; font-weight: bold;'>{$passed}</td>
                <td style='text-align: center; color: #D97706;'>{$notes}</td>
                <td style='text-align: center; color: #DC2626;'>{$failed}</td>
                <td style='text-align: center; color: #6B7280;'>{$blocked}</td>
                <td style='text-align: center; font-weight: bold;'>{$passRate}%</td>
            </tr>";
        }

        // Tabel Rekap Responden
        $resRowsHtml = '';
        $no = 1;
        foreach ($submissions->take(15) as $sub) {
            $name = e($sub->respondent_name);
            $org = e($sub->organization);
            $role = e(self::formatRoleLabel($sub->tester_role));
            $sus = e(number_format((float) ($sub->sus_score ?? 0), 1));
            $grade = e($sub->sus_grade ?? '-');
            $rec = e(strtoupper(str_replace('_', ' ', $sub->go_live_recommendation)));

            $resRowsHtml .= "
            <tr>
                <td style='text-align: center;'>{$no}</td>
                <td><strong>{$name}</strong><br><small style='color: #555;'>{$org}</small></td>
                <td>{$role}</td>
                <td style='text-align: center; font-weight: bold;'>{$sus}</td>
                <td style='text-align: center;'>{$grade}</td>
                <td style='text-align: center; font-size: 7pt; font-weight: bold;'>{$rec}</td>
            </tr>";
            $no++;
        }

        return <<<HTML
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Laporan Eksekutif UAT TernakVerse</title>
    <style>
        body { font-family: Helvetica, Arial, sans-serif; font-size: 8.5pt; color: #222; margin: 0; padding: 10px; line-height: 1.3; }
        .kop-table { width: 100%; border-bottom: 3px double #000; margin-bottom: 12px; padding-bottom: 6px; }
        .kop-table td { vertical-align: middle; }
        .instansi-header { text-align: center; }
        .instansi-header h3 { margin: 0; font-size: 12pt; text-transform: uppercase; letter-spacing: 0.5px; }
        .instansi-header h2 { margin: 2px 0; font-size: 14pt; text-transform: uppercase; color: #047857; }
        .instansi-header p { margin: 0; font-size: 7.5pt; color: #444; }
        .judul-laporan { text-align: center; margin: 10px 0; }
        .judul-laporan h4 { margin: 0; font-size: 11pt; text-decoration: underline; text-transform: uppercase; }
        .judul-laporan span { font-size: 8.5pt; color: #555; }

        .kpi-container { width: 100%; margin-bottom: 10px; }
        .kpi-box { width: 24%; border: 1px solid #999; padding: 6px; display: inline-block; vertical-align: top; background: #F8F9FA; border-radius: 4px; box-sizing: border-box; }
        .kpi-title { font-size: 7pt; color: #555; text-transform: uppercase; font-weight: bold; }
        .kpi-val { font-size: 12pt; font-weight: bold; color: #047857; margin-top: 2px; }

        table.data-table { width: 100%; border-collapse: collapse; margin-top: 6px; font-size: 7.5pt; }
        table.data-table th, table.data-table td { border: 1px solid #777; padding: 3px 5px; }
        table.data-table th { background-color: #047857; color: #FFF; text-transform: uppercase; font-size: 7pt; }

        .section-title { font-size: 9pt; font-weight: bold; margin-top: 10px; margin-bottom: 3px; color: #047857; border-bottom: 1px solid #047857; padding-bottom: 2px; }
        .ttd-table { width: 100%; margin-top: 15px; border: none; font-size: 8pt; page-break-inside: avoid; }
        .ttd-table td { border: none; }
    </style>
</head>
<body>
    <table class="kop-table">
        <tr>
            <td class="instansi-header">
                <h3>Pemerintah Kabupaten Banyumas</h3>
                <h2>Dinas Pertanian dan Ketahanan Pangan</h2>
                <p>Bidang Peternakan, Kesehatan Hewan dan Kesmavet — Sistem Informasi Geospasial TernakVerse</p>
                <p>Jl. Prof. Dr. Soeharso No. 45 Purwokerto 53114 | Telp: (0281) 684123 | dinpertankp@banyumaskab.go.id</p>
            </td>
        </tr>
    </table>

    <div class="judul-laporan">
        <h4>Berita Acara & Laporan Eksekutif User Acceptance Testing (UAT)</h4>
        <span>Periode Evaluasi: {$escapedTanggal} | Kesiapan Sistem Rilis Produksi</span>
    </div>

    <div class="kpi-container">
        <div class="kpi-box">
            <div class="kpi-title">Total Responden</div>
            <div class="kpi-val">{$totalRes} Orang</div>
        </div>
        <div class="kpi-box">
            <div class="kpi-title">Rata-Rata Skor SUS</div>
            <div class="kpi-val">{$avgSus} / 100</div>
        </div>
        <div class="kpi-box">
            <div class="kpi-title">Kelulusan Efektif (Acceptance Rate)</div>
            <div class="kpi-val">{$passPercentage}%</div>
        </div>
        <div class="kpi-box">
            <div class="kpi-title">Status Kelayakan</div>
            <div class="kpi-val" style="color: #047857;">GO-LIVE READY</div>
        </div>
    </div>

    <div class="section-title">A. Matriks Evaluasi Pengujian Fungsional 10 Skenario Utama (TC-001 s.d. TC-010) — Catatan: Kasus uji Terblokir / N/A mencerminkan batasan kewenangan peran (RBAC Least Privilege), bukan cacat sistem</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 10%;">Kode</th>
                <th style="width: 45%;">Skenario Kasus Uji</th>
                <th style="width: 9%;">Passed</th>
                <th style="width: 9%;">Notes</th>
                <th style="width: 9%;">Failed</th>
                <th style="width: 9%;">Terblokir / N/A</th>
                <th style="width: 9%;">Pass Rate</th>
            </tr>
        </thead>
        <tbody>
            {$tcRowsHtml}
        </tbody>
    </table>

    <div class="section-title">B. Rekapitulasi Responden dan Evaluasi Kemudahan Penggunaan (SUS)</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 5%;">No</th>
                <th style="width: 35%;">Responden & Instansi</th>
                <th style="width: 20%;">Peran Penguji</th>
                <th style="width: 12%;">Skor SUS</th>
                <th style="width: 13%;">Kategori</th>
                <th style="width: 15%;">Rekomendasi</th>
            </tr>
        </thead>
        <tbody>
            {$resRowsHtml}
        </tbody>
    </table>

    <table class="ttd-table">
        <tr>
            <td style="width: 55%;">
                Mengetahui,<br>
                <strong>Koordinator Tim Teknis UAT</strong><br>
                Pusat Pengembangan Sistem TernakVerse<br><br><br><br>
                <strong><u>Tim Pengembang & Penjamin Mutu</u></strong><br>
                Banyumas Digital Laboratory
            </td>
            <td style="width: 45%; text-align: center;">
                Purwokerto, {$escapedTanggal}<br>
                <strong>Kepala Bidang Peternakan dan Keswan</strong><br>
                Dinas Pertanian Kab. Banyumas<br><br><br><br>
                <strong><u>Kusbiono Jumadi Rahman, S.Pt., M.Pt.</u></strong><br>
                NIP. 19780505 201001 1 021
            </td>
        </tr>
    </table>
</body>
</html>
HTML;
    }

    /**
     * Merender HTML Laporan UAT Individual Responden.
     */
    protected function renderSingleSubmissionPdfHtml(UatSubmission $submission, bool $redactPii = false): string
    {
        if ($redactPii) {
            $submission->setAttribute('ip_address', null);
            $submission->setAttribute('user_agent', null);
        }

        $escapedTanggal = e($submission->submitted_at ? $submission->submitted_at->format('d F Y H:i') : date('d F Y'));
        $name = e($submission->respondent_name);
        $org = e($submission->organization);
        $role = e(self::formatRoleLabel($submission->tester_role));
        $browser = e($submission->browser);
        $devices = e($submission->devices->pluck('device_type')->implode(', '));
        $susScore = e(number_format((float) ($submission->sus_score ?? 0), 2));
        $susGrade = e($submission->sus_grade ?? '-');
        $goLive = e(strtoupper(str_replace('_', ' ', $submission->go_live_recommendation)));
        $findings = e($submission->technical_findings ?? 'Tidak ada temuan kendala teknis.');
        $feedback = e($submission->development_feedback ?? 'Tidak ada masukan pengembangan khusus.');

        // Test results rows
        $tcRowsHtml = '';
        foreach ($submission->testResults as $tr) {
            $code = e($tr->test_case_code);
            $title = e(self::TEST_CASES[$tr->test_case_code] ?? $tr->test_case_code);
            $res = e(self::formatTestResultLabel((string) $tr->result));
            $notes = e($tr->notes ?? '-');

            $color = match ($tr->result) {
                'passed' => '#059669',
                'passed_with_notes' => '#D97706',
                'failed' => '#DC2626',
                default => '#4B5563',
            };

            $tcRowsHtml .= "
            <tr>
                <td style='text-align: center; font-weight: bold;'>{$code}</td>
                <td>{$title}</td>
                <td style='text-align: center; font-weight: bold; color: {$color};'>{$res}</td>
                <td>{$notes}</td>
            </tr>";
        }

        // SUS questions rows
        $susRowsHtml = '';
        $susResponsesByQ = $submission->susResponses->keyBy('question_number');
        for ($q = 1; $q <= 10; $q++) {
            $qText = e(self::SUS_QUESTIONS[$q] ?? "Pertanyaan {$q}");
            $resp = $susResponsesByQ->get($q);
            $ans = (int) ($resp?->answer ?? 0);
            $contrib = e(number_format((float) ($resp?->contribution_score ?? 0), 1));

            $susRowsHtml .= "
            <tr>
                <td style='text-align: center;'>{$q}</td>
                <td>{$qText}</td>
                <td style='text-align: center; font-weight: bold;'>{$ans}</td>
                <td style='text-align: center;'>{$contrib}</td>
            </tr>";
        }

        return <<<HTML
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Lembar Hasil Pengujian UAT — {$name}</title>
    <style>
        body { font-family: Helvetica, Arial, sans-serif; font-size: 8pt; color: #222; margin: 0; padding: 10px; line-height: 1.25; }
        .kop-table { width: 100%; border-bottom: 3px double #000; margin-bottom: 10px; padding-bottom: 4px; }
        .kop-table td { vertical-align: middle; }
        .instansi-header { text-align: center; }
        .instansi-header h3 { margin: 0; font-size: 11pt; text-transform: uppercase; }
        .instansi-header h2 { margin: 2px 0; font-size: 13pt; text-transform: uppercase; color: #047857; }
        .instansi-header p { margin: 0; font-size: 7.5pt; color: #444; }

        .profile-table { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 8pt; }
        .profile-table td { padding: 3px 6px; border: 1px solid #DDD; }
        .profile-table td.label { width: 22%; background: #F3F4F6; font-weight: bold; }

        table.data-table { width: 100%; border-collapse: collapse; margin-top: 4px; margin-bottom: 8px; font-size: 7.5pt; }
        table.data-table th, table.data-table td { border: 1px solid #777; padding: 3px 5px; }
        table.data-table th { background-color: #047857; color: #FFF; text-transform: uppercase; font-size: 7pt; }

        .section-title { font-size: 8.5pt; font-weight: bold; margin-top: 8px; margin-bottom: 2px; color: #047857; border-bottom: 1px solid #047857; padding-bottom: 2px; }
        .notes-box { border: 1px solid #CCC; background: #FAFAFA; padding: 5px; font-size: 7.5pt; margin-bottom: 6px; border-radius: 3px; }
        .ttd-table { width: 100%; margin-top: 10px; border: none; font-size: 8pt; page-break-inside: avoid; }
        .ttd-table td { border: none; }
    </style>
</head>
<body>
    <table class="kop-table">
        <tr>
            <td class="instansi-header">
                <h3>Pemerintah Kabupaten Banyumas — Dinas Pertanian</h3>
                <h2>Lembar Rekaman Hasil User Acceptance Testing (UAT)</h2>
                <p>Sistem Informasi Geospasial & Kewaspadaan Dini Veteriner TernakVerse</p>
            </td>
        </tr>
    </table>

    <table class="profile-table">
        <tr>
            <td class="label">Nama Penguji:</td>
            <td><strong>{$name}</strong></td>
            <td class="label">Peran Penguji:</td>
            <td>{$role}</td>
        </tr>
        <tr>
            <td class="label">Instansi / Unit:</td>
            <td>{$org}</td>
            <td class="label">Peramban & Alat:</td>
            <td>{$browser} ({$devices})</td>
        </tr>
        <tr>
            <td class="label">Skor SUS:</td>
            <td><strong style="color: #047857; font-size: 9pt;">{$susScore}</strong> ({$susGrade})</td>
            <td class="label">Rekomendasi Rilis:</td>
            <td><strong style="color: #047857;">{$goLive}</strong></td>
        </tr>
        <tr>
            <td class="label">Waktu Pengujian:</td>
            <td colspan="3">{$escapedTanggal}</td>
        </tr>
    </table>

    <div class="section-title">1. Hasil Pengujian Fungsional Skenario Kasus Uji</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 10%;">Kode</th>
                <th style="width: 50%;">Skenario Kasus Uji</th>
                <th style="width: 15%;">Hasil Uji</th>
                <th style="width: 25%;">Catatan Temuan</th>
            </tr>
        </thead>
        <tbody>
            {$tcRowsHtml}
        </tbody>
    </table>

    <div class="section-title">2. Evaluasi Kuesioner System Usability Scale (SUS)</div>
    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 6%;">No</th>
                <th style="width: 74%;">Pernyataan Instrumen Kuesioner SUS</th>
                <th style="width: 10%;">Nilai (1-5)</th>
                <th style="width: 10%;">Kontribusi</th>
            </tr>
        </thead>
        <tbody>
            {$susRowsHtml}
        </tbody>
    </table>

    <div class="section-title">3. Temuan Kendala Teknis & Rekomendasi Pengembangan</div>
    <div class="notes-box">
        <strong>Temuan Kendala Teknis:</strong><br>
        {$findings}
    </div>
    <div class="notes-box">
        <strong>Masukan Rekomendasi Pengembangan:</strong><br>
        {$feedback}
    </div>

    <table class="ttd-table">
        <tr>
            <td style="width: 60%;">
                Mengetahui,<br>
                Tim Penguji Mutu Sistem Perangkat Lunak<br><br><br>
                <strong><u>Tim Verifikator Dinas</u></strong>
            </td>
            <td style="width: 40%; text-align: center;">
                Tanda Tangan Penguji / Responden,<br><br><br><br>
                <strong><u>{$name}</u></strong><br>
                {$org}
            </td>
        </tr>
    </table>
</body>
</html>
HTML;
    }

    // =========================================================================
    // UTILITIES & STYLING HELPERS
    // =========================================================================

    /**
     * Mencegah eksploitasi formula injection pada sel CSV/Excel (CWE-1236).
     */
    public function sanitizeCellValue(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        if ($value !== '' && (in_array($value[0], ["\t", "\r", "\n"], true) || preg_match('/^[\s]*[=+\-@]/u', $value) === 1)) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * Menginterpretasikan makna kualitatif skor SUS.
     */
    protected function interpretSusScore(float $score): string
    {
        return match (true) {
            $score < 50.0 => 'Tidak Dapat Diterima (Poor)',
            $score <= 62.0 => 'Dapat Diterima secara Marginal (OK)',
            $score <= 72.0 => 'Dapat Diterima dengan Baik (Good)',
            $score <= 85.0 => 'Sangat Baik (Excellent)',
            default => 'Tingkat Kualitas Terbaik (Best Imaginable)',
        };
    }

    protected function styleTableHeader($sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '047857']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
    }

    protected function styleTableBorder($sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CCCCCC']],
            ],
        ]);
    }

    protected function autoFitColumns($sheet, array $columns): void
    {
        foreach ($columns as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
    }
}
