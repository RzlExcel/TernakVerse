<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\DinasAnalyticsService;
use App\Services\PopulationSnapshot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PopulationReviewController extends Controller
{
    public function index(Request $request, PopulationSnapshot $service): JsonResponse
    {
        $data = $request->validate([
            'tahun' => 'nullable|integer|between:2020,2035',
            'triwulan' => 'nullable|integer|between:1,4',
            'metric' => 'nullable|string|in:populasi_total,sapi_potong,sapi_perah,kambing,kambing_perah,domba,ayam_potong,ayam_broiler,ayam_telur,ayam_petelur,besar,kecil,unggas',
        ]);

        $requestedYear = isset($data['tahun']) ? (int) $data['tahun'] : null;
        $quarter = isset($data['triwulan']) ? (int) $data['triwulan'] : null;
        $metric = isset($data['metric']) ? (string) $data['metric'] : 'populasi_total';
        $resolvedYear = $requestedYear ?? (int) DB::table('populasi_ternak')->max('tahun');

        $snapshot = $service->build($requestedYear, $quarter);

        $allClassCounts = [];
        foreach ($snapshot['classes'] as $districtClasses) {
            foreach ($districtClasses as $metricKey => $classItem) {
                $tier = (int) ($classItem['tier'] ?? 0);
                $allClassCounts[$metricKey][$tier] = ($allClassCounts[$metricKey][$tier] ?? 0) + 1;
            }
        }

        $intervals = [];
        foreach ($snapshot['intervals'] as $metricKey => $items) {
            $intervals[$metricKey] = array_map(
                static function (array $item) use ($allClassCounts, $metricKey): array {
                    $tier = (int) ($item['tier'] ?? 0);
                    $item['count'] = (int) ($allClassCounts[$metricKey][$tier] ?? 0);

                    return $item;
                },
                $items,
            );
        }

        $activeIntervals = $intervals[$metric] ?? [];
        $classCounts = [];
        foreach ($activeIntervals as $item) {
            $classCounts[(int) $item['tier']] = (int) $item['count'];
        }
        $allSame = count($activeIntervals) === 1 && ($activeIntervals[0]['label'] ?? '') === 'Semua nilai sama';

        $kecamatanNames = DB::table('kecamatan')->pluck('nama_kecamatan', 'id')->all();
        $totalKecamatan = count($kecamatanNames);
        $rankedCount = 0;
        $pendingCount = 0;
        foreach (array_keys($kecamatanNames) as $kecId) {
            if (! empty($snapshot['pending'][$kecId][$metric])) {
                $pendingCount++;
            } elseif (isset($snapshot['classes'][$kecId][$metric])) {
                $rankedCount++;
            }
        }
        $noDataCount = max(0, $totalKecamatan - $rankedCount - $pendingCount);

        $findingIds = array_values(array_unique(array_filter(
            array_map(static fn (array $f): int => (int) ($f['id'] ?? 0), $snapshot['findings']),
            static fn (int $id): bool => $id > 0,
        )));

        $latestReviews = [];
        if ($findingIds !== []) {
            $reviewLogs = AuditLog::query()
                ->with('user:id,nama')
                ->where('table_name', 'population_reviews')
                ->whereIn('record_id', $findingIds)
                ->orderBy('id')
                ->get(['id', 'record_id', 'user_id', 'new_values', 'created_at']);

            foreach ($reviewLogs as $log) {
                $latestReviews[(int) $log->record_id] = $log;
            }
        }

        $findings = array_map(
            static function (array $finding) use ($kecamatanNames, $latestReviews, $resolvedYear): array {
                $findingId = (int) ($finding['id'] ?? 0);
                $kecId = (int) ($finding['kecamatan_id'] ?? 0);
                $review = $latestReviews[$findingId] ?? null;

                $sumber = ($finding['alasan'] ?? '') === 'Laporan kecamatan perlu diperiksa'
                    ? 'duplikasi_rekap'
                    : ($review !== null ? 'audit_log' : 'belum_terverifikasi');

                $reviewer = $review !== null
                    ? ($review->user?->nama ?? ($review->user_id !== null ? 'User #'.$review->user_id : null))
                    : null;

                return array_merge($finding, [
                    'kecamatan' => $kecamatanNames[$kecId] ?? null,
                    'desa' => $finding['desa'] ?? null,
                    'tahun' => (int) ($finding['tahun'] ?? $resolvedYear),
                    'triwulan' => (int) ($finding['triwulan'] ?? 0),
                    'sumber' => $sumber,
                    'impact' => (int) ($finding['jumlah'] ?? 0),
                    'reviewer' => $reviewer,
                    'reviewed_at' => $review?->created_at?->toIso8601String(),
                ]);
            },
            $snapshot['findings'],
        );

        return response()->json([
            'method' => 'equal_quantile',
            'filters' => [
                'tahun' => $resolvedYear > 0 ? $resolvedYear : null,
                'triwulan' => $quarter,
                'metric' => $metric,
            ],
            'coverage' => [
                'ranked_count' => $rankedCount,
                'pending_count' => $pendingCount,
                'no_data_count' => $noDataCount,
                'total_kecamatan' => $totalKecamatan,
            ],
            'all_same' => $allSame,
            'class_counts' => (object) $classCounts,
            'intervals' => $intervals,
            'classes' => $snapshot['classes'],
            'findings' => $findings,
        ]);
    }

    public function store(int $id, Request $request): JsonResponse
    {
        $decision = $request->validate(['status' => 'required|in:desa,rekap', 'signature' => 'required|string|size:64', 'alasan' => 'required|string|max:500']);
        $year = DB::transaction(function () use ($id, $decision) {
            $row = DB::table('populasi_ternak')->where('id', $id)->lockForUpdate()->first();
            abort_unless($row, 404);
            abort_unless(PopulationSnapshot::signature($row) === $decision['signature'], 409, 'Laporan berubah. Muat ulang hasil audit.');
            AuditLog::catat('UPDATE', 'population_reviews', $id, null, $decision);

            return (int) $row->tahun;
        });
        DinasAnalyticsService::invalidateDashboardCaches($year);

        return response()->json(['status' => 'success']);
    }
}
