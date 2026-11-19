<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\UatSubmission;
use App\Services\UatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class UatController extends Controller
{
    /**
     * Injeksi dependensi layanan UAT domain.
     */
    public function __construct(
        protected UatService $uatService
    ) {}

    /**
     * Menampilkan antarmuka formulir pengujian UAT publik (28 instrumen evaluasi).
     */
    public function index(): InertiaResponse
    {
        return Inertia::render('Public/UatForm', [
            'testCases' => UatService::TEST_CASES,
            'susQuestions' => UatService::SUS_QUESTIONS,
        ]);
    }

    /**
     * Memvalidasi dan menyimpan hasil pengujian UAT responden.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'respondent_name' => ['required', 'string', 'max:255'],
            'organization' => ['required', 'string', 'max:255'],
            'tester_role' => [
                'required',
                'string',
                'in:superadmin,admin,admin_dinas,dinas,stakeholder,pimpinan,kepala_dinas,kabid,petugas_lapangan,dokter_hewan,penyuluh,peternak,akademisi,peneliti,umum,lainnya',
            ],
            'devices' => ['required', 'array', 'min:1'],
            'devices.*' => [
                'required',
                'string',
                'in:desktop,laptop,tablet,smartphone,mobile,Desktop,Laptop,Tablet,Smartphone,Mobile,other,Other,lainnya',
            ],
            'browser' => [
                'required',
                'string',
                'in:chrome,firefox,safari,edge,opera,brave,samsung_internet,Chrome,Firefox,Safari,Edge,Opera,Brave,other,Other,lainnya',
            ],
            'test_results' => ['required', 'array', 'size:10'],
            'test_results.*.code' => [
                'required',
                'string',
                'in:TC-001,TC-002,TC-003,TC-004,TC-005,TC-006,TC-007,TC-008,TC-009,TC-010',
            ],
            'test_results.*.result' => [
                'required',
                'string',
                'in:passed,passed_with_notes,failed,blocked',
            ],
            'test_results.*.notes' => ['nullable', 'string', 'max:1000'],
            'sus_answers' => ['required', 'array', 'size:10'],
            'sus_answers.*' => ['required', 'integer', 'between:1,5'],
            'go_live_recommendation' => [
                'required',
                'string',
                'in:go_live_ready,conditional_pass,hold',
            ],
            'technical_findings' => ['nullable', 'string', 'max:5000'],
            'development_feedback' => ['nullable', 'string', 'max:5000'],
        ]);

        $submission = $this->uatService->storeSubmission(
            $validated,
            $request->ip(),
            $request->userAgent()
        );

        if ($request->wantsJson() || $request->is('api/*')) {
            return response()->json([
                'success' => true,
                'message' => 'Hasil pengujian UAT berhasil disimpan.',
                'data' => $submission,
            ], 201);
        }

        return redirect()->route('uat.success', ['id' => $submission->id])
            ->with('success', 'Formulir UAT Anda telah berhasil disimpan. Terima kasih atas kontribusi Anda.');
    }

    /**
     * Menampilkan halaman tanda terima dan ringkasan skor setelah submit UAT berhasil.
     */
    public function success(mixed $id = null): InertiaResponse
    {
        $submission = null;
        if ($id !== null && is_numeric($id)) {
            $submission = UatSubmission::with(['devices', 'testResults', 'susResponses'])->find((int) $id);
        }

        return Inertia::render('Public/UatSuccess', [
            'submission' => $submission,
        ]);
    }
}
