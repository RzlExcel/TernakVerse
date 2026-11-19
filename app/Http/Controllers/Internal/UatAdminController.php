<?php

declare(strict_types=1);

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\UatSubmission;
use App\Services\UatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class UatAdminController extends Controller
{
    /**
     * Injeksi dependensi layanan pengujian UAT domain.
     */
    public function __construct(
        protected UatService $uatService
    ) {}

    /**
     * Menampilkan antarmuka Dasbor Manajemen & Analitik UAT Internal.
     */
    public function dashboard(Request $request): InertiaResponse
    {
        return Inertia::render('Internal/Admin/UatDashboard', [
            'initialMetrics' => $this->uatService->getDashboardMetrics(),
            'testCases' => UatService::TEST_CASES,
            'susQuestions' => UatService::SUS_QUESTIONS,
        ]);
    }

    /**
     * Endpoint API JSON untuk data metrik analitik dashboard UAT.
     */
    public function apiDashboardData(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->uatService->getDashboardMetrics(),
        ]);
    }

    /**
     * Endpoint API JSON untuk daftar data pengujian UAT terpaginasi dengan filter.
     */
    public function apiSubmissions(Request $request): JsonResponse
    {
        $perPage = (int) $request->query('per_page', 10);
        $filters = $request->only([
            'search',
            'tester_role',
            'role',
            'go_live_recommendation',
            'go_live',
            'sus_grade',
            'date_from',
            'date_to',
            'start_date',
            'end_date',
            'sort_by',
            'sort_direction',
        ]);

        $paginator = $this->uatService->getSubmissions($filters, $perPage);

        return response()->json([
            'success' => true,
            'data' => $paginator,
        ]);
    }

    /**
     * Endpoint API JSON untuk detail rekaman submission UAT spesifik beserta relasinya.
     */
    public function apiSubmissionDetail(int $id): JsonResponse
    {
        $submission = UatSubmission::with(['devices', 'testResults', 'susResponses'])->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $submission,
        ]);
    }

    /**
     * Menghapus rekaman submission pengujian UAT.
     */
    public function destroy(int $id): JsonResponse
    {
        $deleted = $this->uatService->deleteSubmission($id);

        return response()->json([
            'success' => $deleted,
            'message' => 'Data hasil pengujian UAT berhasil dihapus dari sistem.',
        ]);
    }

    /**
     * Mengunduh berkas laporan resmi UAT eksekutif dalam format PDF.
     */
    public function exportPdf(Request $request): BinaryFileResponse
    {
        $filePath = $this->uatService->exportPdf();
        $fileName = 'Laporan-Eksekutif-UAT-TernakVerse-'.date('Ymd-His').'.pdf';

        return response()->download($filePath, $fileName, [
            'Content-Type' => 'application/pdf',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Mengunduh rekapitulasi data pengujian UAT dalam format Excel Multi-Sheet (.xlsx).
     */
    public function exportExcel(Request $request): BinaryFileResponse
    {
        $filePath = $this->uatService->exportExcel();
        $fileName = 'Rekapitulasi-UAT-TernakVerse-'.date('Ymd-His').'.xlsx';

        return response()->download($filePath, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Mengunduh berkas lembar hasil pengujian UAT individual responden dalam format PDF.
     */
    public function exportSinglePdf(int $id): BinaryFileResponse
    {
        $filePath = $this->uatService->exportPdf($id);
        $fileName = "Laporan-UAT-Individu-{$id}-".date('Ymd-His').'.pdf';

        return response()->download($filePath, $fileName, [
            'Content-Type' => 'application/pdf',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Mengimpor hasil pengujian UAT dari berkas spreadsheet (Google Form CSV/Excel).
     */
    public function importSpreadsheet(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt,xlsx,xls|max:10240',
        ]);

        $file = $request->file('file');
        if (! $file || ! $file->isValid()) {
            return response()->json([
                'success' => false,
                'message' => 'Berkas yang diunggah tidak valid.',
            ], 422);
        }

        try {
            $result = $this->uatService->importGoogleFormSpreadsheet($file->getRealPath());

            return response()->json([
                'success' => true,
                'message' => "Berhasil mengimpor {$result['imported']} data hasil pengujian UAT.",
                'data' => [
                    'total_rows' => $result['total_rows'],
                    'imported' => $result['imported'],
                    'skipped' => $result['skipped'],
                    'errors' => $result['errors'],
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengimpor berkas spreadsheet: '.$e->getMessage(),
            ], 500);
        }
    }
}
