<?php

use App\Http\Controllers\Internal\PuskeswanCsContactController;
use App\Models\FasilitasRph;
use App\Models\Kecamatan;
use App\Models\Komoditas;
use App\Models\Penyakit;
use App\Services\CarryingCapacityService;
use App\Services\DinasAnalyticsService;
use App\Services\PopulationSnapshot;
use App\Services\ZoningEngineService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public WebGIS Routes — Domain: ternak.banyumaskab.go.id
| Proteksi: Zero Data Leakage (Hanya status risiko kualitatif, tanpa data kuantitatif privat)
|--------------------------------------------------------------------------
*/

Route::middleware(['throttle:60,1'])->group(function () {
    Route::get('/zonasi', function () {
        // Ambil data snapshot zonasi risiko terkini untuk 27 kecamatan
        $kecamatanList = Kecamatan::withGeoJson('geom')->get();
        $fallbackYear = (int) date('Y');

        $latestSnapshots = DB::table(function ($query) {
            $query->select('kecamatan_id', 'status_zona', 'tahun', 'triwulan')
                ->selectRaw('DENSE_RANK() OVER (PARTITION BY kecamatan_id ORDER BY tahun DESC, triwulan DESC) as period_rank')
                ->from('zona_snapshot_kecamatan');
        }, 'sub')
            ->where('period_rank', 1)
            ->groupBy('kecamatan_id', 'tahun', 'triwulan')
            ->select(
                'kecamatan_id',
                'tahun',
                'triwulan',
                DB::raw("CASE
                WHEN MAX(CASE WHEN status_zona = 'MERAH' THEN 1 ELSE 0 END) = 1 THEN 'MERAH'
                WHEN MAX(CASE WHEN status_zona = 'KUNING' THEN 1 ELSE 0 END) = 1 THEN 'KUNING'
                ELSE 'HIJAU'
            END as status_zona")
            )
            ->get()
            ->keyBy('kecamatan_id');

        $latestMetadataYear = $latestSnapshots
            ->pluck('tahun')
            ->filter(fn ($year) => $year !== null)
            ->map(fn ($year) => (int) $year)
            ->max() ?? $fallbackYear;

        $features = $kecamatanList->map(function ($kec) use ($latestSnapshots, $fallbackYear) {
            $snapshot = $latestSnapshots->get($kec->id);
            $statusZona = $snapshot?->status_zona ?? 'HIJAU';
            $tahun = $snapshot?->tahun !== null ? (int) $snapshot->tahun : $fallbackYear;

            // Pesan biosekuriti kualitatif publik
            $pesanBiosekuriti = match ($statusZona) {
                'MERAH' => 'Zona Merah: Pembatasan ketat lalu lintas ternak. Segera lapor petugas jika ada gejala PMK/LSD.',
                'KUNING' => 'Zona Waspada: Perketat sanitasi kandang dan desinfeksi kendaraan pengangkut hewan.',
                default => 'Zona Aman: Pertahankan biosekuriti standar dan vaksinasi berkala.',
            };

            return [
                'type' => 'Feature',
                'id' => $kec->id,
                'geometry' => is_string($kec->geom) ? json_decode($kec->geom, true) : $kec->geom,
                'properties' => [
                    'kode_kecamatan' => $kec->kode_kecamatan,
                    'nama_kecamatan' => $kec->nama_kecamatan,
                    'luas_wilayah_km2' => (float) $kec->luas_wilayah_km2,
                    'status_zona' => $statusZona,
                    'tahun' => $tahun,
                    'pesan_biosekuriti' => $pesanBiosekuriti,
                ],
            ];
        });

        return response()->json([
            'type' => 'FeatureCollection',
            'metadata' => [
                'kabupaten' => 'Banyumas',
                'srs' => 'EPSG:4326',
                'tahun' => (int) $latestMetadataYear,
                'updated_at' => now()->toIso8601String(),
            ],
            'features' => $features,
        ]);
    });

    Route::get('/panduan-pmk-lsd', function () {
        $penyakit = Penyakit::all(['kode', 'nama', 'nama_latin', 'tingkat_bahaya']);

        return response()->json([
            'status' => 'success',
            'data' => $penyakit,
        ]);
    });

    Route::get('/komoditas', function () {
        return response()->json([
            'status' => 'success',
            'data' => Komoditas::aktif()->get(['id', 'kode', 'nama', 'kelompok']),
        ]);
    });

    Route::get('/rph', function () {
        $rph = FasilitasRph::withGeoJson('geom_titik')->get();

        return response()->json([
            'type' => 'FeatureCollection',
            'features' => $rph->map(function ($item) {
                return [
                    'type' => 'Feature',
                    'id' => $item->id,
                    'geometry' => is_string($item->geom_titik) ? json_decode($item->geom_titik, true) : $item->geom_titik,
                    'properties' => [
                        'kecamatan_id' => $item->kecamatan_id,
                        'nama_rph' => $item->nama_rph,
                        'tipe_fasilitas' => $item->tipe_fasilitas,
                        'alamat_lengkap' => $item->alamat_lengkap,
                        'wilayah_binaan' => $item->wilayah_binaan,
                        'hari_pasaran' => $item->hari_pasaran,
                        'jenis_pengelola' => $item->jenis_pengelola,
                        'jenis_hewan_potong' => $item->jenis_hewan_potong,
                        'status_operasional' => $item->status_operasional,
                    ],
                ];
            }),
        ]);
    });

    Route::get('/puskeswan-cs', [PuskeswanCsContactController::class, 'publicIndex']);

    Route::get('/peta-kualitatif', function (
        Request $request,
        DinasAnalyticsService $analyticsService,
        CarryingCapacityService $carryingCapacityService,
        ZoningEngineService $zoningService
    ) {
        $validated = $request->validate([
            'tahun' => ['nullable', 'integer', 'min:2020', 'max:2035'],
            'triwulan' => [
                'nullable',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }
                    if (! is_scalar($value)) {
                        $fail('The triwulan field must be between 1 and 4 or all.');

                        return;
                    }
                    $normalized = strtolower(trim((string) $value));
                    if ($normalized !== 'all' && ! in_array($normalized, ['1', '2', '3', '4'], true)) {
                        $fail('The triwulan field must be between 1 and 4 or all.');
                    }
                },
            ],
            'komoditas' => [
                'nullable',
                'string',
                'max:64',
                'regex:/^[a-zA-Z0-9_-]+$/',
                static function (string $attribute, mixed $value, Closure $fail) use ($analyticsService): void {
                    if ($value === null || $value === '' || ! is_scalar($value)) {
                        return;
                    }
                    $normalized = strtolower(str_replace('-', '_', trim((string) $value)));
                    if ($normalized === '') {
                        return;
                    }
                    if (! in_array($normalized, $analyticsService->getAllowedPublicKomoditas(), true)) {
                        $fail('The selected komoditas is invalid.');
                    }
                },
            ],
        ]);

        $filterTahun = isset($validated['tahun']) && $validated['tahun'] !== ''
            ? (int) $validated['tahun']
            : null;

        $filterTriwulan = null;
        $hasTriwulanFilter = false;
        if (isset($validated['triwulan']) && is_scalar($validated['triwulan'])) {
            $twNormalized = strtolower(trim((string) $validated['triwulan']));
            if ($twNormalized !== '') {
                $hasTriwulanFilter = true;
                $filterTriwulan = $twNormalized === 'all' ? null : (int) $twNormalized;
            }
        }

        $filterKomoditas = null;
        $hasKomoditasFilter = false;
        if (isset($validated['komoditas']) && is_scalar($validated['komoditas'])) {
            $komNormalized = strtolower(str_replace('-', '_', trim((string) $validated['komoditas'])));
            if ($komNormalized !== '') {
                $hasKomoditasFilter = true;
                $filterKomoditas = in_array($komNormalized, ['all', 'semua'], true) ? null : $komNormalized;
            }
        }

        $isDefaultRequest = $filterTahun === null && ! $hasTriwulanFilter && ! $hasKomoditasFilter;
        $cacheKey = $isDefaultRequest
            ? DinasAnalyticsService::CACHE_KEY_PUBLIC_MAP
            : DinasAnalyticsService::CACHE_KEY_PUBLIC_MAP
                .'_'.($filterTahun !== null ? (string) $filterTahun : 'all')
                .'_'.($filterTriwulan !== null ? (string) $filterTriwulan : 'all')
                .'_'.($filterKomoditas ?? 'all');

        $payload = Cache::remember($cacheKey, 300, function () use (
            $analyticsService,
            $carryingCapacityService,
            $zoningService,
            $cacheKey,
            $isDefaultRequest,
            $filterTahun,
            $filterTriwulan,
            $filterKomoditas
        ) {
            if (! $isDefaultRequest) {
                DinasAnalyticsService::rememberPublicMapCacheKey($cacheKey);
            }

            $latestTahun = DB::table('populasi_ternak')->max('tahun');

            $tahun = $filterTahun ?? ($latestTahun !== null ? (int) $latestTahun : (int) date('Y'));
            $triwulan = $filterTriwulan;

            $komoditasKodeFilter = match ($filterKomoditas) {
                'ayam_petelur' => 'AYAM_TELUR',
                'ayam_broiler' => 'AYAM_POTONG',
                null, 'besar', 'kecil', 'unggas' => null,
                default => strtoupper($filterKomoditas),
            };
            $komoditasKelompokFilter = match ($filterKomoditas) {
                'besar' => 'Ternak Besar',
                'kecil' => 'Ternak Kecil',
                'unggas' => 'Unggas',
                default => null,
            };
            $populasiMetricKey = $filterKomoditas ?? 'populasi_total';

            $kecamatanList = DB::table('kecamatan')
                ->select('id', 'kode_kecamatan', 'nama_kecamatan', 'luas_hmt_ha')
                ->orderBy('id')
                ->get();

            $kecKodeById = $kecamatanList->pluck('kode_kecamatan', 'id');

            $desaList = DB::table('desa')
                ->select('id', 'kecamatan_id', 'kode_desa', 'nama_desa')
                ->orderBy('kecamatan_id')
                ->orderBy('id')
                ->get();

            // 1. Populasi per kecamatan & per komoditas
            $snapshot = app(PopulationSnapshot::class)->build($tahun, $triwulan);
            // 2. Produksi total per kecamatan (kanonis)
            $prodKecQuery = DB::table('produksi_ternak as pt')
                ->join('desa as d', 'd.id', '=', 'pt.desa_id')
                ->join('kategori_produksi as kp', 'kp.id', '=', 'pt.kategori_produksi_id')
                ->join('komoditas as k', 'k.id', '=', 'pt.komoditas_id')
                ->where('pt.tahun', $tahun)
                ->when($triwulan !== null, fn ($q) => $q->where('pt.triwulan', $triwulan))
                ->when($komoditasKodeFilter !== null, fn ($q) => $q->where('k.kode', $komoditasKodeFilter))
                ->when($komoditasKelompokFilter !== null, fn ($q) => $q->where('k.kelompok', $komoditasKelompokFilter));
            $analyticsService->applyCanonicalProductionFilter($prodKecQuery, 'kp', 'k');
            $prodKecMap = $prodKecQuery
                ->groupBy('d.kecamatan_id')
                ->select('d.kecamatan_id', DB::raw('COALESCE(SUM(pt.jumlah_produksi), 0) as total_produksi'))
                ->get()
                ->keyBy('kecamatan_id');

            // 3. Kasus penyakit aktif per kecamatan & per desa
            $kasusKecMap = DB::table('kasus_penyakit as kp')
                ->join('desa as d', 'd.id', '=', 'kp.desa_id')
                ->where('kp.tahun', $tahun)
                ->when($triwulan !== null, fn ($q) => $q->where('kp.triwulan', $triwulan))
                ->groupBy('d.kecamatan_id')
                ->select('d.kecamatan_id', DB::raw('COALESCE(SUM(kp.kasus_aktif), 0) as kasus_aktif'))
                ->get()
                ->keyBy('kecamatan_id');

            $kasusDesaMap = DB::table('kasus_penyakit as kp')
                ->where('kp.tahun', $tahun)
                ->when($triwulan !== null, fn ($q) => $q->where('kp.triwulan', $triwulan))
                ->groupBy('kp.desa_id')
                ->select('kp.desa_id', DB::raw('COALESCE(SUM(kp.kasus_aktif), 0) as kasus_aktif'))
                ->get()
                ->keyBy('desa_id');

            $villageTotals = $snapshot['villageValues'];
            $villagePending = $snapshot['villagePending'] ?? [];
            $villageIntervals = PopulationSnapshot::intervals(array_values($villageTotals));

            // 4. Fasilitas per kecamatan
            $fasilitasKecMap = DB::table('fasilitas_rph')
                ->groupBy('kecamatan_id')
                ->select('kecamatan_id', DB::raw('COUNT(*) as total_fasilitas'))
                ->get()
                ->keyBy('kecamatan_id');

            // 5. Status zonasi EWS snapshot
            $zonaKecMap = DB::table('zona_snapshot_kecamatan')
                ->where('tahun', $tahun)
                ->when($triwulan !== null, fn ($q) => $q->where('triwulan', $triwulan))
                ->groupBy('kecamatan_id')
                ->select(
                    'kecamatan_id',
                    DB::raw("CASE
                        WHEN MAX(CASE WHEN status_zona = 'MERAH' THEN 1 ELSE 0 END) = 1 THEN 'MERAH'
                        WHEN MAX(CASE WHEN status_zona = 'KUNING' THEN 1 ELSE 0 END) = 1 THEN 'KUNING'
                        ELSE 'HIJAU'
                    END as worst_status")
                )
                ->get()
                ->keyBy('kecamatan_id');

            // 6. Carrying capacity status (Surplus / Seimbang / Defisit)
            $ccData = $carryingCapacityService->calculateKabupaten($tahun, $triwulan);
            $ccByKec = collect($ccData['by_kecamatan'] ?? [])->keyBy('kecamatan_id');

            // 7. Thematic intervals & EWS thresholds
            $allIntervals = $analyticsService->getActiveThematicIntervals();
            $intervalsByKat = [];
            foreach ($allIntervals as $item) {
                $intervalsByKat[$item['kategori']][] = $item;
            }
            foreach ($intervalsByKat as &$list) {
                usort($list, static fn (array $a, array $b): int => (int) $a['tier'] <=> (int) $b['tier']);
            }
            unset($list);

            $defaultIntervalsByKat = [];
            foreach (DinasAnalyticsService::getDefaultThematicIntervals() as $item) {
                $defaultIntervalsByKat[$item['kategori']][] = $item;
            }

            $classifyValue = static function (float $val, string $kategori) use ($intervalsByKat, $defaultIntervalsByKat): array {
                $list = $intervalsByKat[$kategori] ?? $defaultIntervalsByKat[$kategori] ?? [];
                if (empty($list)) {
                    $tier = $val <= 0 ? 1 : ($val < 500 ? 2 : ($val < 2000 ? 3 : ($val < 5000 ? 4 : 5)));
                    $label = DinasAnalyticsService::CHOROPLETH_PALETTE[$tier]['label'] ?? 'Sedang';

                    return ['tier' => $tier, 'label' => $label];
                }

                $matched = $list[0];
                $found = false;
                foreach ($list as $item) {
                    $min = (float) $item['min_value'];
                    $max = $item['max_value'] !== null ? (float) $item['max_value'] : null;
                    if ($val >= $min && ($max === null || $val <= $max)) {
                        $matched = $item;
                        $found = true;
                        break;
                    }
                }
                if (! $found) {
                    foreach ($list as $item) {
                        if ($val >= (float) $item['min_value']) {
                            $matched = $item;
                        }
                    }
                }

                return [
                    'tier' => (int) $matched['tier'],
                    'label' => (string) $matched['label'],
                ];
            };

            $ewsThresholds = $zoningService->getThresholds();
            $ambangMerahMin = $ewsThresholds['ambang_merah_min'];
            $ambangKuningMin = $ewsThresholds['ambang_kuning_min'];

            $kecamatanQualitative = $kecamatanList->map(function ($kec) use (
                $snapshot,
                $populasiMetricKey,
                $prodKecMap,
                $kasusKecMap,
                $fasilitasKecMap,
                $zonaKecMap,
                $ccByKec,
                $classifyValue,
                $ambangMerahMin,
                $ambangKuningMin
            ) {
                $kecId = (int) $kec->id;

                $prod = $prodKecMap->get($kecId);
                $kasus = $kasusKecMap->get($kecId);
                $fas = $fasilitasKecMap->get($kecId);
                $zona = $zonaKecMap->get($kecId);
                $cc = $ccByKec->get($kecId);

                $metrics = [
                    'produksi' => $classifyValue((float) ($prod->total_produksi ?? 0), 'produksi'),
                    'penyakit' => $classifyValue((float) ($kasus->kasus_aktif ?? 0), 'penyakit'),
                    'fasilitas' => $classifyValue((float) ($fas->total_fasilitas ?? 0), 'fasilitas'),
                ];

                foreach (['populasi', 'sapi_potong', 'sapi_perah', 'kambing', 'kambing_perah', 'domba', 'ayam_potong', 'ayam_telur', 'ayam_petelur', 'besar', 'kecil', 'unggas'] as $key) {
                    $metric = $key === 'populasi' ? $populasiMetricKey : $key;
                    $item = $snapshot['classes'][$kecId][$metric] ?? null;
                    $metrics[$key] = ['tier' => $item['tier'] ?? 0, 'label' => $item['label']
                        ?? (isset($snapshot['pending'][$kecId][$metric]) ? 'Menunggu verifikasi' : 'Belum ada data')];
                }

                $qualitativeTiers = [];
                $categoryTiers = [];
                foreach ($metrics as $key => $res) {
                    $qualitativeTiers[$key] = $res['tier'];
                    $categoryTiers[$key] = $res['label'];
                }

                $ccRawStatus = strtoupper((string) ($cc['status'] ?? ''));
                $carryingCapacityStatus = match ($ccRawStatus) {
                    'DEFISIT' => 'Defisit',
                    'WASPADA' => 'Seimbang',
                    'SURPLUS' => 'Surplus',
                    default => null,
                };

                $kasusAktif = (int) ($kasus->kasus_aktif ?? 0);
                $statusEws = $zona->worst_status ?? (
                    $kasusAktif >= $ambangMerahMin ? 'MERAH' : ($kasusAktif >= $ambangKuningMin ? 'KUNING' : 'HIJAU')
                );

                return [
                    'kode_kecamatan' => (string) $kec->kode_kecamatan,
                    'nama_kecamatan' => (string) $kec->nama_kecamatan,
                    'population_classes' => (object) array_map(fn ($item) => array_intersect_key($item, array_flip(['tier', 'label', 'color_hex'])), $snapshot['classes'][$kecId] ?? []),
                    'source_quarters' => (object) ($snapshot['source_quarters'][$kecId] ?? []),
                    'multi_quarter' => (object) ($snapshot['multi_quarter'][$kecId] ?? []),
                    'qualitative_tiers' => $qualitativeTiers,
                    'category_tiers' => $categoryTiers,
                    // Keep the three qualitative categories for legacy clients. Never publish raw ST or area.
                    'carrying_capacity_status' => $carryingCapacityStatus,
                    'carrying_capacity_available' => $carryingCapacityStatus !== null
                        && $kec->luas_hmt_ha !== null && ($cc['total_st'] ?? 0) > 0,
                    'status_zonasi_ews' => $statusEws,
                ];
            })->values()->all();

            $desaQualitative = $desaList->map(function ($desa) use (
                $kecKodeById,
                $villageTotals,
                $villagePending,
                $villageIntervals,
                $kasusDesaMap,
                $ambangMerahMin,
                $ambangKuningMin
            ) {
                $isPending = ! empty($villagePending[$desa->id]);
                $popVal = (! $isPending && array_key_exists($desa->id, $villageTotals))
                    ? $villageTotals[$desa->id]
                    : null;
                $tier = $popVal === null
                    ? 0
                    : (collect($villageIntervals)->first(fn ($item) => $item['max_value'] === null || $popVal <= $item['max_value'])['tier'] ?? 0);
                $heatmapWeight = $popVal === null ? 0.0 : $tier / 5;

                $kasusAktif = (int) ($kasusDesaMap->get($desa->id)->kasus_aktif ?? 0);
                $statusEws = $kasusAktif >= $ambangMerahMin ? 'MERAH' : ($kasusAktif >= $ambangKuningMin ? 'KUNING' : 'HIJAU');

                return [
                    'id' => (int) $desa->id,
                    'kode_desa' => (string) $desa->kode_desa,
                    'kecamatan_id' => (int) $desa->kecamatan_id,
                    'kode_kecamatan' => (string) ($kecKodeById->get($desa->kecamatan_id) ?? ''),
                    'nama_desa' => (string) $desa->nama_desa,
                    'status_zonasi_ews' => $statusEws,
                    'heatmap_weight' => $heatmapWeight,
                ];
            })->values()->all();

            $publicBoundsCategories = ['produksi', 'penyakit', 'fasilitas'];
            $publicThematicIntervals = array_map(static function (array $item) use ($publicBoundsCategories): array {
                $kategori = strtolower(trim((string) $item['kategori']));
                $entry = [
                    'kategori' => (string) $item['kategori'],
                    'tier' => (int) $item['tier'],
                    'label' => (string) $item['label'],
                    'color_hex' => (string) $item['color_hex'],
                    'satuan' => (string) ($item['satuan'] ?? ''),
                ];

                if (in_array($kategori, $publicBoundsCategories, true)) {
                    $entry['min_value'] = (float) $item['min_value'];
                    $entry['max_value'] = $item['max_value'] !== null ? (float) $item['max_value'] : null;
                }

                return $entry;
            }, $allIntervals);

            $hasMultiQuarter = false;
            foreach ($snapshot['multi_quarter'] ?? [] as $metricFlags) {
                foreach ($metricFlags as $flag) {
                    if ($flag === true) {
                        $hasMultiQuarter = true;
                        break 2;
                    }
                }
            }

            return [
                'status' => 'success',
                'metadata' => [
                    'kabupaten' => 'Banyumas',
                    'srs' => 'EPSG:4326',
                    'mode' => 'qualitative_only',
                    'tahun' => $tahun,
                    'triwulan' => $triwulan,
                    'komoditas' => $filterKomoditas ?? 'all',
                    'multi_quarter' => $hasMultiQuarter,
                    'available_years' => $analyticsService->getAvailableYears(),
                    'updated_at' => now()->toIso8601String(),
                ],
                'thematic_intervals' => $publicThematicIntervals,
                'ews_thresholds' => [
                    'ambang_kuning_min' => (int) $ewsThresholds['ambang_kuning_min'],
                    'ambang_kuning_maks' => (int) $ewsThresholds['ambang_kuning_maks'],
                    'ambang_merah_min' => (int) $ewsThresholds['ambang_merah_min'],
                    'jendela_hari_aktif' => (int) ($ewsThresholds['jendela_hari_aktif'] ?? 14),
                    'penyakit_kode' => (string) ($ewsThresholds['penyakit_kode'] ?? 'PMK & LSD'),
                ],
                'ews_zone_labels' => [
                    'HIJAU' => [
                        'label' => 'Zona Aman',
                        'rule' => 'Tidak ada kasus aktif terdeteksi; pertahankan biosekuriti standar.',
                    ],
                    'KUNING' => [
                        'label' => 'Zona Waspada',
                        'rule' => 'Terdapat kasus aktif terbatas dalam pemantauan; perketat sanitasi.',
                    ],
                    'MERAH' => [
                        'label' => 'Zona Bahaya',
                        'rule' => 'Kasus aktif melampaui ambang batas pengendalian; pembatasan lalu lintas ternak.',
                    ],
                ],
                'kecamatan' => $kecamatanQualitative,
                'desa' => $desaQualitative,
            ];
        });

        return response()->json($payload);
    });
});
