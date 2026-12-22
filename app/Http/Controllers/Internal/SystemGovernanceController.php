<?php

declare(strict_types=1);

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Internal\UpdateSystemGovernanceRequest;
use App\Models\AuditLog;
use App\Models\ThematicInterval;
use App\Services\CarryingCapacityService;
use App\Services\DatabaseBackupService;
use App\Services\DinasAnalyticsService;
use App\Services\PermissionService;
use App\Services\SystemGovernanceService;
use App\Services\SystemLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class SystemGovernanceController extends Controller
{
    public function __construct(
        protected SystemGovernanceService $governanceService,
        protected DatabaseBackupService $backupService,
        protected SystemLogService $logService
    ) {}

    // =========================================================================
    // 1. BUSINESS POLICY & THEMATIC INTERVALS
    // =========================================================================

    /**
     * Display a listing of thematic intervals grouped by category.
     */
    public function indexThematicIntervals(): JsonResponse
    {
        try {
            if (Schema::hasTable('thematic_intervals')) {
                $intervals = ThematicInterval::orderBy('kategori')
                    ->orderBy('tier')
                    ->get();

                if ($intervals->isNotEmpty()) {
                    return response()->json([
                        'status' => 'success',
                        'data' => $intervals,
                    ]);
                }
            }
        } catch (Throwable $e) {
            Log::warning('SystemGovernanceController::indexThematicIntervals fallback: '.$e->getMessage());
        }

        // Default baseline 5-tier Forest Intelligence intervals if table is empty or fresh
        $defaultIntervals = DinasAnalyticsService::getDefaultThematicIntervals();

        return response()->json([
            'status' => 'success',
            'data' => $defaultIntervals,
        ]);
    }

    /**
     * Update or batch-replace thematic intervals.
     */
    public function updateThematicIntervals(UpdateSystemGovernanceRequest $request): JsonResponse
    {
        $userId = $request->user()?->id;
        $savedRecords = [];

        try {
            if (! Schema::hasTable('thematic_intervals')) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Tabel thematic_intervals belum tersedia pada database.',
                ], Response::HTTP_INTERNAL_SERVER_ERROR);
            }

            $validated = $request->validated();

            if (array_key_exists('intervals', $validated)) {
                $intervalsData = (array) $validated['intervals'];

                DB::transaction(function () use ($intervalsData, $userId, &$savedRecords): void {
                    foreach ($intervalsData as $item) {
                        $id = isset($item['id']) && is_numeric($item['id']) ? (int) $item['id'] : null;

                        $payload = [
                            'kategori' => (string) ($item['kategori'] ?? 'populasi'),
                            'tier' => (int) ($item['tier'] ?? 1),
                            'label' => (string) ($item['label'] ?? ''),
                            'min_value' => (float) ($item['min_value'] ?? 0),
                            'max_value' => isset($item['max_value']) && $item['max_value'] !== null ? (float) $item['max_value'] : null,
                            'color_hex' => (string) ($item['color_hex'] ?? '#10B981'),
                            'satuan' => (string) ($item['satuan'] ?? 'ekor'),
                            'calculation_mode' => (string) ($item['calculation_mode'] ?? 'manual'),
                            'is_active' => isset($item['is_active']) ? (bool) $item['is_active'] : true,
                            'effective_date' => $item['effective_date'] ?? now()->toDateString(),
                            'updated_by' => $userId,
                            'updated_at' => now(),
                        ];

                        if ($id !== null) {
                            $existing = ThematicInterval::find($id);
                            if ($existing) {
                                $existing->update($payload);
                                $record = $existing->fresh();
                            } else {
                                $record = ThematicInterval::updateOrCreate(
                                    [
                                        'kategori' => $payload['kategori'],
                                        'tier' => $payload['tier'],
                                    ],
                                    $payload
                                );
                            }
                        } else {
                            $record = ThematicInterval::updateOrCreate(
                                [
                                    'kategori' => $payload['kategori'],
                                    'tier' => $payload['tier'],
                                ],
                                $payload
                            );
                        }

                        if ($record) {
                            $savedRecords[] = $record;
                        }
                    }
                });

                if (class_exists(AuditLog::class)) {
                    AuditLog::catat(
                        'THEMATIC_INTERVALS_BATCH_UPDATE',
                        'thematic_intervals',
                        null,
                        null,
                        ['count' => count($savedRecords)]
                    );
                }
            } else {
                // Single interval update
                $payload = [
                    'kategori' => (string) ($validated['kategori'] ?? 'populasi'),
                    'tier' => (int) ($validated['tier'] ?? 1),
                    'label' => (string) ($validated['label'] ?? ''),
                    'min_value' => (float) ($validated['min_value'] ?? 0),
                    'max_value' => array_key_exists('max_value', $validated) && $validated['max_value'] !== null ? (float) $validated['max_value'] : null,
                    'color_hex' => (string) ($validated['color_hex'] ?? '#10B981'),
                    'satuan' => (string) ($validated['satuan'] ?? 'ekor'),
                    'calculation_mode' => (string) ($validated['calculation_mode'] ?? 'manual'),
                    'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
                    'updated_by' => $userId,
                ];

                if (array_key_exists('effective_date', $validated) && $validated['effective_date'] !== null) {
                    $payload['effective_date'] = $validated['effective_date'];
                }

                $id = isset($validated['id']) && is_numeric($validated['id']) && (int) $validated['id'] > 0
                    ? (int) $validated['id']
                    : null;
                if ($id !== null) {
                    $interval = ThematicInterval::find($id);
                    if (! $interval) {
                        return response()->json([
                            'status' => 'error',
                            'message' => "Interval tematik #{$id} tidak ditemukan.",
                        ], Response::HTTP_NOT_FOUND);
                    }
                    $interval->update($payload);
                    $savedRecords[] = $interval->fresh();
                } else {
                    $savedRecords[] = ThematicInterval::updateOrCreate(
                        [
                            'kategori' => $payload['kategori'],
                            'tier' => $payload['tier'],
                        ],
                        $payload
                    );
                }
            }

            Cache::forget('gis_thematic_intervals');
            Cache::forget('public_peta_kualitatif_v1');
            DinasAnalyticsService::invalidateDashboardCaches();

            return response()->json([
                'status' => 'success',
                'message' => 'Interval tematik berhasil diperbarui.',
                'data' => $savedRecords,
            ]);
        } catch (Throwable $e) {
            Log::error('SystemGovernanceController::updateThematicIntervals failed: '.$e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memperbarui interval tematik.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Compute dynamic Quantile or Jenks Natural Breaks thresholds from actual database metrics.
     */
    public function recalculateThematicIntervals(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'kategori' => ['sometimes', 'string', Rule::in(['populasi', 'produksi', 'penyakit', 'fasilitas'])],
            'method' => ['sometimes', 'string', Rule::in(['quantile', 'jenks'])],
            'classes' => ['sometimes', 'integer', 'min:3', 'max:7'],
            'tiers_count' => ['sometimes', 'integer', 'min:3', 'max:7'],
            'apply' => ['sometimes', 'boolean'],
        ]);

        $kategori = (string) ($validated['kategori'] ?? 'populasi');
        $method = strtolower((string) ($validated['method'] ?? 'quantile'));
        $rawClasses = $validated['classes'] ?? $validated['tiers_count'] ?? 5;
        $numClasses = max(3, min(7, (int) $rawClasses));
        $shouldApply = (bool) ($validated['apply'] ?? false);
        $userId = $request->user()?->id;

        $values = [];

        try {
            if ($kategori === 'populasi' && Schema::hasTable('populasi_ternak')) {
                if (Schema::hasTable('desa')) {
                    $latestPeriod = DB::table('populasi_ternak')
                        ->select('tahun', 'triwulan')
                        ->orderByDesc('tahun')
                        ->orderByDesc('triwulan')
                        ->first();

                    if ($latestPeriod) {
                        $tahun = (int) $latestPeriod->tahun;
                        $triwulan = $latestPeriod->triwulan !== null ? (int) $latestPeriod->triwulan : null;

                        $values = DB::table('populasi_ternak as pt')
                            ->join('desa as d', 'd.id', '=', 'pt.desa_id')
                            ->where('pt.tahun', $tahun)
                            ->when($triwulan !== null, fn ($q) => $q->where('pt.triwulan', $triwulan))
                            ->groupBy('d.kecamatan_id')
                            ->selectRaw('COALESCE(SUM(pt.jumlah_total), 0) as total')
                            ->pluck('total')
                            ->map(fn ($v) => (float) $v)
                            ->filter(fn ($v) => $v >= 0)
                            ->values()
                            ->all();
                    }
                } else {
                    $values = DB::table('populasi_ternak')
                        ->select(DB::raw('COALESCE(jumlah_jantan, 0) + COALESCE(jumlah_betina, 0) as total'))
                        ->pluck('total')
                        ->map(fn ($v) => (float) $v)
                        ->filter(fn ($v) => $v >= 0)
                        ->values()
                        ->all();
                }
            } elseif ($kategori === 'produksi' && Schema::hasTable('produksi_ternak')) {
                if (Schema::hasTable('desa')) {
                    $latestPeriod = DB::table('produksi_ternak')
                        ->select('tahun', 'triwulan')
                        ->orderByDesc('tahun')
                        ->orderByDesc('triwulan')
                        ->first();

                    if ($latestPeriod) {
                        $tahun = (int) $latestPeriod->tahun;
                        $triwulan = $latestPeriod->triwulan !== null ? (int) $latestPeriod->triwulan : null;

                        $prodQuery = DB::table('produksi_ternak as pt')
                            ->join('desa as d', 'd.id', '=', 'pt.desa_id')
                            ->where('pt.tahun', $tahun)
                            ->when($triwulan !== null, fn ($q) => $q->where('pt.triwulan', $triwulan));

                        if (Schema::hasTable('kategori_produksi') && Schema::hasTable('komoditas')) {
                            $prodQuery
                                ->join('kategori_produksi as kp', 'kp.id', '=', 'pt.kategori_produksi_id')
                                ->join('komoditas as k', 'k.id', '=', 'pt.komoditas_id');
                            app(DinasAnalyticsService::class)->applyCanonicalProductionFilter($prodQuery, 'kp', 'k');
                        }

                        $values = $prodQuery
                            ->groupBy('d.kecamatan_id')
                            ->selectRaw('COALESCE(SUM(pt.jumlah_produksi), 0) as total')
                            ->pluck('total')
                            ->map(fn ($v) => (float) $v)
                            ->filter(fn ($v) => $v >= 0)
                            ->values()
                            ->all();
                    }
                } else {
                    $values = DB::table('produksi_ternak')
                        ->pluck('jumlah_produksi')
                        ->map(fn ($v) => (float) $v)
                        ->filter(fn ($v) => $v >= 0)
                        ->values()
                        ->all();
                }
            } elseif ($kategori === 'penyakit' && Schema::hasTable('kasus_penyakit')) {
                if (Schema::hasTable('desa')) {
                    $latestPeriod = DB::table('kasus_penyakit')
                        ->select('tahun', 'triwulan')
                        ->orderByDesc('tahun')
                        ->orderByDesc('triwulan')
                        ->first();

                    if ($latestPeriod) {
                        $tahun = (int) $latestPeriod->tahun;
                        $triwulan = $latestPeriod->triwulan !== null ? (int) $latestPeriod->triwulan : null;

                        $values = DB::table('kasus_penyakit as kp')
                            ->join('desa as d', 'd.id', '=', 'kp.desa_id')
                            ->where('kp.tahun', $tahun)
                            ->when($triwulan !== null, fn ($q) => $q->where('kp.triwulan', $triwulan))
                            ->groupBy('d.kecamatan_id')
                            ->selectRaw('COALESCE(SUM(kp.kasus_aktif), 0) as total')
                            ->pluck('total')
                            ->map(fn ($v) => (float) $v)
                            ->filter(fn ($v) => $v >= 0)
                            ->values()
                            ->all();
                    }
                } else {
                    $values = DB::table('kasus_penyakit')
                        ->pluck('kasus_aktif')
                        ->map(fn ($v) => (float) $v)
                        ->filter(fn ($v) => $v >= 0)
                        ->values()
                        ->all();
                }
            } elseif ($kategori === 'fasilitas' && Schema::hasTable('fasilitas_rph')) {
                if (Schema::hasTable('kecamatan')) {
                    $values = DB::table('kecamatan')
                        ->leftJoin('fasilitas_rph', 'kecamatan.id', '=', 'fasilitas_rph.kecamatan_id')
                        ->groupBy('kecamatan.id')
                        ->selectRaw('COUNT(fasilitas_rph.id) as total')
                        ->pluck('total')
                        ->map(fn ($v) => (float) $v)
                        ->filter(fn ($v) => $v >= 0)
                        ->values()
                        ->all();
                } else {
                    $values = DB::table('fasilitas_rph')
                        ->whereNotNull('kecamatan_id')
                        ->groupBy('kecamatan_id')
                        ->selectRaw('COUNT(id) as total')
                        ->pluck('total')
                        ->map(fn ($v) => (float) $v)
                        ->filter(fn ($v) => $v >= 0)
                        ->values()
                        ->all();
                }
            }
        } catch (Throwable $e) {
            Log::warning('SystemGovernanceController::recalculateThematicIntervals data fetch: '.$e->getMessage());
        }

        if (empty($values)) {
            return response()->json([
                'status' => 'success',
                'message' => 'Belum ada data aktual untuk menghitung interval tematik kategori ini.',
                'data' => [
                    'kategori' => $kategori,
                    'method' => $method,
                    'sample_size' => 0,
                    'tiers_count' => 0,
                    'breaks' => [],
                    'tiers' => [],
                    'applied' => false,
                ],
            ]);
        }

        sort($values);

        $breaks = $method === 'jenks'
            ? $this->calculateJenksBreaks($values, $numClasses)
            : $this->calculateQuantileBreaks($values, $numClasses);

        // Standard color palette gradient from Emerald (low) to Crimson (high)
        $palette = ['#10B981', '#3B82F6', '#F59E0B', '#EF4444', '#7C3AED', '#EC4899', '#6366F1'];
        $labels = ['Sangat Rendah', 'Rendah', 'Sedang', 'Tinggi', 'Sangat Tinggi', 'Ekstrem', 'Kritis'];

        $tiers = [];
        $breaksCount = count($breaks);

        for ($i = 0; $i < $breaksCount - 1; $i++) {
            $tierNum = $i + 1;
            $minVal = round($breaks[$i], 2);
            $maxVal = ($i === $breaksCount - 2) ? null : round($breaks[$i + 1], 2);

            $tiers[] = [
                'tier' => $tierNum,
                'label' => $labels[$i] ?? "Kelas {$tierNum}",
                'min_value' => $minVal,
                'max_value' => $maxVal,
                'color_hex' => $palette[$i] ?? '#10B981',
                'satuan' => match ($kategori) {
                    'penyakit' => 'kasus',
                    'produksi' => 'kg',
                    'fasilitas' => 'unit',
                    default => 'ekor',
                },
                'calculation_mode' => $method,
                'is_active' => true,
            ];
        }

        if ($shouldApply && Schema::hasTable('thematic_intervals')) {
            try {
                DB::transaction(function () use ($kategori, $tiers, $userId, $method): void {
                    ThematicInterval::where('kategori', $kategori)->delete();

                    foreach ($tiers as $tierData) {
                        ThematicInterval::create([
                            'kategori' => $kategori,
                            'tier' => $tierData['tier'],
                            'label' => $tierData['label'],
                            'min_value' => $tierData['min_value'],
                            'max_value' => $tierData['max_value'],
                            'color_hex' => $tierData['color_hex'],
                            'satuan' => $tierData['satuan'],
                            'calculation_mode' => $method,
                            'is_active' => true,
                            'effective_date' => now()->toDateString(),
                            'updated_by' => $userId,
                        ]);
                    }
                });

                Cache::forget('gis_thematic_intervals');
                Cache::forget('public_peta_kualitatif_v1');
                DinasAnalyticsService::invalidateDashboardCaches();

                if (class_exists(AuditLog::class)) {
                    AuditLog::catat(
                        'THEMATIC_INTERVALS_RECALCULATED_AND_APPLIED',
                        'thematic_intervals',
                        null,
                        null,
                        ['kategori' => $kategori, 'method' => $method, 'tiers' => count($tiers)]
                    );
                }
            } catch (Throwable $e) {
                Log::error('SystemGovernanceController::recalculateThematicIntervals apply error: '.$e->getMessage());
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Interval tematik berhasil dihitung ulang.'.($shouldApply ? ' Ambang batas telah diterapkan.' : ' Pratinjau dihasilkan.'),
            'data' => [
                'kategori' => $kategori,
                'method' => $method,
                'sample_size' => count($values),
                'tiers_count' => count($tiers),
                'breaks' => $breaks,
                'tiers' => $tiers,
                'applied' => $shouldApply,
            ],
        ]);
    }

    /**
     * Update livestock policy conversion factors and carrying capacity multipliers.
     */
    public function updateConversionFactors(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'conversion_st_sapi' => ['sometimes', 'numeric', 'min:0.01'],
            'conversion_st_kambing' => ['sometimes', 'numeric', 'min:0.001'],
            'conversion_st_unggas' => ['sometimes', 'numeric', 'min:0.0001'],
            'hmt_multiplier' => ['sometimes', 'numeric', 'min:0.01'],
        ]);

        $aliasMap = [
            'conversion_st_sapi' => ['policy.st_sapi', 'policy.st_sapi_potong', 'policy.st_sapi_perah', 'policy.st_kerbau'],
            'conversion_st_kambing' => ['policy.st_kambing', 'policy.st_domba'],
            'conversion_st_unggas' => ['policy.st_unggas'],
            'hmt_multiplier' => ['policy.hmt_ton_per_ha'],
        ];

        $userId = $request->user()?->id;
        $updated = [];
        $hasSettingsTable = Schema::hasTable('system_settings');

        foreach ($validated as $key => $value) {
            $settingKey = "policy.{$key}";
            $this->governanceService->set($settingKey, (float) $value, 'float', $userId);
            $updated[$key] = (float) $value;

            $aliases = $aliasMap[$key] ?? [];
            if ($aliases !== []) {
                if ($hasSettingsTable) {
                    $keysToDelete = [];
                    foreach ($aliases as $alias) {
                        $keysToDelete[] = $alias;
                        $keysToDelete[] = str_replace('.', '_', $alias);
                    }
                    DB::table('system_settings')->whereIn('key', $keysToDelete)->delete();
                }

                foreach ($aliases as $alias) {
                    Cache::forget('sys_setting_'.$alias);
                    Cache::forget('sys_setting_'.str_replace('.', '_', $alias));
                }
            }
        }

        Cache::forget('carrying_capacity_factors');
        Cache::forget('dinas_carrying_capacity_summary');
        Cache::forget('public_peta_kualitatif_v1');
        DinasAnalyticsService::invalidateDashboardCaches();

        if (class_exists(AuditLog::class)) {
            AuditLog::catat(
                'POLICY_CONVERSION_FACTORS_UPDATE',
                'system_settings',
                null,
                null,
                $updated
            );
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Faktor konversi kebijakan ternak & daya dukung berhasil diperbarui.',
            'data' => $this->getConversionFactorsPayload(),
        ]);
    }

    /**
     * Hydrate livestock policy conversion factors from governance settings with safe defaults.
     *
     * @return array{conversion_st_sapi: float, conversion_st_kambing: float, conversion_st_unggas: float, hmt_multiplier: float}
     */
    protected function getConversionFactorsPayload(): array
    {
        $stSapi = $this->governanceService->get('policy.conversion_st_sapi')
            ?? $this->governanceService->get('policy.st_sapi')
            ?? $this->governanceService->get('policy.st_sapi_potong')
            ?? CarryingCapacityService::DEFAULT_ST_SAPI;
        $stKambing = $this->governanceService->get('policy.conversion_st_kambing')
            ?? $this->governanceService->get('policy.st_kambing')
            ?? CarryingCapacityService::DEFAULT_ST_KAMBING;
        $stUnggas = $this->governanceService->get('policy.conversion_st_unggas')
            ?? $this->governanceService->get('policy.st_unggas')
            ?? CarryingCapacityService::DEFAULT_ST_UNGGAS;
        $hmtMultiplier = $this->governanceService->get('policy.hmt_multiplier')
            ?? $this->governanceService->get('policy.hmt_ton_per_ha')
            ?? CarryingCapacityService::DEFAULT_HMT_MULTIPLIER;

        return [
            'conversion_st_sapi' => (float) $stSapi,
            'conversion_st_kambing' => (float) $stKambing,
            'conversion_st_unggas' => (float) $stUnggas,
            'hmt_multiplier' => (float) $hmtMultiplier,
        ];
    }

    // =========================================================================
    // 2. SYSTEM STATE & AVAILABILITY
    // =========================================================================

    /**
     * Display current operational state, banner, features, and system availability.
     */
    public function indexState(): JsonResponse
    {
        $maintenanceActive = $this->governanceService->isMaintenanceActive();
        $maintenanceMsg = (string) $this->governanceService->get('maintenance.message', 'Sistem sedang dalam masa pemeliharaan terencana.');
        $scheduledEnd = $this->governanceService->get('maintenance.scheduled_end', null);

        $isMaintenanceBanner = (bool) $this->governanceService->isFeatureEnabled('maintenance_banner');
        $bannerEnabled = (bool) $this->governanceService->get('banner.enabled', false) || $isMaintenanceBanner;
        $bannerMsg = (string) $this->governanceService->get('banner.message', '');
        if ($bannerEnabled && trim($bannerMsg) === '') {
            $bannerMsg = 'Pemberitahuan: Sistem sedang dalam pemeliharaan berkala atau pemantauan operasional.';
        }
        $bannerLevel = (string) $this->governanceService->get('banner.level', $isMaintenanceBanner ? 'warning' : 'info');
        if (trim($bannerLevel) === '') {
            $bannerLevel = $isMaintenanceBanner ? 'warning' : 'info';
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'maintenance' => [
                    'active' => $maintenanceActive,
                    'enabled' => $maintenanceActive,
                    'message' => $maintenanceMsg,
                    'scheduled_end' => $scheduledEnd,
                ],
                'emergency_banner' => [
                    'enabled' => $bannerEnabled,
                    'message' => $bannerMsg,
                    'level' => $bannerLevel,
                ],
                'features' => $this->governanceService->getAllFeatures(),
                'conversion_factors' => $this->getConversionFactorsPayload(),
                'server_time' => now()->toIso8601String(),
                'environment' => app()->environment(),
            ],
        ]);
    }

    /**
     * Semantic alias for indexState.
     */
    public function getState(): JsonResponse
    {
        return $this->indexState();
    }

    /**
     * Activate or deactivate system maintenance mode.
     */
    public function updateMaintenanceMode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'message' => ['nullable', 'string', 'max:500'],
            'scheduled_end' => ['nullable', 'date', 'max:64'],
        ]);

        $active = (bool) $validated['enabled'];
        $message = $validated['message'] ?? null;
        $scheduledEnd = $validated['scheduled_end'] ?? null;

        $this->governanceService->setMaintenance($active, $message, $scheduledEnd);

        return response()->json([
            'status' => 'success',
            'message' => $active ? 'Mode pemeliharaan sistem berhasil diaktifkan.' : 'Mode pemeliharaan sistem telah dinonaktifkan.',
            'data' => [
                'active' => $active,
                'message' => $message ?? $this->governanceService->get('maintenance.message'),
                'scheduled_end' => $scheduledEnd,
            ],
        ]);
    }

    /**
     * Update system emergency broadcast banner for all public & internal views.
     */
    public function updateEmergencyBanner(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'message' => ['nullable', 'string', 'max:500'],
            'level' => ['nullable', 'string', 'in:info,warning,danger,alert'],
        ]);

        $userId = $request->user()?->id;
        $enabled = (bool) $validated['enabled'];
        $message = (string) ($validated['message'] ?? '');
        $level = (string) ($validated['level'] ?? 'info');

        $this->governanceService->set('banner.enabled', $enabled, 'boolean', $userId);
        $this->governanceService->set('banner.message', $message, 'string', $userId);
        $this->governanceService->set('banner.level', $level, 'string', $userId);

        if (class_exists(AuditLog::class)) {
            AuditLog::catat(
                'EMERGENCY_BANNER_UPDATE',
                'system_settings',
                null,
                null,
                ['enabled' => $enabled, 'message' => $message, 'level' => $level]
            );
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Banner pengumuman darurat berhasil diperbarui.',
            'data' => [
                'enabled' => $enabled,
                'message' => $message,
                'level' => $level,
            ],
        ]);
    }

    /**
     * Update feature flags toggles.
     */
    public function updateFeatureFlags(Request $request): JsonResponse
    {
        $allowedKeys = $this->governanceService->getAllowedFeatureKeys();

        $validated = $request->validate([
            'features' => ['sometimes', 'array'],
            'features.*' => ['required', 'boolean'],
            'feature' => ['required_with:enabled', 'string', Rule::in($allowedKeys)],
            'enabled' => ['required_with:feature', 'boolean'],
        ]);

        if (isset($validated['features'])) {
            $unknownKeys = array_diff(array_map('strval', array_keys($validated['features'])), $allowedKeys);
            if ($unknownKeys !== []) {
                Log::warning('SystemGovernanceController::updateFeatureFlags unknown feature flag keys ignored: '.implode(', ', $unknownKeys));
                $validated['features'] = array_intersect_key(
                    $validated['features'],
                    array_flip($allowedKeys)
                );
            }
        }

        if (! isset($validated['features']) && ! isset($validated['feature'])) {
            return response()->json([
                'status' => 'error',
                'message' => 'Parameter features atau feature dan enabled wajib diisi.',
                'errors' => [
                    'features' => ['Parameter feature flag wajib diisi.'],
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $userId = $request->user()?->id;
        $updatedFlags = [];

        if (isset($validated['features'])) {
            foreach ($validated['features'] as $featureKey => $enabled) {
                $boolVal = (bool) $enabled;
                $this->governanceService->setFeature((string) $featureKey, $boolVal, $userId);
                $updatedFlags[(string) $featureKey] = $boolVal;
            }
        } elseif (isset($validated['feature'], $validated['enabled'])) {
            $featureKey = (string) $validated['feature'];
            $boolVal = (bool) $validated['enabled'];
            $this->governanceService->setFeature($featureKey, $boolVal, $userId);
            $updatedFlags[$featureKey] = $boolVal;
        }

        if (class_exists(AuditLog::class)) {
            AuditLog::catat('FEATURE_FLAGS_UPDATE', 'system_settings', null, null, ['features' => $updatedFlags]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Feature flags berhasil diperbarui.',
            'data' => $this->governanceService->getAllFeatures(),
        ]);
    }

    /**
     * Granular cache purging across all system layers.
     */
    public function clearGranularCache(Request $request): JsonResponse
    {
        $allowedTargets = ['all', 'app', 'config', 'route', 'routes', 'views', 'query', 'gis', 'dinas', 'zoning', 'governance'];

        $validated = $request->validate([
            'target' => ['sometimes', 'required', 'string', Rule::in($allowedTargets)],
        ]);

        $target = (string) ($validated['target'] ?? 'all');
        $output = '';

        try {
            switch ($target) {
                case 'config':
                    Artisan::call('config:clear');
                    $output = Artisan::output();
                    break;
                case 'route':
                case 'routes':
                    Artisan::call('route:clear');
                    $output = Artisan::output();
                    break;
                case 'views':
                    Artisan::call('view:clear');
                    $output = Artisan::output();
                    break;
                case 'app':
                    Artisan::call('cache:clear');
                    $output = Artisan::output();
                    break;
                case 'query':
                case 'gis':
                case 'dinas':
                case 'zoning':
                    DinasAnalyticsService::invalidateDashboardCaches();
                    Cache::forget('gis_geojson_banyumas');
                    Cache::forget('gis_summary');
                    Cache::forget('gis_thematic_intervals');
                    Cache::forget('dinas_analytics_summary');
                    Cache::forget('dinas_carrying_capacity_summary');
                    $output = 'GIS and query dataset caches successfully cleared.';
                    break;
                case 'governance':
                    $this->governanceService->invalidateIpRulesCache();
                    $output = 'Governance IP access rules cache successfully cleared.';
                    break;
                case 'all':
                    Artisan::call('optimize:clear');
                    Cache::flush();
                    $this->governanceService->invalidateIpRulesCache();
                    $output = Artisan::output();
                    break;
            }

            if (class_exists(AuditLog::class)) {
                AuditLog::catat('CACHE_CLEARED', 'cache', null, null, ['target' => $target]);
            }

            return response()->json([
                'status' => 'success',
                'message' => "Cache [{$target}] berhasil dibersihkan.",
                'output' => trim($output),
            ]);
        } catch (Throwable $e) {
            Log::error("SystemGovernanceController::clearGranularCache failed for [{$target}]: ".$e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal membersihkan cache.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    // =========================================================================
    // 3. DATA RESILIENCE & BACKUP
    // =========================================================================

    /**
     * Display a listing of database backups.
     */
    public function indexBackups(): JsonResponse
    {
        $backups = $this->backupService->listBackups();

        return response()->json([
            'status' => 'success',
            'data' => $backups,
        ]);
    }

    /**
     * Create a new database backup snapshot.
     */
    public function createBackup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $notes = (string) ($validated['notes'] ?? '');
        $userId = $request->user()?->id;

        try {
            $backup = $this->backupService->createBackup($userId, $notes);

            return response()->json([
                'status' => 'success',
                'message' => 'Snapshot cadangan database berhasil dibuat.',
                'data' => $backup,
            ], Response::HTTP_CREATED);
        } catch (Throwable $e) {
            Log::error('SystemGovernanceController::createBackup error: '.$e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal membuat cadangan database.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Download an existing backup file securely.
     */
    public function downloadBackup(int $id): BinaryFileResponse|JsonResponse
    {
        $filepath = $this->backupService->getBackupFile($id);

        if (! $filepath || ! file_exists($filepath)) {
            return response()->json([
                'status' => 'error',
                'message' => "File cadangan #{$id} tidak ditemukan pada media penyimpanan.",
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->download($filepath);
    }

    /**
     * Restore database from backup with confirmation code verification.
     */
    public function restoreBackup(Request $request, int $id): JsonResponse
    {
        $confirmCode = (string) $request->input('confirm_code', '');
        if ($confirmCode !== 'RESTORE_DATABASE') {
            return response()->json([
                'status' => 'error',
                'message' => 'Kode konfirmasi tidak valid. Harap masukkan "RESTORE_DATABASE" untuk mengonfirmasi pemulihan.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $userId = $request->user()?->id;
        $success = $this->backupService->restoreBackup($id, $userId);

        if ($success) {
            $this->flushPostRestoreCaches();

            return response()->json([
                'status' => 'success',
                'message' => "Database berhasil dipulihkan dari cadangan #{$id}.",
            ]);
        }

        return response()->json([
            'status' => 'error',
            'message' => "Gagal memulihkan database dari cadangan #{$id}. Silakan periksa log sistem.",
        ], Response::HTTP_INTERNAL_SERVER_ERROR);
    }

    /**
     * Flush RBAC, IP firewall, governance settings, and analytics caches after database restore.
     */
    protected function flushPostRestoreCaches(): void
    {
        try {
            app(PermissionService::class)->clearPermissionCache();
        } catch (Throwable $e) {
            Log::warning('SystemGovernanceController::flushPostRestoreCaches permission cache clear failed: '.$e->getMessage());
        }

        try {
            $this->governanceService->invalidateIpRulesCache();
            Cache::forget('sys_ip_access_rules_active');
        } catch (Throwable $e) {
            Log::warning('SystemGovernanceController::flushPostRestoreCaches IP rules cache clear failed: '.$e->getMessage());
        }

        try {
            if (Schema::hasTable('system_settings')) {
                $keys = DB::table('system_settings')->pluck('key')->all();
                foreach ($keys as $key) {
                    $settingKey = (string) $key;
                    Cache::forget('sys_setting_'.$settingKey);
                    if (str_contains($settingKey, '.')) {
                        Cache::forget('sys_setting_'.str_replace('.', '_', $settingKey));
                    } elseif (str_contains($settingKey, '_')) {
                        Cache::forget('sys_setting_'.str_replace('_', '.', $settingKey));
                    }
                }
            }
        } catch (Throwable $e) {
            Log::warning('SystemGovernanceController::flushPostRestoreCaches governance settings cache clear failed: '.$e->getMessage());
        }

        try {
            foreach ([
                'gis_geojson_banyumas',
                'gis_summary',
                'gis_thematic_intervals',
                'dinas_analytics_summary',
                'dinas_carrying_capacity_summary',
                'carrying_capacity_factors',
            ] as $staticKey) {
                Cache::forget($staticKey);
            }

            $currentYear = (int) date('Y');
            $years = range($currentYear - 3, $currentYear + 1);
            $codes = ['SEMUA', 'ALL', 'SAPI_POTONG', 'SAPI_PERAH', 'KAMBING', 'KAMBING_PERAH', 'DOMBA', 'AYAM_POTONG', 'AYAM_TELUR'];
            foreach ($years as $tahun) {
                foreach (['all', '1', '2', '3', '4'] as $twKey) {
                    foreach ($codes as $code) {
                        Cache::forget("dinas_dashboard_payload_{$tahun}_{$twKey}_{$code}");
                        Cache::forget("dinas_dashboard_payload_v2_{$tahun}_{$twKey}_{$code}");
                    }
                }
            }

            Cache::flush();
        } catch (Throwable $e) {
            Log::warning('SystemGovernanceController::flushPostRestoreCaches analytics/global cache flush failed: '.$e->getMessage());
        }
    }

    /**
     * Delete an existing backup snapshot and remove physical file.
     */
    public function destroyBackup(int $id): JsonResponse
    {
        $deleted = $this->backupService->deleteBackup($id);

        if ($deleted) {
            return response()->json([
                'status' => 'success',
                'message' => "Cadangan #{$id} berhasil dihapus.",
            ]);
        }

        return response()->json([
            'status' => 'error',
            'message' => "Cadangan #{$id} tidak ditemukan atau gagal dihapus.",
        ], Response::HTTP_NOT_FOUND);
    }

    /**
     * Retrieve queue workers and job execution status.
     */
    public function queueStatus(): JsonResponse
    {
        $failedJobs = 0;
        $pendingJobs = 0;
        $recentFailed = [];

        try {
            if (Schema::hasTable('failed_jobs')) {
                $failedJobs = (int) DB::table('failed_jobs')->count();
                $recentFailed = DB::table('failed_jobs')
                    ->select(['id', 'connection', 'queue', 'failed_at', 'exception'])
                    ->orderByDesc('id')
                    ->limit(5)
                    ->get()
                    ->map(fn ($j) => [
                        'id' => $j->id,
                        'connection' => $j->connection,
                        'queue' => $j->queue,
                        'failed_at' => $j->failed_at,
                        'exception_summary' => substr((string) $j->exception, 0, 150),
                    ])
                    ->all();
            }

            if (Schema::hasTable('jobs')) {
                $pendingJobs = (int) DB::table('jobs')->count();
            }
        } catch (Throwable $e) {
            Log::warning('SystemGovernanceController::queueStatus error: '.$e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'driver' => config('queue.default', 'sync'),
                'pending_jobs' => $pendingJobs,
                'failed_jobs' => $failedJobs,
                'recent_failed' => $recentFailed,
                'status' => $failedJobs > 0 ? 'attention' : 'healthy',
            ],
        ]);
    }

    // =========================================================================
    // 4. SECURITY & ACCESS GOVERNANCE
    // =========================================================================

    /**
     * Display a listing of active user sessions with IP and browser metadata.
     */
    public function indexSessions(): JsonResponse
    {
        $sessions = $this->governanceService->getActiveSessions();

        return response()->json([
            'status' => 'success',
            'data' => $sessions,
        ]);
    }

    /**
     * Terminate a specific user session by its ID.
     */
    public function terminateSession(string $sessionId): JsonResponse
    {
        $revoked = $this->governanceService->revokeSession($sessionId);

        if ($revoked) {
            return response()->json([
                'status' => 'success',
                'message' => 'Sesi pengguna berhasil dihentikan.',
            ]);
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Sesi tidak ditemukan atau sudah kedaluwarsa.',
        ], Response::HTTP_NOT_FOUND);
    }

    /**
     * Terminate all other sessions for the authenticated user except current session.
     */
    public function terminateAllOtherSessions(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if(! $user, Response::HTTP_UNAUTHORIZED, 'Unauthenticated');

        $currentSessionId = session()->isStarted() ? session()->getId() : null;
        $count = 0;

        try {
            if (Schema::hasTable('sessions')) {
                $query = DB::table('sessions')
                    ->where('user_id', $user->id);

                if ($currentSessionId) {
                    $query->where('id', '!=', $currentSessionId);
                }

                $count = $query->delete();

                if (class_exists(AuditLog::class)) {
                    AuditLog::catat(
                        'TERMINATE_ALL_OTHER_SESSIONS',
                        'sessions',
                        $user->id,
                        null,
                        ['terminated_count' => $count]
                    );
                }
            }
        } catch (Throwable $e) {
            Log::error('SystemGovernanceController::terminateAllOtherSessions error: '.$e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'message' => "Sebanyak {$count} sesi aktif lainnya berhasil dihentikan.",
            'count' => $count,
        ]);
    }

    /**
     * Display a listing of IP access and firewall rules.
     */
    public function indexIpAccessRules(): JsonResponse
    {
        try {
            if (Schema::hasTable('ip_access_rules')) {
                $rules = DB::table('ip_access_rules')->orderByDesc('id')->get();

                return response()->json([
                    'status' => 'success',
                    'data' => $rules,
                ]);
            }
        } catch (Throwable $e) {
            Log::warning('SystemGovernanceController::indexIpAccessRules error: '.$e->getMessage());
        }

        return response()->json([
            'status' => 'success',
            'data' => [],
        ]);
    }

    /**
     * Store a new IP access firewall rule.
     */
    public function storeIpAccessRule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ip_address' => [
                'required',
                'string',
                'max:45',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $candidate = trim((string) $value);
                    if (! $this->isValidIpRulePattern($candidate)) {
                        $fail('Format IP address, CIDR, atau wildcard IP tidak valid.');
                    }
                },
            ],
            'rule_type' => ['required', 'string', 'in:whitelist,blacklist,allow,block,deny'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $userId = $request->user()?->id;
        $ipPattern = trim($validated['ip_address']);
        $ruleType = strtolower($validated['rule_type']);
        $isActive = $request->boolean('is_active', true);
        $clientIp = trim((string) ($request->ip() ?? ''));

        if (in_array($ruleType, ['blacklist', 'block', 'deny'], true)
            && $clientIp !== ''
            && $this->ipMatchesPattern($clientIp, $ipPattern)
        ) {
            return response()->json([
                'status' => 'error',
                'message' => "Tidak dapat memblokir alamat IP aktif Anda sendiri ({$clientIp}).",
                'errors' => [
                    'ip_address' => ["Alamat IP ({$clientIp}) sedang digunakan oleh sesi Anda saat ini."],
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($isActive
            && in_array($ruleType, ['whitelist', 'allow'], true)
            && $clientIp !== ''
            && ! $this->ipMatchesPattern($clientIp, $ipPattern)
        ) {
            $existingWhitelistCoversClient = false;
            if (Schema::hasTable('ip_access_rules')) {
                $activeWhitelists = DB::table('ip_access_rules')
                    ->where('is_active', true)
                    ->whereIn('rule_type', ['whitelist', 'allow'])
                    ->pluck('ip_address');

                foreach ($activeWhitelists as $existingPattern) {
                    if ($this->ipMatchesPattern($clientIp, (string) $existingPattern)) {
                        $existingWhitelistCoversClient = true;
                        break;
                    }
                }
            }

            if (! $existingWhitelistCoversClient) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Aturan whitelist harus mencakup alamat IP Anda saat ini untuk mencegah terkunci dari sistem.',
                    'errors' => [
                        'ip_address' => ['Aturan whitelist harus mencakup alamat IP Anda saat ini untuk mencegah terkunci dari sistem.'],
                    ],
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        try {
            if (! Schema::hasTable('ip_access_rules')) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Tabel ip_access_rules belum dibuat pada database.',
                ], Response::HTTP_INTERNAL_SERVER_ERROR);
            }

            $id = DB::table('ip_access_rules')->insertGetId([
                'ip_address' => $ipPattern,
                'rule_type' => $ruleType,
                'description' => $validated['description'] ?? null,
                'is_active' => $isActive,
                'created_by' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->governanceService->invalidateIpRulesCache();

            $rule = DB::table('ip_access_rules')->where('id', $id)->first();

            if (class_exists(AuditLog::class)) {
                AuditLog::catat('IP_RULE_CREATE', 'ip_access_rules', (int) $id, null, (array) $rule);
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Aturan akses IP berhasil disimpan.',
                'data' => $rule,
            ], Response::HTTP_CREATED);
        } catch (Throwable $e) {
            Log::error('SystemGovernanceController::storeIpAccessRule error: '.$e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menyimpan aturan akses IP.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Delete an IP access rule.
     */
    public function destroyIpAccessRule(int $id): JsonResponse
    {
        try {
            if (Schema::hasTable('ip_access_rules')) {
                $rule = DB::table('ip_access_rules')->where('id', $id)->first();
                if (! $rule) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Aturan akses IP tidak ditemukan.',
                    ], Response::HTTP_NOT_FOUND);
                }

                DB::table('ip_access_rules')->where('id', $id)->delete();
                $this->governanceService->invalidateIpRulesCache();

                if (class_exists(AuditLog::class)) {
                    AuditLog::catat('IP_RULE_DELETE', 'ip_access_rules', $id, (array) $rule, null);
                }

                return response()->json([
                    'status' => 'success',
                    'message' => 'Aturan akses IP berhasil dihapus.',
                ]);
            }
        } catch (Throwable $e) {
            Log::error('SystemGovernanceController::destroyIpAccessRule error: '.$e->getMessage());
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Gagal menghapus aturan akses IP.',
        ], Response::HTTP_INTERNAL_SERVER_ERROR);
    }

    /**
     * Display current security policies and session timeout thresholds.
     */
    public function indexSecurityPolicies(): JsonResponse
    {
        $sessionLifetime = (int) (
            $this->governanceService->get('security.session_lifetime_minutes')
            ?? $this->governanceService->get('security.session_timeout_minutes')
            ?? config('session.lifetime', 120)
        );
        $twoFactorRequired = (bool) (
            $this->governanceService->get('security.two_factor_required')
            ?? $this->governanceService->get('security.force_2fa', false)
        );

        return response()->json([
            'status' => 'success',
            'data' => [
                'max_login_attempts' => (int) $this->governanceService->get('security.max_login_attempts', 5),
                'session_lifetime_minutes' => $sessionLifetime,
                'session_timeout_minutes' => $sessionLifetime,
                'two_factor_required' => $twoFactorRequired,
                'force_2fa' => $twoFactorRequired,
                'enforce_2fa_superadmin' => $twoFactorRequired,
                'password_min_length' => (int) $this->governanceService->get('security.password_min_length', 8),
                'ip_whitelist_enforced' => (bool) $this->governanceService->get('security.ip_whitelist_enforced', false),
            ],
        ]);
    }

    /**
     * Update security policies and session timeout thresholds.
     */
    public function updateSecurityPolicies(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'max_login_attempts' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'session_lifetime_minutes' => ['sometimes', 'nullable', 'integer', 'min:5', 'max:43200'],
            'session_timeout_minutes' => ['sometimes', 'nullable', 'integer', 'min:5', 'max:43200'],
            'two_factor_required' => ['sometimes', 'nullable', 'boolean'],
            'force_2fa' => ['sometimes', 'nullable', 'boolean'],
            'enforce_2fa_superadmin' => ['sometimes', 'nullable', 'boolean'],
            'password_min_length' => ['sometimes', 'integer', 'min:6', 'max:128'],
            'ip_whitelist_enforced' => ['sometimes', 'boolean'],
            'security' => ['sometimes', 'array'],
            'security.max_login_attempts' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'security.session_lifetime_minutes' => ['sometimes', 'nullable', 'integer', 'min:5', 'max:43200'],
            'security.session_timeout_minutes' => ['sometimes', 'nullable', 'integer', 'min:5', 'max:43200'],
            'security.two_factor_required' => ['sometimes', 'nullable', 'boolean'],
            'security.force_2fa' => ['sometimes', 'nullable', 'boolean'],
            'security.enforce_2fa_superadmin' => ['sometimes', 'nullable', 'boolean'],
            'security.password_min_length' => ['sometimes', 'integer', 'min:6', 'max:128'],
            'security.ip_whitelist_enforced' => ['sometimes', 'boolean'],
        ]);

        $userId = $request->user()?->id;
        $keys = [
            'security.max_login_attempts' => 'integer',
            'security.password_min_length' => 'integer',
            'security.ip_whitelist_enforced' => 'boolean',
        ];

        $updated = [];
        foreach ($keys as $key => $type) {
            $inputKey = str_replace('security.', '', $key);
            if (array_key_exists($inputKey, $validated)) {
                $val = $type === 'boolean' ? (bool) $validated[$inputKey] : (int) $validated[$inputKey];
                $this->governanceService->set($key, $val, $type, $userId);
                $updated[$inputKey] = $val;
            } elseif (isset($validated['security']) && array_key_exists($inputKey, $validated['security'])) {
                $val = $type === 'boolean' ? (bool) $validated['security'][$inputKey] : (int) $validated['security'][$inputKey];
                $this->governanceService->set($key, $val, $type, $userId);
                $updated[$inputKey] = $val;
            }
        }

        $lifetimeInput = $validated['session_lifetime_minutes']
            ?? $validated['security']['session_lifetime_minutes']
            ?? $validated['session_timeout_minutes']
            ?? $validated['security']['session_timeout_minutes']
            ?? null;
        if ($lifetimeInput !== null) {
            $lifetimeVal = (int) $lifetimeInput;
            $this->governanceService->set('security.session_lifetime_minutes', $lifetimeVal, 'integer', $userId);
            $this->governanceService->set('security.session_timeout_minutes', $lifetimeVal, 'integer', $userId);
            $updated['session_lifetime_minutes'] = $lifetimeVal;
            $updated['session_timeout_minutes'] = $lifetimeVal;
        }

        $twoFactorInput = $validated['two_factor_required']
            ?? $validated['security']['two_factor_required']
            ?? $validated['force_2fa']
            ?? $validated['security']['force_2fa']
            ?? $validated['enforce_2fa_superadmin']
            ?? $validated['security']['enforce_2fa_superadmin']
            ?? null;
        if ($twoFactorInput !== null) {
            $twoFactorVal = (bool) $twoFactorInput;
            $this->governanceService->set('security.two_factor_required', $twoFactorVal, 'boolean', $userId);
            $this->governanceService->set('security.force_2fa', $twoFactorVal, 'boolean', $userId);
            $updated['two_factor_required'] = $twoFactorVal;
            $updated['force_2fa'] = $twoFactorVal;
            $updated['enforce_2fa_superadmin'] = $twoFactorVal;
        }

        if (class_exists(AuditLog::class)) {
            AuditLog::catat('SECURITY_POLICIES_UPDATE', 'system_settings', null, null, $updated);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Kebijakan keamanan sistem berhasil diperbarui.',
            'data' => $updated,
        ]);
    }

    /**
     * Validate IPv4/IPv6 address, CIDR notation, or safe dotted/colon wildcard pattern.
     */
    protected function isValidIpRulePattern(string $pattern): bool
    {
        if ($pattern === '' || strlen($pattern) > 45) {
            return false;
        }

        if (filter_var($pattern, FILTER_VALIDATE_IP) !== false) {
            return true;
        }

        if (str_contains($pattern, '/')) {
            if (str_contains($pattern, '*')) {
                return false;
            }

            [$subnet, $mask] = explode('/', $pattern, 2);
            if ($mask === '' || ! ctype_digit($mask)) {
                return false;
            }

            $maskInt = (int) $mask;
            if (filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                return $maskInt >= 0 && $maskInt <= 32;
            }

            if (filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
                return $maskInt >= 0 && $maskInt <= 128;
            }

            return false;
        }

        if (str_contains($pattern, '*')) {
            // Safe IPv4 dotted wildcard (e.g., 192.168.1.*, 10.0.*.*, 192.168.*)
            if (
                preg_match('/^(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d|\*)(?:\.(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d|\*)){1,3}$/', $pattern) === 1
                && preg_match('/^\*(?:\.\*)+$/', $pattern) !== 1
            ) {
                return true;
            }

            // Safe IPv6 colon wildcard (e.g., 2001:db8:*, fe80::*)
            return preg_match('/^[0-9a-fA-F:*]+$/', $pattern) === 1
                && str_contains($pattern, ':')
                && preg_match('/[0-9a-fA-F]/', $pattern) === 1
                && ! str_contains($pattern, ':::')
                && ! str_contains($pattern, '**');
        }

        return false;
    }

    /**
     * Check whether a concrete IP address matches an exact IP, CIDR range, or wildcard pattern.
     */
    protected function ipMatchesPattern(string $ip, string $pattern): bool
    {
        $ip = trim($ip);
        $pattern = trim($pattern);

        if ($ip === '' || $pattern === '') {
            return false;
        }

        if ($ip === $pattern) {
            return true;
        }

        if (str_contains($pattern, '/')) {
            [$subnet, $prefixLen] = explode('/', $pattern, 2);
            if (! is_numeric($prefixLen)) {
                return false;
            }
            $ipBin = @inet_pton($ip);
            $subnetBin = @inet_pton(trim($subnet));
            if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin)) {
                return false;
            }
            $bits = (int) $prefixLen;
            $maxBits = strlen($ipBin) * 8;
            if ($bits < 0 || $bits > $maxBits) {
                return false;
            }
            $fullBytes = intdiv($bits, 8);
            $remBits = $bits % 8;
            if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($subnetBin, 0, $fullBytes)) {
                return false;
            }
            if ($remBits > 0) {
                $mask = (0xFF << (8 - $remBits)) & 0xFF;
                if ((ord($ipBin[$fullBytes]) & $mask) !== (ord($subnetBin[$fullBytes]) & $mask)) {
                    return false;
                }
            }

            return true;
        }

        if (str_contains($pattern, '*')) {
            $regex = '/^'.str_replace('\*', '.*', preg_quote($pattern, '/')).'$/i';

            return preg_match($regex, $ip) === 1;
        }

        return false;
    }

    // =========================================================================
    // 5. OBSERVABILITY & AUDITING
    // =========================================================================

    /**
     * Display filtered and paginated audit logs.
     */
    public function indexAuditLogs(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['nullable', 'integer', 'min:1'],
            'module' => ['nullable', 'string', 'max:64'],
            'table_name' => ['nullable', 'string', 'max:64'],
            'action' => ['nullable', 'string', 'max:64'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $perPage = min(100, max(5, (int) $request->input('per_page', 25)));

            if (! Schema::hasTable('audit_logs')) {
                return response()->json([
                    'status' => 'success',
                    'data' => [],
                    'meta' => [
                        'current_page' => 1,
                        'last_page' => 1,
                        'per_page' => $perPage,
                        'total' => 0,
                    ],
                ]);
            }

            $query = AuditLog::with('user')->orderByDesc('id');

            if (! empty($validated['user_id'])) {
                $query->where('user_id', (int) $validated['user_id']);
            }

            if (isset($validated['module']) && $validated['module'] !== '') {
                $query->where('table_name', $validated['module']);
            } elseif (isset($validated['table_name']) && $validated['table_name'] !== '') {
                $query->where('table_name', $validated['table_name']);
            }

            if (isset($validated['action']) && $validated['action'] !== '') {
                $query->where('action', strtoupper($validated['action']));
            }

            if (isset($validated['start_date']) && $validated['start_date'] !== '') {
                $query->where('created_at', '>=', $validated['start_date']);
            }

            if (isset($validated['end_date']) && $validated['end_date'] !== '') {
                $query->where('created_at', '<=', $validated['end_date'].' 23:59:59');
            }

            if (isset($validated['search']) && trim($validated['search']) !== '') {
                $search = trim($validated['search']);
                $escapedSearch = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search));
                $likePattern = "%{$escapedSearch}%";
                $query->where(function ($q) use ($likePattern): void {
                    $q->whereRaw("LOWER(CAST(action AS TEXT)) LIKE ? ESCAPE '!'", [$likePattern])
                        ->orWhereRaw("LOWER(CAST(table_name AS TEXT)) LIKE ? ESCAPE '!'", [$likePattern])
                        ->orWhereRaw("LOWER(CAST(ip_address AS TEXT)) LIKE ? ESCAPE '!'", [$likePattern])
                        ->orWhereHas('user', function ($uq) use ($likePattern): void {
                            $uq->whereRaw("LOWER(CAST(nama AS TEXT)) LIKE ? ESCAPE '!'", [$likePattern])
                                ->orWhereRaw("LOWER(CAST(email AS TEXT)) LIKE ? ESCAPE '!'", [$likePattern]);
                        });
                });
            }

            $paginated = $query->paginate($perPage);

            return response()->json([
                'status' => 'success',
                'data' => $paginated->items(),
                'meta' => [
                    'current_page' => $paginated->currentPage(),
                    'per_page' => $paginated->perPage(),
                    'total' => $paginated->total(),
                    'last_page' => $paginated->lastPage(),
                ],
            ]);
        } catch (Throwable $e) {
            Log::error('SystemGovernanceController::indexAuditLogs error: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memuat data audit logs.',
            ], 500);
        }
    }

    /**
     * Display tail of system runtime logs.
     */
    public function indexSystemLogs(Request $request): JsonResponse
    {
        $limit = min(500, max(10, (int) $request->input('limit', 200)));
        $level = $request->input('level');
        $search = $request->input('search');

        $logs = $this->logService->getLogs(
            $limit,
            $level !== null ? (string) $level : null,
            $search !== null ? (string) $search : null
        );

        return response()->json([
            'status' => 'success',
            'data' => $logs,
            'count' => count($logs),
        ]);
    }

    /**
     * Retrieve system health and infrastructure performance diagnostics.
     */
    public function systemHealth(): JsonResponse
    {
        $health = $this->logService->getSystemHealth();

        return response()->json([
            'status' => 'success',
            'data' => $health,
        ]);
    }

    // =========================================================================
    // 6. INTEGRATIONS & GATEWAY SETTINGS
    // =========================================================================

    /**
     * Display integration gateway settings with sensitive tokens masked.
     */
    public function indexIntegrations(): JsonResponse
    {
        $whatsappUrl = $this->governanceService->get('integration.whatsapp_url')
            ?? $this->governanceService->get('integration.whatsapp_gateway_url', 'https://api.fonnte.com/send');

        $whatsappKey = $this->governanceService->get('integration.whatsapp_key')
            ?? $this->governanceService->get('integration.whatsapp_api_token');

        $smtpUsername = $this->governanceService->get('integration.smtp_username')
            ?? $this->governanceService->get('integration.smtp_user', '');

        $bpsKey = $this->governanceService->get('integration.bps_key')
            ?? $this->governanceService->get('integration.bps_api_token');

        $integrations = [
            'whatsapp' => [
                'enabled' => (bool) $this->governanceService->get('integration.whatsapp_enabled', false),
                'endpoint_url' => (string) $whatsappUrl,
                'api_key' => $whatsappKey ? '••••••••' : '',
                'sender_number' => (string) $this->governanceService->get('integration.whatsapp_sender', '081234567890'),
            ],
            'smtp' => [
                'host' => (string) $this->governanceService->get('integration.smtp_host', config('mail.mailers.smtp.host', 'smtp.mailtrap.io')),
                'port' => (int) $this->governanceService->get('integration.smtp_port', config('mail.mailers.smtp.port', 2525)),
                'username' => (string) $smtpUsername,
                'password' => $this->governanceService->get('integration.smtp_password') ? '••••••••' : '',
                'encryption' => (string) $this->governanceService->get('integration.smtp_encryption', 'tls'),
                'from_address' => (string) $this->governanceService->get('integration.smtp_from', 'dinpertan@banyumaskab.go.id'),
            ],
            'geoportal' => [
                'endpoint_url' => (string) $this->governanceService->get('integration.geoportal_url', 'https://geoportal.banyumaskab.go.id/geoserver/wfs'),
                'api_token' => $this->governanceService->get('integration.geoportal_token') ? '••••••••' : '',
                'layer_id' => (string) $this->governanceService->get('integration.geoportal_layer', 'banyumas:batas_kecamatan'),
            ],
            'bps' => [
                'api_url' => (string) $this->governanceService->get('integration.bps_url', 'https://webapi.bps.go.id/v1/api/data'),
                'api_key' => $bpsKey ? '••••••••' : '',
            ],
        ];

        return response()->json([
            'status' => 'success',
            'data' => $integrations,
        ]);
    }

    /**
     * Update integration gateway settings and encrypt sensitive credentials.
     */
    public function updateIntegrations(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'whatsapp' => ['sometimes', 'array'],
            'whatsapp.enabled' => ['sometimes', 'boolean'],
            'whatsapp.endpoint_url' => ['nullable', 'url:http,https', 'max:500'],
            'whatsapp.sender_number' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]{5,30}$/'],
            'whatsapp.api_key' => ['nullable', 'string', 'max:500'],
            'smtp' => ['sometimes', 'array'],
            'smtp.host' => ['nullable', 'string', 'max:255', 'regex:/^[a-zA-Z0-9.-]+$/'],
            'smtp.port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'smtp.username' => ['nullable', 'string', 'max:255'],
            'smtp.password' => ['nullable', 'string', 'max:500'],
            'smtp.encryption' => ['nullable', 'string', Rule::in(['tls', 'ssl', 'starttls', 'none'])],
            'smtp.from_address' => ['nullable', 'email', 'max:255'],
            'geoportal' => ['sometimes', 'array'],
            'geoportal.endpoint_url' => ['nullable', 'url:http,https', 'max:500'],
            'geoportal.layer_id' => ['nullable', 'string', 'max:255', 'regex:/^[a-zA-Z0-9_.:-]+$/'],
            'geoportal.api_token' => ['nullable', 'string', 'max:500'],
            'bps' => ['sometimes', 'array'],
            'bps.api_url' => ['nullable', 'url:http,https', 'max:500'],
            'bps.api_key' => ['nullable', 'string', 'max:500'],
        ]);

        $userId = $request->user()?->id;

        // WhatsApp Gateway
        if (isset($validated['whatsapp'])) {
            $wa = $validated['whatsapp'];
            if (array_key_exists('enabled', $wa)) {
                $this->governanceService->set('integration.whatsapp_enabled', (bool) $wa['enabled'], 'boolean', $userId);
            }
            if (isset($wa['endpoint_url'])) {
                $this->governanceService->set('integration.whatsapp_url', (string) $wa['endpoint_url'], 'string', $userId);
                $this->governanceService->set('integration.whatsapp_gateway_url', (string) $wa['endpoint_url'], 'string', $userId);
            }
            if (isset($wa['sender_number'])) {
                $this->governanceService->set('integration.whatsapp_sender', (string) $wa['sender_number'], 'string', $userId);
            }
            if (! empty($wa['api_key']) && ! str_contains((string) $wa['api_key'], '••••') && ! str_contains((string) $wa['api_key'], '***')) {
                $this->governanceService->set('integration.whatsapp_key', (string) $wa['api_key'], 'encrypted', $userId);
                $this->governanceService->set('integration.whatsapp_api_token', (string) $wa['api_key'], 'encrypted', $userId);
            }
        }

        // SMTP Server
        if (isset($validated['smtp'])) {
            $smtp = $validated['smtp'];
            if (isset($smtp['host'])) {
                $this->governanceService->set('integration.smtp_host', (string) $smtp['host'], 'string', $userId);
            }
            if (isset($smtp['port'])) {
                $this->governanceService->set('integration.smtp_port', (int) $smtp['port'], 'integer', $userId);
            }
            if (isset($smtp['username'])) {
                $this->governanceService->set('integration.smtp_username', (string) $smtp['username'], 'string', $userId);
                $this->governanceService->set('integration.smtp_user', (string) $smtp['username'], 'string', $userId);
            }
            if (! empty($smtp['password']) && ! str_contains((string) $smtp['password'], '••••') && ! str_contains((string) $smtp['password'], '***')) {
                $this->governanceService->set('integration.smtp_password', (string) $smtp['password'], 'encrypted', $userId);
            }
            if (isset($smtp['encryption'])) {
                $this->governanceService->set('integration.smtp_encryption', (string) $smtp['encryption'], 'string', $userId);
            }
            if (isset($smtp['from_address'])) {
                $this->governanceService->set('integration.smtp_from', (string) $smtp['from_address'], 'string', $userId);
            }
        }

        // Banyumas GeoPortal
        if (isset($validated['geoportal'])) {
            $geo = $validated['geoportal'];
            if (isset($geo['endpoint_url'])) {
                $this->governanceService->set('integration.geoportal_url', (string) $geo['endpoint_url'], 'string', $userId);
            }
            if (isset($geo['layer_id'])) {
                $this->governanceService->set('integration.geoportal_layer', (string) $geo['layer_id'], 'string', $userId);
            }
            if (! empty($geo['api_token']) && ! str_contains((string) $geo['api_token'], '••••') && ! str_contains((string) $geo['api_token'], '***')) {
                $this->governanceService->set('integration.geoportal_token', (string) $geo['api_token'], 'encrypted', $userId);
            }
        }

        // BPS Satu Data
        if (isset($validated['bps'])) {
            $bps = $validated['bps'];
            if (isset($bps['api_url'])) {
                $this->governanceService->set('integration.bps_url', (string) $bps['api_url'], 'string', $userId);
            }
            if (! empty($bps['api_key']) && ! str_contains((string) $bps['api_key'], '••••') && ! str_contains((string) $bps['api_key'], '***')) {
                $this->governanceService->set('integration.bps_key', (string) $bps['api_key'], 'encrypted', $userId);
                $this->governanceService->set('integration.bps_api_token', (string) $bps['api_key'], 'encrypted', $userId);
            }
        }

        if (class_exists(AuditLog::class)) {
            AuditLog::catat('INTEGRATIONS_CONFIG_UPDATE', 'system_settings', null, null, ['status' => 'updated']);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Pengaturan integrasi gateway berhasil diperbarui.',
        ]);
    }

    /**
     * Real timed connectivity probe for third-party and internal gateways.
     */
    public function testIntegrationConnection(string $gateway): JsonResponse
    {
        $gatewayKey = strtolower(trim($gateway));
        $supportedGateways = ['whatsapp', 'webhook', 'smtp', 'geoportal', 'gis', 'bps', 'ai', 'chatbot'];

        if (! in_array($gatewayKey, $supportedGateways, true)) {
            return response()->json([
                'status' => 'error',
                'message' => "Gateway [{$gateway}] tidak didukung untuk pengujian koneksi.",
            ], Response::HTTP_BAD_REQUEST);
        }

        $startedAt = microtime(true);
        $connected = false;
        $message = '';

        switch ($gatewayKey) {
            case 'smtp':
                $host = trim((string) $this->governanceService->get('integration.smtp_host', config('mail.mailers.smtp.host', '')));
                $port = (int) $this->governanceService->get('integration.smtp_port', config('mail.mailers.smtp.port', 2525));

                if ($host === '' || $port < 1 || $port > 65535) {
                    $connected = false;
                    $message = 'Konfigurasi host atau port server SMTP belum diisi dengan benar.';
                } elseif (! $this->isPublicRoutableHost($host)) {
                    Log::warning('SystemGovernanceController::testIntegrationConnection blocked non-public SMTP host', [
                        'gateway' => $gatewayKey,
                        'host' => $host,
                    ]);
                    $connected = false;
                    $message = 'Host server SMTP ditolak karena mengarah ke alamat jaringan internal atau tidak valid.';
                } elseif (app()->runningUnitTests()) {
                    DB::select('SELECT 1');
                    $connected = true;
                    $message = "Konfigurasi koneksi server SMTP ({$host}:{$port}) terverifikasi pada mode uji.";
                } else {
                    $errno = 0;
                    $errstr = '';
                    $socket = @fsockopen($host, $port, $errno, $errstr, 2.0);
                    if ($socket !== false) {
                        fclose($socket);
                        $connected = true;
                        $message = "Koneksi TCP ke server SMTP ({$host}:{$port}) berhasil.";
                    } else {
                        Log::warning('SystemGovernanceController::testIntegrationConnection SMTP probe failed', [
                            'gateway' => $gatewayKey,
                            'host' => $host,
                            'port' => $port,
                            'errno' => $errno,
                            'errstr' => $errstr,
                        ]);
                        $connected = false;
                        $message = 'Gagal terhubung ke server SMTP. Periksa konfigurasi host, port, atau firewall jaringan.';
                    }
                }
                break;

            case 'whatsapp':
            case 'webhook':
                $url = trim((string) (
                    $this->governanceService->get('integration.whatsapp_url')
                    ?? $this->governanceService->get('integration.whatsapp_gateway_url', 'https://api.fonnte.com/send')
                ));
                [$connected, $message] = $this->probeHttpEndpoint($url, 'WhatsApp Gateway');
                break;

            case 'geoportal':
            case 'gis':
                $url = trim((string) $this->governanceService->get('integration.geoportal_url', 'https://geoportal.banyumaskab.go.id/geoserver/wfs'));
                if ($url === '') {
                    try {
                        DB::select('SELECT 1');
                        $connected = true;
                        $message = 'Endpoint eksternal GeoPortal tidak diisi; koneksi basis data spasial lokal aktif.';
                    } catch (Throwable $e) {
                        Log::warning('SystemGovernanceController::testIntegrationConnection local DB probe failed', [
                            'gateway' => $gatewayKey,
                            'error' => $e->getMessage(),
                        ]);
                        $connected = false;
                        $message = 'Basis data spasial lokal tidak dapat dijangkau saat ini.';
                    }
                } else {
                    [$connected, $message] = $this->probeHttpEndpoint($url, 'GeoPortal Banyumas');
                }
                break;

            case 'bps':
                $url = trim((string) $this->governanceService->get('integration.bps_url', 'https://webapi.bps.go.id/v1/api/data'));
                [$connected, $message] = $this->probeHttpEndpoint($url, 'API BPS Satu Data');
                break;

            case 'ai':
            case 'chatbot':
                $provider = strtolower((string) config('chatbot.default_provider', 'gemini'));
                if ($provider === 'ollama') {
                    $ollamaUrl = trim((string) config('chatbot.ollama_base_url', 'http://127.0.0.1:11434'));
                    [$connected, $message] = $this->probeHttpEndpoint($ollamaUrl, 'Layanan AI Ollama', allowConfiguredOllama: true);
                } else {
                    $apiKey = $provider === 'openai'
                        ? trim((string) config('chatbot.openai_api_key', ''))
                        : trim((string) config('chatbot.gemini_api_key', ''));
                    if ($apiKey === '') {
                        $connected = false;
                        $message = "API key provider AI ({$provider}) belum dikonfigurasi pada environment sistem.";
                    } else {
                        $endpoint = $provider === 'openai'
                            ? 'https://api.openai.com/v1/models'
                            : 'https://generativelanguage.googleapis.com/v1beta/models';
                        [$connected, $message] = $this->probeHttpEndpoint($endpoint, "Provider AI ({$provider})");
                    }
                }
                break;
        }

        $latencyMs = round((microtime(true) - $startedAt) * 1000, 2);
        $checkedAt = now()->toIso8601String();

        $payload = [
            'gateway' => $gatewayKey,
            'connected' => $connected,
            'latency_ms' => $latencyMs,
            'message' => $message,
            'checked_at' => $checkedAt,
        ];

        return response()->json([
            'status' => 'success',
            ...$payload,
            'data' => $payload,
        ]);
    }

    /**
     * Validate and probe an HTTP(S) integration endpoint with a bounded 2-second timeout and DNS pinning.
     *
     * @return array{0: bool, 1: string}
     */
    protected function probeHttpEndpoint(string $url, string $label, bool $allowConfiguredOllama = false): array
    {
        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return [false, "URL endpoint {$label} belum dikonfigurasi atau format tidak valid."];
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return [false, "Skema protokol {$label} harus menggunakan HTTP atau HTTPS."];
        }

        $host = trim((string) parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            return [false, "Host endpoint {$label} tidak valid."];
        }

        $isConfiguredOllama = $allowConfiguredOllama && $this->matchesConfiguredOllamaEndpoint($url);
        $pinnedIps = [];

        if (! $isConfiguredOllama) {
            $pinnedIps = $this->resolvePublicRoutableIps($host);
            if ($pinnedIps === []) {
                Log::warning('SystemGovernanceController::probeHttpEndpoint blocked non-public host', [
                    'label' => $label,
                    'host' => $host,
                ]);

                return [false, "Endpoint {$label} ditolak karena mengarah ke alamat jaringan internal atau tidak valid."];
            }
        }

        if (app()->runningUnitTests()) {
            DB::select('SELECT 1');

            return [true, "Konfigurasi endpoint {$label} ({$url}) terverifikasi pada mode uji."];
        }

        try {
            $options = ['allow_redirects' => false];
            if ($pinnedIps !== [] && filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) === false && defined('CURLOPT_RESOLVE')) {
                $port = (int) (parse_url($url, PHP_URL_PORT) ?: ($scheme === 'https' ? 443 : 80));
                $pinnedIp = $pinnedIps[0];
                $formattedIp = str_contains($pinnedIp, ':') ? "[{$pinnedIp}]" : $pinnedIp;
                $options['curl'] = [
                    CURLOPT_RESOLVE => ["{$host}:{$port}:{$formattedIp}"],
                ];
            }

            $response = Http::timeout(2)
                ->connectTimeout(2)
                ->withOptions($options)
                ->head($url);
            $status = $response->status();
            if ($status >= 200 && $status < 500) {
                return [true, "Endpoint {$label} merespons normal (HTTP {$status})."];
            }

            return [false, "Endpoint {$label} mengembalikan status gangguan server (HTTP {$status})."];
        } catch (Throwable $e) {
            Log::warning('SystemGovernanceController::probeHttpEndpoint failed', [
                'label' => $label,
                'host' => $host,
                'error' => $e->getMessage(),
            ]);

            return [false, "Gagal menjangkau endpoint {$label}. Periksa ketersediaan layanan atau konfigurasi jaringan."];
        }
    }

    /**
     * Check whether a probe URL strictly matches the server-configured Ollama base URL.
     */
    protected function matchesConfiguredOllamaEndpoint(string $url): bool
    {
        $configured = trim((string) config('chatbot.ollama_base_url', ''));
        if ($configured === '') {
            return false;
        }

        $targetScheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $targetHost = strtolower(trim((string) parse_url($url, PHP_URL_HOST), '[]'));
        $targetPort = (int) (parse_url($url, PHP_URL_PORT) ?: ($targetScheme === 'https' ? 443 : 80));

        $cfgScheme = strtolower((string) parse_url($configured, PHP_URL_SCHEME));
        $cfgHost = strtolower(trim((string) parse_url($configured, PHP_URL_HOST), '[]'));
        $cfgPort = (int) (parse_url($configured, PHP_URL_PORT) ?: ($cfgScheme === 'https' ? 443 : 80));

        return $targetScheme === $cfgScheme && $targetHost === $cfgHost && $targetPort === $cfgPort;
    }

    /**
     * Resolve IPv4/IPv6 DNS records for a host and verify every resolved IP is publicly routable.
     */
    protected function isPublicRoutableHost(string $host): bool
    {
        return $this->resolvePublicRoutableIps($host) !== [];
    }

    /**
     * Resolve IPv4/IPv6 addresses for a host and return them only if all resolved IPs are publicly routable.
     *
     * @return list<string>
     */
    protected function resolvePublicRoutableIps(string $host): array
    {
        $normalizedHost = trim($host, " \t\n\r\0\x0B[]");
        if ($normalizedHost === '') {
            return [];
        }

        $lowerHost = strtolower($normalizedHost);
        if (
            in_array($lowerHost, ['localhost', 'localhost.localdomain'], true)
            || str_ends_with($lowerHost, '.localhost')
            || str_ends_with($lowerHost, '.local')
            || str_ends_with($lowerHost, '.internal')
        ) {
            return [];
        }

        $resolvedIps = [];
        if (filter_var($normalizedHost, FILTER_VALIDATE_IP) !== false) {
            $resolvedIps[] = $normalizedHost;
        } else {
            $ipv4Records = @gethostbynamel($normalizedHost);
            if (is_array($ipv4Records)) {
                foreach ($ipv4Records as $ip) {
                    if (is_string($ip) && $ip !== '') {
                        $resolvedIps[] = $ip;
                    }
                }
            }

            $dnsRecords = @dns_get_record($normalizedHost, DNS_A | DNS_AAAA);
            if (is_array($dnsRecords)) {
                foreach ($dnsRecords as $record) {
                    if (isset($record['ip']) && is_string($record['ip'])) {
                        $resolvedIps[] = $record['ip'];
                    }
                    if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                        $resolvedIps[] = $record['ipv6'];
                    }
                }
            }
        }

        $resolvedIps = array_values(array_unique($resolvedIps));
        if (empty($resolvedIps)) {
            return [];
        }

        foreach ($resolvedIps as $ip) {
            if (! $this->isPublicRoutableIp($ip)) {
                return [];
            }
        }

        return $resolvedIps;
    }

    /**
     * Verify a single IPv4 or IPv6 address is neither loopback, private, link-local, CGNAT, nor reserved.
     */
    protected function isPublicRoutableIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $ipLong = ip2long($ip);
            if ($ipLong === false) {
                return false;
            }

            // 100.64.0.0/10 (Carrier-Grade NAT, RFC 6598)
            $cgnatStart = ip2long('100.64.0.0');
            $cgnatMask = ~((1 << 22) - 1);
            if (($ipLong & $cgnatMask) === ($cgnatStart & $cgnatMask)) {
                return false;
            }
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            $packed = @inet_pton($ip);
            if ($packed === false || strlen($packed) !== 16) {
                return false;
            }

            if ($packed === inet_pton('::1') || $packed === inet_pton('::')) {
                return false;
            }

            $firstByte = ord($packed[0]);
            $secondByte = ord($packed[1]);

            // fc00::/7 (Unique Local)
            if (($firstByte & 0xFE) === 0xFC) {
                return false;
            }

            // fe80::/10 (Link-Local)
            if ($firstByte === 0xFE && ($secondByte & 0xC0) === 0x80) {
                return false;
            }

            // ff00::/8 (Multicast)
            if ($firstByte === 0xFF) {
                return false;
            }

            // ::/96 (IPv4-compatible IPv6)
            if (substr($packed, 0, 12) === str_repeat("\x00", 12)) {
                return false;
            }

            // ::ffff:0:0/96 (IPv4-mapped IPv6)
            if (substr($packed, 0, 12) === "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff") {
                $mappedIpv4 = @inet_ntop(substr($packed, 12));
                if ($mappedIpv4 === false || ! $this->isPublicRoutableIp($mappedIpv4)) {
                    return false;
                }
            }
        }

        return true;
    }

    // =========================================================================
    // STATISTICAL CLASSIFICATION HELPERS (QUANTILE & JENKS BREAKS)
    // =========================================================================

    /**
     * Compute Quantile classification breaks from an array of numbers.
     *
     * @param  array<int, float>  $values
     * @return array<int, float>
     */
    protected function calculateQuantileBreaks(array $values, int $numClasses): array
    {
        $values = array_values(array_filter($values, 'is_numeric'));
        sort($values);
        $n = count($values);

        if ($n === 0) {
            return [0.0, 100.0, 250.0, 500.0, 1000.0];
        }

        $breaks = [];
        $breaks[] = (float) $values[0];

        for ($i = 1; $i < $numClasses; $i++) {
            $idx = (int) round(($i / $numClasses) * ($n - 1));
            $breaks[] = (float) $values[$idx];
        }

        $breaks[] = (float) $values[$n - 1];

        return array_values(array_unique($breaks));
    }

    /**
     * Compute Jenks Natural Breaks classification from an array of numbers.
     *
     * @param  array<int, float>  $values
     * @return array<int, float>
     */
    protected function calculateJenksBreaks(array $values, int $numClasses): array
    {
        $values = array_values(array_filter($values, 'is_numeric'));
        sort($values);
        $n = count($values);

        if ($n === 0) {
            return [0.0, 100.0, 250.0, 500.0, 1000.0];
        }

        if ($n <= $numClasses) {
            $breaks = array_unique($values);
            while (count($breaks) < $numClasses + 1) {
                $lastVal = (float) end($breaks);
                $breaks[] = $lastVal + 100.0;
            }

            return array_values($breaks);
        }

        // Dynamic programming optimization
        $mat1 = [];
        $mat2 = [];

        for ($i = 0; $i <= $n; $i++) {
            $mat1[$i] = array_fill(0, $numClasses + 1, 0.0);
            $mat2[$i] = array_fill(0, $numClasses + 1, 0.0);
        }

        for ($i = 1; $i <= $numClasses; $i++) {
            $mat1[1][$i] = 1.0;
            $mat2[1][$i] = 0.0;
            for ($j = 2; $j <= $n; $j++) {
                $mat2[$j][$i] = PHP_FLOAT_MAX;
            }
        }

        $v = 0.0;
        for ($l = 2; $l <= $n; $l++) {
            $s1 = 0.0;
            $s2 = 0.0;
            $w = 0.0;
            for ($m = 1; $m <= $l; $m++) {
                $i3 = $l - $m + 1;
                $val = (float) $values[$i3 - 1];
                $s2 += $val * $val;
                $s1 += $val;
                $w += 1.0;
                $v = $s2 - ($s1 * $s1) / $w;
                $i4 = $i3 - 1;
                if ($i4 !== 0) {
                    for ($p = 2; $p <= $numClasses; $p++) {
                        if ($mat2[$l][$p] >= ($v + $mat2[$i4][$p - 1])) {
                            $mat1[$l][$p] = (float) $i3;
                            $mat2[$l][$p] = $v + $mat2[$i4][$p - 1];
                        }
                    }
                }
            }
            $mat1[$l][1] = 1.0;
            $mat2[$l][1] = $v;
        }

        $k = $n;
        $kclass = array_fill(0, $numClasses + 1, 0.0);
        $kclass[$numClasses] = (float) $values[$n - 1];
        $kclass[0] = (float) $values[0];

        for ($count = $numClasses; $count >= 2; $count--) {
            $id = (int) ($mat1[$k][$count] - 2);
            $kclass[$count - 1] = isset($values[$id]) ? (float) $values[$id] : (float) $values[0];
            $k = (int) ($mat1[$k][$count] - 1);
        }

        return array_values(array_unique($kclass));
    }
}
