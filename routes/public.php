<?php

use App\Http\Controllers\Internal\PuskeswanCsContactController;
use App\Models\FasilitasRph;
use App\Models\Kecamatan;
use App\Models\Komoditas;
use App\Models\Penyakit;
use App\Services\CarryingCapacityService;
use App\Services\DinasAnalyticsService;
use App\Services\ZoningEngineService;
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
        DinasAnalyticsService $analyticsService,
        CarryingCapacityService $carryingCapacityService,
        ZoningEngineService $zoningService
    ) {
        $payload = Cache::remember('public_peta_kualitatif_v1', 300, function () use ($analyticsService, $carryingCapacityService, $zoningService) {
            $latestPeriod = DB::table('populasi_ternak')
                ->select('tahun', 'triwulan')
                ->orderByDesc('tahun')
                ->orderByDesc('triwulan')
                ->first();

            $tahun = $latestPeriod ? (int) $latestPeriod->tahun : (int) date('Y');
            $triwulan = $latestPeriod && $latestPeriod->triwulan !== null ? (int) $latestPeriod->triwulan : null;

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
            $popKecMap = DB::table('populasi_ternak as pt')
                ->join('desa as d', 'd.id', '=', 'pt.desa_id')
                ->join('komoditas as k', 'k.id', '=', 'pt.komoditas_id')
                ->where('pt.tahun', $tahun)
                ->when($triwulan !== null, fn ($q) => $q->where('pt.triwulan', $triwulan))
                ->groupBy('d.kecamatan_id')
                ->select(
                    'd.kecamatan_id',
                    DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'SAPI_POTONG' THEN pt.jumlah_total ELSE 0 END), 0) as sapi_potong"),
                    DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'SAPI_PERAH' THEN pt.jumlah_total ELSE 0 END), 0) as sapi_perah"),
                    DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'KAMBING' THEN pt.jumlah_total ELSE 0 END), 0) as kambing"),
                    DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'KAMBING_PERAH' THEN pt.jumlah_total ELSE 0 END), 0) as kambing_perah"),
                    DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'DOMBA' THEN pt.jumlah_total ELSE 0 END), 0) as domba"),
                    DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'AYAM_POTONG' THEN pt.jumlah_total ELSE 0 END), 0) as ayam_potong"),
                    DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'AYAM_TELUR' THEN pt.jumlah_total ELSE 0 END), 0) as ayam_telur"),
                    DB::raw('COALESCE(SUM(pt.jumlah_total), 0) as total')
                )
                ->get()
                ->keyBy('kecamatan_id');

            // 2. Produksi total per kecamatan (kanonis)
            $prodKecQuery = DB::table('produksi_ternak as pt')
                ->join('desa as d', 'd.id', '=', 'pt.desa_id')
                ->join('kategori_produksi as kp', 'kp.id', '=', 'pt.kategori_produksi_id')
                ->join('komoditas as k', 'k.id', '=', 'pt.komoditas_id')
                ->where('pt.tahun', $tahun)
                ->when($triwulan !== null, fn ($q) => $q->where('pt.triwulan', $triwulan));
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

            $popDesaMap = DB::table('populasi_ternak as pt')
                ->where('pt.tahun', $tahun)
                ->when($triwulan !== null, fn ($q) => $q->where('pt.triwulan', $triwulan))
                ->groupBy('pt.desa_id')
                ->select('pt.desa_id', DB::raw('COALESCE(SUM(pt.jumlah_total), 0) as total_pop'))
                ->get()
                ->keyBy('desa_id');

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
                $popKecMap,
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
                $pop = $popKecMap->get($kecId);
                $prod = $prodKecMap->get($kecId);
                $kasus = $kasusKecMap->get($kecId);
                $fas = $fasilitasKecMap->get($kecId);
                $zona = $zonaKecMap->get($kecId);
                $cc = $ccByKec->get($kecId);

                $sapiPotongVal = (float) ($pop->sapi_potong ?? 0);
                $sapiPerahVal = (float) ($pop->sapi_perah ?? 0);
                $kambingVal = (float) ($pop->kambing ?? 0);
                $kambingPerahVal = (float) ($pop->kambing_perah ?? 0);
                $dombaVal = (float) ($pop->domba ?? 0);
                $ayamPotongVal = (float) ($pop->ayam_potong ?? 0);
                $ayamTelurVal = (float) ($pop->ayam_telur ?? 0);

                $metrics = [
                    'populasi' => $classifyValue((float) ($pop->total ?? 0), 'populasi'),
                    'sapi_potong' => $classifyValue($sapiPotongVal, 'populasi'),
                    'sapi_perah' => $classifyValue($sapiPerahVal, 'populasi'),
                    'kambing' => $classifyValue($kambingVal, 'populasi'),
                    'kambing_perah' => $classifyValue($kambingPerahVal, 'populasi'),
                    'domba' => $classifyValue($dombaVal, 'populasi'),
                    'ayam_potong' => $classifyValue($ayamPotongVal, 'populasi'),
                    'ayam_telur' => $classifyValue($ayamTelurVal, 'populasi'),
                    'ayam_petelur' => $classifyValue($ayamTelurVal, 'populasi'),
                    'besar' => $classifyValue($sapiPotongVal + $sapiPerahVal, 'populasi'),
                    'kecil' => $classifyValue($kambingVal + $kambingPerahVal + $dombaVal, 'populasi'),
                    'unggas' => $classifyValue($ayamPotongVal + $ayamTelurVal, 'populasi'),
                    'produksi' => $classifyValue((float) ($prod->total_produksi ?? 0), 'produksi'),
                    'penyakit' => $classifyValue((float) ($kasus->kasus_aktif ?? 0), 'penyakit'),
                    'fasilitas' => $classifyValue((float) ($fas->total_fasilitas ?? 0), 'fasilitas'),
                ];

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
                $popDesaMap,
                $kasusDesaMap,
                $classifyValue,
                $ambangMerahMin,
                $ambangKuningMin
            ) {
                $popVal = (float) ($popDesaMap->get($desa->id)->total_pop ?? 0);
                $tierInfo = $classifyValue($popVal, 'populasi');
                $heatmapWeight = round(max(1, min(5, $tierInfo['tier'])) / 5, 2);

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

            $publicThematicIntervals = array_map(static fn (array $item): array => [
                'kategori' => (string) $item['kategori'],
                'tier' => (int) $item['tier'],
                'label' => (string) $item['label'],
                'min_value' => (float) $item['min_value'],
                'max_value' => $item['max_value'] !== null ? (float) $item['max_value'] : null,
                'color_hex' => (string) $item['color_hex'],
                'satuan' => (string) ($item['satuan'] ?? ''),
            ], $allIntervals);

            return [
                'status' => 'success',
                'metadata' => [
                    'kabupaten' => 'Banyumas',
                    'srs' => 'EPSG:4326',
                    'mode' => 'qualitative_only',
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
