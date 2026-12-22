<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\CarryingCapacityService;
use App\Services\DinasAnalyticsService;
use App\Services\PermissionService;
use App\Services\PopulationSnapshot;
use App\Services\ZoningEngineService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class DinasDashboardController extends Controller
{
    public function __construct(
        protected DinasAnalyticsService $analyticsService,
        protected ZoningEngineService $zoningService,
        protected CarryingCapacityService $carryingCapacityService
    ) {}

    /**
     * Halaman Dashboard Utama Dinas Peternakan (Inertia v2 + Vue 3).
     * Menyajikan Handshake Props untuk Vue-Leaflet Choropleth dan Vue-ECharts.
     */
    public function index(Request $request): Response
    {
        $tahun = (int) date('Y');
        $triwulan = null;
        $komoditasKode = 'SAPI_POTONG';

        try {
            $rawTahun = $request->query('tahun', $tahun);
            if (is_scalar($rawTahun) && is_numeric($rawTahun)) {
                $tahun = max(2020, min(2100, (int) $rawTahun));
            }

            $rawTriwulan = $request->query('triwulan');
            if (is_scalar($rawTriwulan)) {
                $trimmedTriwulan = strtoupper(trim((string) $rawTriwulan));
                if (preg_match('/^[1-4]$/', $trimmedTriwulan) === 1) {
                    $triwulan = (int) $trimmedTriwulan;
                }
            }

            $rawKomoditas = $request->query('komoditas', 'SAPI_POTONG');
            if (is_scalar($rawKomoditas)) {
                $normalizedKomoditas = strtoupper(trim((string) $rawKomoditas));
                $komoditasKode = strlen($normalizedKomoditas) <= 64 && preg_match('/^[A-Z0-9_]{1,64}$/', $normalizedKomoditas) === 1
                    ? $normalizedKomoditas
                    : 'ALL';
            } else {
                $komoditasKode = 'ALL';
            }

            // Ambil snapshot populasi terbaru untuk mendeteksi data sekaligus menentukan fallback periode dalam 1 kueri
            $latestPopulasi = DB::table('populasi_ternak')
                ->select('tahun', 'triwulan')
                ->orderByDesc('tahun')
                ->orderByDesc('triwulan')
                ->first();

            $hasPopulasiRecords = $latestPopulasi !== null;
            $hasKecamatanRecords = $hasPopulasiRecords || DB::table('kecamatan')->exists();

            if (! $hasPopulasiRecords && ! $hasKecamatanRecords) {
                return Inertia::render('Dinas/Dashboard', $this->redactPayloadForUser(
                    $this->getFallbackPayload($tahun, $triwulan, $komoditasKode),
                    $request
                ));
            }

            // Jika tahun berjalan tidak diminta secara eksplisit dan tidak ada di data, beralih ke periode terbaru
            if (! $request->has('tahun') && $hasPopulasiRecords && (int) $latestPopulasi->tahun !== $tahun) {
                $yearExists = ((int) $latestPopulasi->tahun > $tahun)
                    ? DB::table('populasi_ternak')->where('tahun', $tahun)->exists()
                    : false;

                if (! $yearExists) {
                    $tahun = (int) $latestPopulasi->tahun;
                }
            }

            $isAllCommodities = in_array(strtoupper((string) $komoditasKode), ['SEMUA', 'ALL', ''], true);
            $cacheKomoditasKey = $isAllCommodities ? 'all' : strtoupper((string) $komoditasKode);

            $cacheKey = "dinas_dashboard_payload_v2_{$tahun}_".($triwulan ?? 'all')."_{$cacheKomoditasKey}";
            $dashboardData = Cache::remember($cacheKey, 300, function () use ($tahun, $triwulan, $komoditasKode, $isAllCommodities, $hasKecamatanRecords) {
                // Hitung live carrying capacity Kabupaten Banyumas & 27 kecamatan
                $carryingCapacity = $this->carryingCapacityService->calculateKabupaten($tahun, $triwulan);

                // 1. KPI CARDS DATA (LIVE DATABASE QUERIES)
                $summary = $this->analyticsService->getSummaryMetrics($tahun, $triwulan);
                $kpi = $summary['kpi'] ?? [];

                // Rincian spesifik produksi per kategori (Daging, Susu, Telur)
                $prodTotalsQuery = DB::table('produksi_ternak as pt')
                    ->join('kategori_produksi as kp', 'kp.id', '=', 'pt.kategori_produksi_id')
                    ->join('komoditas as k', 'k.id', '=', 'pt.komoditas_id')
                    ->where('pt.tahun', $tahun)
                    ->when($triwulan !== null, fn ($q) => $q->where('pt.triwulan', $triwulan));

                $this->analyticsService->applyCanonicalProductionFilter($prodTotalsQuery, 'kp', 'k');

                if (! $isAllCommodities) {
                    $prodTotalsQuery->where('k.kode', $komoditasKode);
                }

                $prodTotals = $prodTotalsQuery->select(
                    $this->analyticsService->canonicalProductionSumExpressions('pt', 'kp', 'k')
                )->first();

                $snapshot = app(PopulationSnapshot::class)->build($tahun, $triwulan);
                $metric = $isAllCommodities ? 'populasi_total' : strtolower($komoditasKode);
                $numbers = collect($snapshot['values'])->pluck($metric)->filter(fn ($value) => $value !== null);
                $totalPopulasiLive = $numbers->isEmpty() ? null : $numbers->sum();

                $totalKasusAktifLive = (int) DB::table('kasus_penyakit')
                    ->where('tahun', $tahun)
                    ->when($triwulan !== null, fn ($q) => $q->where('triwulan', $triwulan))
                    ->sum('kasus_aktif');

                $totalRphAktifLive = (int) DB::table('fasilitas_rph')
                    ->where('tipe_fasilitas', 'RPH')
                    ->where('status_operasional', 'Aktif')
                    ->count();

                $kpiCards = [
                    'total_populasi_ternak' => $totalPopulasiLive,
                    'populasi_sementara' => collect($snapshot['pending'])->contains(fn ($flags) => isset($flags[$metric])),
                    'total_produksi_daging_kg' => round((float) ($prodTotals->total_daging ?? 0), 2),
                    'total_produksi_susu_liter' => round((float) ($prodTotals->total_susu ?? 0), 2),
                    'total_produksi_telur_butir' => round((float) ($prodTotals->total_telur ?? 0), 2),
                    'total_kasus_aktif' => $totalKasusAktifLive,
                    'total_rph_aktif' => $totalRphAktifLive,
                    'carrying_capacity' => $carryingCapacity,
                    'daya_dukung_pakan' => $carryingCapacity,
                ];

                // 2. CHART DATA (VUE-ECHARTS FORMAT)
                // a. Bar Chart: Ranking 27 Kecamatan berdasarkan populasi komoditas terpilih
                $names = DB::table('kecamatan')->pluck('nama_kecamatan', 'id');
                $rankedCollection = collect($snapshot['classes'])->filter(fn ($items) => isset($items[$metric]))
                    ->map(fn ($items, $id) => ['nama_kecamatan' => $names[$id], 'total' => $snapshot['values'][$id][$metric]])
                    ->sortByDesc('total')->values();

                $chartRanking = [
                    'categories' => $rankedCollection->pluck('nama_kecamatan')->toArray(),
                    'series' => [
                        [
                            'name' => $isAllCommodities ? 'Populasi Seluruh Komoditas' : 'Populasi '.str_replace('_', ' ', $komoditasKode),
                            'data' => $rankedCollection->pluck('total')->map(fn ($v) => (int) $v)->toArray(),
                        ],
                    ],
                ];

                // b. Donut Chart: Proporsi Seluruh Komoditas Ternak (termasuk KAMBING_PERAH)
                $proporsiData = DB::table('populasi_ternak as p')->whereIntegerInRaw('p.id', $snapshot['ids'])
                    ->join('komoditas as k', 'k.id', '=', 'p.komoditas_id')
                    ->where('p.tahun', $tahun)
                    ->when($triwulan !== null, fn ($q) => $q->where('p.triwulan', $triwulan))
                    ->groupBy('k.nama', 'k.kode')
                    ->select('k.nama as name', 'k.kode', DB::raw('SUM(p.jumlah_total) as value'))
                    ->orderByDesc('value')
                    ->get()
                    ->map(fn ($item) => [
                        'name' => $item->name,
                        'kode' => $item->kode,
                        'value' => (int) $item->value,
                    ])
                    ->toArray();

                // c. Line Chart: Tren Triwulanan Kasus Penyakit (PMK & LSD)
                $trends = $this->analyticsService->getDiseaseTrends($tahun);
                $pmkData = array_map(fn ($item) => $item['aktif'] ?? 0, $trends['series']['PMK'] ?? []);
                $lsdData = array_map(fn ($item) => $item['aktif'] ?? 0, $trends['series']['LSD'] ?? []);

                $chartTren = [
                    'categories' => $trends['categories'] ?? ['TW 1', 'TW 2', 'TW 3', 'TW 4'],
                    'series' => [
                        [
                            'name' => 'Wabah PMK (Kasus Aktif)',
                            'kode' => 'PMK',
                            'data' => $pmkData,
                            'color' => '#F43F5E',
                        ],
                        [
                            'name' => 'Wabah LSD (Kasus Aktif)',
                            'kode' => 'LSD',
                            'data' => $lsdData,
                            'color' => '#F59E0B',
                        ],
                    ],
                ];

                // d. Komparasi Produksi (Susu & Daging) dari Database, termasuk KAMBING_PERAH
                $prodRows = DB::table('produksi_ternak as pt')
                    ->join('kategori_produksi as kp', 'kp.id', '=', 'pt.kategori_produksi_id')
                    ->join('komoditas as k', 'k.id', '=', 'pt.komoditas_id')
                    ->where('pt.tahun', $tahun)
                    ->when($triwulan !== null, fn ($q) => $q->where('pt.triwulan', $triwulan))
                    ->groupBy('kp.nama', 'k.nama', 'k.kode')
                    ->select(
                        'kp.nama as kategori',
                        'k.nama as komoditas_nama',
                        'k.kode as komoditas_kode',
                        DB::raw('SUM(pt.jumlah_produksi) as total_produksi')
                    )
                    ->get();

                if ($prodRows->isNotEmpty()) {
                    $chartKomparasi = [
                        'susu' => $prodRows->filter(fn ($r) => strtolower($r->kategori) === 'susu' && in_array(strtoupper($r->komoditas_kode), ['SAPI_PERAH', 'KAMBING', 'DOMBA', 'KAMBING_PERAH'], true))
                            ->map(fn ($r) => [
                                'name' => $r->komoditas_nama,
                                'value' => round((float) $r->total_produksi, 2),
                                'kode' => $r->komoditas_kode,
                            ])->values()->toArray(),
                        'daging' => $prodRows->filter(fn ($r) => strtolower($r->kategori) === 'daging')
                            ->map(fn ($r) => [
                                'name' => $r->komoditas_nama,
                                'value' => round((float) $r->total_produksi, 2),
                                'kode' => $r->komoditas_kode,
                            ])->values()->toArray(),
                    ];
                } else {
                    $breakdown = $this->analyticsService->getProductionBreakdown($tahun, $triwulan);
                    $chartKomparasi = [
                        'susu' => array_map(fn ($item) => [
                            'name' => $item['nama'],
                            'value' => $item['jumlah'],
                            'kode' => $item['kode'],
                        ], $breakdown['Susu']['items'] ?? []),
                        'daging' => array_map(fn ($item) => [
                            'name' => $item['nama'],
                            'value' => $item['jumlah'],
                            'kode' => $item['kode'],
                        ], $breakdown['Daging']['items'] ?? []),
                    ];
                }

                // 3. GEO CHOROPLETH KABUPATEN (27 KECAMATAN DENGAN PALET TOKEN DESIGN_RULE.MD)
                // Ambil kuantil choropleth 5 tier
                $choroLookup = collect($snapshot['values'])->map(function ($values, $id) use ($snapshot, $metric) {
                    $class = $snapshot['classes'][$id][$metric] ?? [];
                    $isPending = ! empty($snapshot['pending'][$id][$metric]);
                    $label = $class['label'] ?? ($isPending ? 'Menunggu verifikasi' : 'Belum ada data');

                    return [
                        'nilai' => $values[$metric] ?? null,
                        'color_hex' => $class['color_hex'] ?? '#777777',
                        'class_tier' => $class['tier'] ?? 0,
                        'label' => $label,
                    ];
                });

                // Agregat produksi per kecamatan
                $prodPerKecQuery = DB::table('produksi_ternak as pt')
                    ->join('desa as d', 'd.id', '=', 'pt.desa_id')
                    ->join('kategori_produksi as kp', 'kp.id', '=', 'pt.kategori_produksi_id')
                    ->join('komoditas as k', 'k.id', '=', 'pt.komoditas_id')
                    ->where('pt.tahun', $tahun)
                    ->when($triwulan !== null, fn ($q) => $q->where('pt.triwulan', $triwulan));

                $this->analyticsService->applyCanonicalProductionFilter($prodPerKecQuery, 'kp', 'k');

                if (! $isAllCommodities) {
                    $prodPerKecQuery->where('k.kode', $komoditasKode);
                }

                $prodPerKec = $prodPerKecQuery
                    ->groupBy('d.kecamatan_id')
                    ->select(array_merge(
                        ['d.kecamatan_id'],
                        $this->analyticsService->canonicalProductionSumExpressions('pt', 'kp', 'k')
                    ))
                    ->get()
                    ->keyBy('kecamatan_id');

                // Status zonasi EWS
                $zonaMap = DB::table('zona_snapshot_kecamatan')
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

                // Ambil ringkasan 27 kecamatan tanpa poligon GeoJSON berat (menghindari OOM 128MB)
                $kecamatans = collect();
                try {
                    $kecamatans = DB::table('v_kugi_administrasi_ar_peternakan as p')
                        ->select(
                            'p.objectid', 'p.wadmkc', 'p.kdcpum',
                            'p.pop_sapipotong', 'p.pop_sapiperah', 'p.pop_kambing', 'p.pop_domba',
                            'p.pop_ayampotong', 'p.pop_ayamtelur', 'p.pop_total'
                        )
                        ->orderBy('p.objectid')
                        ->get();
                } catch (\Throwable) {
                    $kecamatans = collect();
                }

                if ($kecamatans->isEmpty() && $hasKecamatanRecords) {
                    try {
                        $kecamatans = DB::table('kecamatan')
                            ->select(
                                'id as objectid',
                                'nama_kecamatan as wadmkc',
                                'kode_kecamatan as kdcpum'
                            )
                            ->orderBy('id')
                            ->get();
                    } catch (\Throwable) {
                        $kecamatans = collect();
                    }
                }

                // Jangan tampilkan KPI atau peta tanpa data kecamatan.
                if ($kecamatans->isEmpty()) {
                    $fallback = $this->getFallbackPayload($tahun, $triwulan, $komoditasKode);

                    return [
                        'dataUnavailable' => true,
                        'kpiCards' => $fallback['kpiCards'],
                        'chartData' => $fallback['chartData'],
                        'geoChoropleth' => $fallback['geoChoropleth'],
                        'population_intervals' => [],
                        'population_source_quarters' => [],
                        'population_multi_quarter' => [],
                    ];
                }

                $ccByKecamatan = collect($carryingCapacity['by_kecamatan'] ?? [])->keyBy('kecamatan_id');

                $geoChoropleth = $kecamatans->map(function ($row) use ($choroLookup, $prodPerKec, $zonaMap, $ccByKecamatan, $snapshot, $metric) {
                    $kecId = $row->objectid;
                    $choroInfo = $choroLookup->get($kecId);
                    $prod = $prodPerKec->get($kecId);
                    $zona = $zonaMap->get($kecId);
                    $ccKec = $ccByKecamatan->get($kecId);

                    $popVal = $choroInfo['nilai'] ?? null;
                    $isPending = ! empty($snapshot['pending'][$kecId][$metric]);
                    $label = $choroInfo['label'] ?? ($isPending ? 'Menunggu verifikasi' : 'Belum ada data');
                    $sourceQuarters = $snapshot['source_quarters'][$kecId][$metric] ?? [];
                    $multiQuarter = (bool) ($snapshot['multi_quarter'][$kecId][$metric] ?? false);

                    return [
                        'objectid' => (int) $kecId,
                        'kode_kecamatan' => (string) ($row->kdcpum ?? ''),
                        'nama_kecamatan' => $row->wadmkc ?? '',
                        'total_populasi' => $popVal,
                        'produksi_daging_kg' => round((float) ($prod->total_daging ?? 0), 2),
                        'produksi_susu_liter' => round((float) ($prod->total_susu ?? 0), 2),
                        'produksi_telur_butir' => round((float) ($prod->total_telur ?? 0), 2),
                        'status_zonasi_ews' => $zona->worst_status ?? 'HIJAU',
                        'color_hex' => $choroInfo['color_hex'] ?? '#777777',
                        'class_tier' => $choroInfo['class_tier'] ?? 0,
                        'label' => $label,
                        'population_source_quarters' => $sourceQuarters,
                        'multi_quarter' => $multiQuarter,
                        'carrying_capacity' => $ccKec,
                        'indeks_daya_dukung' => $ccKec['indeks'] ?? null,
                        'status_daya_dukung' => $ccKec['status'] ?? null,
                        'geometry' => null,
                    ];
                })->toArray();

                return [
                    'kpiCards' => $kpiCards,
                    'chartData' => [
                        'ranking_kecamatan' => $chartRanking,
                        'proporsi_komoditas' => $proporsiData,
                        'tren_penyakit' => $chartTren,
                        'komparasi_produksi' => $chartKomparasi,
                    ],
                    'geoChoropleth' => $geoChoropleth,
                    'population_intervals' => $snapshot['intervals'],
                    'population_source_quarters' => $snapshot['source_quarters'],
                    'population_multi_quarter' => $snapshot['multi_quarter'],
                ];
            });

            // 4. INERTIA v2 DEFERRED SPATIAL DATA (331 TITIK BALAI DESA)
            $balaiDesaDeferred = Inertia::defer(function () {
                return Cache::remember('dinas_balai_desa_geojson', 3600, function () {
                    try {
                        $balaiGeomSelect = $this->getSpatialSelect('desa', 'titik_balai_desa', 'geojson', 'd');
                        $desaList = DB::table('desa as d')
                            ->join('kecamatan as k', 'k.id', '=', 'd.kecamatan_id')
                            ->select(
                                'd.id', 'd.nama_desa', 'd.kode_desa', 'd.jenis',
                                'k.nama_kecamatan',
                                DB::raw($balaiGeomSelect)
                            )
                            ->get();

                        return [
                            'type' => 'FeatureCollection',
                            'features' => $desaList->map(fn ($d) => [
                                'type' => 'Feature',
                                'id' => $d->id,
                                'geometry' => is_string($d->geojson ?? null) ? json_decode($d->geojson, true) : ($d->geojson ?? null),
                                'properties' => [
                                    'id' => $d->id,
                                    'nama_desa' => $d->nama_desa,
                                    'kode_desa' => $d->kode_desa,
                                    'jenis' => $d->jenis,
                                    'kecamatan' => $d->nama_kecamatan,
                                ],
                            ])->toArray(),
                        ];
                    } catch (\Throwable) {
                        return [
                            'type' => 'FeatureCollection',
                            'features' => [],
                        ];
                    }
                });
            });

            $availableYears = $this->analyticsService->getAvailableYears();

            $payload = $this->redactPayloadForUser([
                'filterState' => [
                    'tahun' => $tahun,
                    'triwulan' => $triwulan,
                    'komoditas' => $komoditasKode,
                ],
                'availableYears' => $availableYears,
                'dataUnavailable' => $dashboardData['dataUnavailable'] ?? false,
                'kpiCards' => $dashboardData['kpiCards'],
                'chartData' => $dashboardData['chartData'],
                'geoChoropleth' => $dashboardData['geoChoropleth'],
                'population_intervals' => $dashboardData['population_intervals'] ?? [],
                'population_source_quarters' => $dashboardData['population_source_quarters'] ?? [],
                'population_multi_quarter' => $dashboardData['population_multi_quarter'] ?? [],
                'balaiDesaPoints' => $balaiDesaDeferred,
            ], $request);

            return Inertia::render('Dinas/Dashboard', $payload);
        } catch (\Throwable $e) {
            Log::warning('DinasDashboardController offline fallback engaged: '.$e->getMessage());

            return Inertia::render('Dinas/Dashboard', $this->redactPayloadForUser(
                $this->getFallbackPayload($tahun, $triwulan, $komoditasKode),
                $request
            ));
        }
    }

    /**
     * Data fallback tingkat tinggi yang tangguh saat PostgreSQL offline atau belum termigrasi.
     *
     * @return array<string, mixed>
     */
    protected function getFallbackPayload(int $tahun, ?int $triwulan, string $komoditasKode): array
    {
        $availableYears = [$tahun];
        try {
            $years = $this->analyticsService->getAvailableYears();
            if ($years !== []) {
                $availableYears = $years;
            }
        } catch (\Throwable) {
            $currentYear = (int) date('Y');
            $availableYears = array_values(array_unique([$currentYear, $tahun]));
            rsort($availableYears, SORT_NUMERIC);
        }

        return [
            'filterState' => [
                'tahun' => $tahun,
                'triwulan' => $triwulan,
                'komoditas' => $komoditasKode,
            ],
            'availableYears' => $availableYears,
            'dataUnavailable' => true,
            'kpiCards' => [
                'total_populasi_ternak' => null,
                'total_produksi_daging_kg' => null,
                'total_produksi_susu_liter' => null,
                'total_produksi_telur_butir' => null,
                'total_kasus_aktif' => null,
                'total_rph_aktif' => null,
                'carrying_capacity' => null,
                'daya_dukung_pakan' => null,
            ],
            'chartData' => [
                'ranking_kecamatan' => ['categories' => [], 'series' => []],
                'proporsi_komoditas' => [],
                'tren_penyakit' => ['categories' => [], 'series' => []],
                'komparasi_produksi' => ['susu' => [], 'daging' => []],
            ],
            'geoChoropleth' => [],
            'population_intervals' => [],
            'population_source_quarters' => [],
            'population_multi_quarter' => [],
            'balaiDesaPoints' => [
                'type' => 'FeatureCollection',
                'features' => [],
            ],
        ];
    }

    /**
     * Menghasilkan ekspresi SQL SELECT spasial yang aman untuk PostgreSQL (PostGIS / JSONB) dan SQLite.
     */
    protected function getSpatialSelect(string $table, string $column, string $alias = 'geojson', ?string $tableAlias = null): string
    {
        $target = $tableAlias ? "{$tableAlias}.{$column}" : $column;

        if (DB::getDriverName() === 'pgsql') {
            static $hasPostgisGeometry = [];
            $key = "{$table}.{$column}";
            if (! array_key_exists($key, $hasPostgisGeometry)) {
                try {
                    $hasPostgisExt = ! empty(DB::select("SELECT 1 FROM pg_extension WHERE extname = 'postgis'"));
                    if ($hasPostgisExt) {
                        $colType = DB::selectOne(
                            'SELECT udt_name FROM information_schema.columns WHERE table_name = ? AND column_name = ?',
                            [$table, $column]
                        )?->udt_name;
                        $hasPostgisGeometry[$key] = ($colType === 'geometry');
                    } else {
                        $hasPostgisGeometry[$key] = false;
                    }
                } catch (\Throwable) {
                    $hasPostgisGeometry[$key] = false;
                }
            }

            if ($hasPostgisGeometry[$key]) {
                return "ST_AsGeoJSON({$target}) as {$alias}";
            }

            return "{$target}::text as {$alias}";
        }

        return "{$target} as {$alias}";
    }

    /**
     * Memecahkan identitas pengguna / peran aktif untuk pemeriksaan RBAC dinamis.
     */
    protected function resolvePermissionPrincipal(Request $request): ?User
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

        if ($user instanceof User && (bool) $user->aktif === true) {
            return $user;
        }

        return null;
    }

    /**
     * Meredaksi metrik domain pada props Inertia apabila izin RBAC terkait telah dicabut.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function redactPayloadForUser(array $payload, Request $request): array
    {
        $principal = $this->resolvePermissionPrincipal($request);
        $permissionService = app(PermissionService::class);

        $canPop = $principal !== null && $permissionService->hasPermission($principal, 'population.view');
        $canProd = $principal !== null && $permissionService->hasPermission($principal, 'production.view');
        $canDisease = $principal !== null && $permissionService->hasPermission($principal, 'disease.view');
        $canEws = $principal !== null && $permissionService->hasPermission($principal, 'ews.view');
        $canAnalytics = $principal !== null && $permissionService->hasPermission($principal, 'dashboard.analytics');

        if ($canPop && $canProd && $canDisease && $canEws && $canAnalytics) {
            return $payload;
        }

        if (! $canPop) {
            $payload['population_intervals'] = [];
            $payload['population_source_quarters'] = [];
            $payload['population_multi_quarter'] = [];
        }

        if (isset($payload['kpiCards']) && is_array($payload['kpiCards'])) {
            if (! $canPop) {
                $payload['kpiCards']['total_populasi_ternak'] = null;
                $payload['kpiCards']['populasi_sementara'] = false;
                $payload['kpiCards']['carrying_capacity'] = null;
                $payload['kpiCards']['daya_dukung_pakan'] = null;
            }
            if (! $canProd) {
                $payload['kpiCards']['total_produksi_daging_kg'] = null;
                $payload['kpiCards']['total_produksi_susu_liter'] = null;
                $payload['kpiCards']['total_produksi_telur_butir'] = null;
            }
            if (! $canDisease) {
                $payload['kpiCards']['total_kasus_aktif'] = null;
            }
        }

        if (isset($payload['chartData']) && is_array($payload['chartData'])) {
            if (! $canAnalytics) {
                $payload['chartData'] = [
                    'ranking_kecamatan' => ['categories' => [], 'series' => []],
                    'proporsi_komoditas' => [],
                    'tren_penyakit' => ['categories' => [], 'series' => []],
                    'komparasi_produksi' => ['susu' => [], 'daging' => []],
                ];
            } else {
                if (! $canPop) {
                    $payload['chartData']['ranking_kecamatan'] = ['categories' => [], 'series' => []];
                    $payload['chartData']['proporsi_komoditas'] = [];
                }
                if (! $canDisease) {
                    $payload['chartData']['tren_penyakit'] = ['categories' => [], 'series' => []];
                }
                if (! $canProd) {
                    $payload['chartData']['komparasi_produksi'] = ['susu' => [], 'daging' => []];
                }
            }
        }

        if (isset($payload['geoChoropleth']) && is_array($payload['geoChoropleth'])) {
            $payload['geoChoropleth'] = array_map(
                static function (array $row) use ($canPop, $canProd, $canEws): array {
                    if (! $canPop) {
                        $row['total_populasi'] = null;
                        $row['color_hex'] = null;
                        $row['class_tier'] = null;
                        $row['label'] = null;
                        $row['population_source_quarters'] = [];
                        $row['multi_quarter'] = false;
                        $row['carrying_capacity'] = null;
                        $row['indeks_daya_dukung'] = null;
                        $row['status_daya_dukung'] = null;
                    }
                    if (! $canProd) {
                        $row['produksi_daging_kg'] = null;
                        $row['produksi_susu_liter'] = null;
                        $row['produksi_telur_butir'] = null;
                    }
                    if (! $canEws) {
                        $row['status_zonasi_ews'] = null;
                    }

                    return $row;
                },
                $payload['geoChoropleth']
            );
        }

        return $payload;
    }
}
