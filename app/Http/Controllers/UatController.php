<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\UatSubmission;
use App\Models\User;
use App\Services\UatService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as ValidationValidator;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class UatController extends Controller
{
    /**
     * Injeksi dependensi layanan UAT domain.
     */
    public function __construct(
        protected UatService $uatService
    ) {}

    /**
     * Menampilkan antarmuka formulir pengujian UAT publik berbasis 4 peran kanonik.
     */
    public function index(): InertiaResponse
    {
        return Inertia::render('Public/UatForm', [
            'testCases' => UatService::TEST_CASES,
            'susQuestions' => UatService::SUS_QUESTIONS,
            'roleConfigs' => UatService::getRoleConfigs(),
            'portalPrefix' => trim((string) config('portal.opaque_prefix', 'p/tv-8f4a2c'), '/'),
        ]);
    }

    /**
     * Memvalidasi dan menyimpan hasil pengujian UAT responden.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'respondent_name' => ['required', 'string', 'max:255'],
            'organization' => ['required', 'string', 'max:255'],
            'tester_role' => [
                'required',
                'string',
                'in:superadmin,admin,staff,publik,admin_dinas,dinas,stakeholder,pimpinan,kepala_dinas,kabid,petugas_lapangan,dokter_hewan,penyuluh,peternak,akademisi,peneliti,umum,lainnya',
            ],
            'devices' => ['required', 'array', 'min:1', 'max:10'],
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
            'test_results' => ['required', 'array', 'min:5', 'max:10'],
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

        $validator->after(function (ValidationValidator $validator) use ($request): void {
            $rawResults = $request->input('test_results');
            if (! is_array($rawResults) || $rawResults === []) {
                return;
            }

            $codes = [];
            foreach ($rawResults as $item) {
                if (is_array($item) && isset($item['code']) && is_string($item['code'])) {
                    $normalizedCode = strtoupper(trim($item['code']));
                    if ($normalizedCode !== '') {
                        $codes[] = $normalizedCode;
                    }
                }
            }

            if (count($codes) !== count(array_unique($codes))) {
                $validator->errors()->add(
                    'test_results',
                    'Kode skenario uji tidak boleh duplikat.'
                );
            }

            $testerRole = $request->input('tester_role');
            if (! is_string($testerRole) || trim($testerRole) === '') {
                return;
            }

            $requiredCodes = UatService::getApplicableTestCasesForRole($testerRole);
            $missingCodes = array_values(array_diff($requiredCodes, $codes));

            if ($missingCodes !== []) {
                $validator->errors()->add(
                    'test_results',
                    'Skenario uji wajib untuk peran ini belum lengkap: '.implode(', ', $missingCodes).'.'
                );
            }

            $unexpectedCodes = array_values(array_diff($codes, $requiredCodes));

            if ($unexpectedCodes !== []) {
                $validator->errors()->add(
                    'test_results',
                    'Skenario uji tidak sesuai dengan cakupan peran ini: '.implode(', ', $unexpectedCodes).'.'
                );
            }
        });

        $validated = $validator->validate();

        $submission = $this->uatService->storeSubmission(
            $validated,
            $request->ip(),
            $request->userAgent()
        );

        if ($request->hasSession()) {
            $request->session()->put('uat_last_submission_id', $submission->id);
        }

        $encryptedId = Crypt::encryptString((string) $submission->id);
        $receiptUrl = URL::temporarySignedRoute('uat.success', now()->addHours(2), ['id' => $encryptedId]);
        $pdfDownloadUrl = Route::has('uat.receipt.pdf')
            ? URL::temporarySignedRoute('uat.receipt.pdf', now()->addHours(2), ['token' => $encryptedId])
            : null;

        if ($request->expectsJson() || $request->wantsJson() || $request->is('api/*')) {
            return response()->json([
                'success' => true,
                'message' => 'Hasil pengujian UAT berhasil disimpan.',
                'data' => $submission,
                'receipt_url' => $receiptUrl,
                'pdf_download_url' => $pdfDownloadUrl,
            ], 201);
        }

        return redirect()->to($receiptUrl)
            ->with('success', 'Formulir UAT Anda telah berhasil disimpan. Terima kasih atas kontribusi Anda.');
    }

    /**
     * Menampilkan halaman tanda terima dan ringkasan skor setelah submit UAT berhasil.
     */
    public function success(Request $request, mixed $id = null): InertiaResponse
    {
        $resolvedId = null;

        if ($id !== null && (string) $id !== '') {
            if ($request->hasValidSignature()) {
                $resolvedId = $this->resolveReceiptSubmissionId((string) $id);
            } elseif (
                is_numeric($id)
                && $request->hasSession()
                && (int) $request->session()->get('uat_last_submission_id') === (int) $id
            ) {
                $resolvedId = (int) $id;
            } elseif ($this->isAuthenticatedAdmin($request)) {
                $resolvedId = $this->resolveReceiptSubmissionId((string) $id);
            }
        }

        $submission = null;
        if ($resolvedId !== null && $resolvedId > 0) {
            $submission = UatSubmission::with(['devices', 'testResults', 'susResponses'])->find($resolvedId);
        }

        $pdfDownloadUrl = ($submission !== null && Route::has('uat.receipt.pdf'))
            ? URL::temporarySignedRoute('uat.receipt.pdf', now()->addHours(2), ['token' => Crypt::encryptString((string) $submission->id)])
            : null;

        return Inertia::render('Public/UatSuccess', [
            'submission' => $submission,
            'pdf_download_url' => $pdfDownloadUrl,
            'testCases' => UatService::TEST_CASES,
            'roleLabel' => $submission !== null ? UatService::formatRoleLabel($submission->tester_role) : null,
        ]);
    }

    /**
     * Mengunduh tanda terima UAT dalam format PDF melalui tautan bertanda tangan sementara (tanpa PII IP/UA).
     */
    public function exportSignedReceiptPdf(Request $request, string $token, UatService $uatService): BinaryFileResponse
    {
        if (! $request->hasValidSignature()) {
            abort(403, 'Tautan unduhan tanda terima UAT tidak valid atau telah kedaluwarsa.');
        }

        $id = $this->decryptSubmissionToken($token);
        if ($id === null || ! UatSubmission::whereKey($id)->exists()) {
            abort(404, 'Tanda terima UAT tidak ditemukan.');
        }

        $filePath = $uatService->exportSingleSubmissionPdf($id, true);
        $fileName = "Tanda-Terima-UAT-{$id}-".date('Ymd-His').'.pdf';

        return response()->download($filePath, $fileName, [
            'Content-Type' => 'application/pdf',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Memecahkan ID submission dari token terenkripsi atau ID numerik pada rute tervalidasi.
     */
    protected function resolveReceiptSubmissionId(string $rawId): ?int
    {
        if (ctype_digit($rawId) && (int) $rawId > 0) {
            return (int) $rawId;
        }

        return $this->decryptSubmissionToken($rawId);
    }

    /**
     * Mendekripsi token submission UAT secara aman.
     */
    protected function decryptSubmissionToken(string $token): ?int
    {
        try {
            $decrypted = Crypt::decryptString($token);
        } catch (DecryptException) {
            return null;
        }

        if (! ctype_digit($decrypted) || (int) $decrypted <= 0) {
            return null;
        }

        return (int) $decrypted;
    }

    /**
     * Memeriksa apakah pemanggil terautentikasi sebagai admin atau superadmin.
     */
    protected function isAuthenticatedAdmin(Request $request): bool
    {
        $user = $request->user() ?? Auth::user();
        if (! $user && $request->hasSession() && $request->session()->has('authenticated_user_id')) {
            try {
                $sessionUserId = (int) $request->session()->get('authenticated_user_id');
                if ($sessionUserId > 0) {
                    $user = User::where('id', $sessionUserId)->where('aktif', true)->first();
                }
            } catch (\Throwable) {
                $user = null;
            }
        }

        if (! ($user instanceof User) || (bool) $user->aktif !== true) {
            return false;
        }

        $role = $user->role;

        return is_string($role) && in_array(strtolower($role), ['superadmin', 'admin', 'admin_dinas'], true);
    }
}
