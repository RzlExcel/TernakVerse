<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\Desa;
use App\Models\FasilitasRph;
use App\Models\Kecamatan;
use App\Models\User;
use App\Services\CarryingCapacityService;
use App\Services\DinasAnalyticsService;
use App\Services\PermissionService;
use App\Services\PopulationSnapshot;
use App\Services\ReportBuilderService;
use App\Services\ZoningEngineService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DinasDashboardController extends Controller
{
    protected DinasAnalyticsService $analyticsService;

    protected ReportBuilderService $reportBuilder;

    protected ZoningEngineService $zoningService;

    public function __construct(
        DinasAnalyticsService $analyticsService,
        ReportBuilderService $reportBuilder,
        ?ZoningEngineService $zoningService = null
    ) {
        $this->analyticsService = $analyticsService;
        $this->reportBuilder = $reportBuilder;
        $this->zoningService = $zoningService ?? app(ZoningEngineService::class);
    }

    /**
     * Normalisasi parameter query triwulan agar nilai kosong/'all'/'semua' menjadi null (tidak pernah 0).
     */
    protected function normalizeTriwulan(mixed $raw): ?int
    {
        if ($raw === null) {
            return null;
        }

        if (is_string($raw)) {
            $trimmed = strtolower(trim($raw));
            if ($trimmed === '' || in_array($trimmed, ['all', 'semua', 'null'], true)) {
                return null;
            }
        }

        if (! is_numeric($raw)) {
            return null;
        }

        $value = (int) $raw;

        return ($value >= 1 && $value <= 4) ? $value : null;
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
     * Mengembalikan FeatureCollection GeoJSON 27 Kecamatan dengan agregasi kuantitatif
     * populasi, produksi (Daging, Susu, Telur), dan status zonasi EWS terkini.
     */
    public function getPetaKabupaten(Request $request): JsonResponse
    {
        try {
            $rawTahun = $request->query('tahun', date('Y'));
            $isAllYears = is_string($rawTahun) && in_array(strtolower(trim($rawTahun)), ['all', 'semua', ''], true);
            $tahun = $isAllYears ? 'all' : (int) $rawTahun;
            $tahunInt = $isAllYears ? null : (int) $rawTahun;

            $triwulan = $this->normalizeTriwulan($request->query('triwulan'));
            $komoditasKode = $request->query('komoditas'); // Null = Semua komoditas

            $principal = $this->resolvePermissionPrincipal($request);
            $permissionService = app(PermissionService::class);
            $canPop = $principal !== null && $permissionService->hasPermission($principal, 'population.view');
            $canProd = $principal !== null && $permissionService->hasPermission($principal, 'production.view');
            $canDisease = $principal !== null && $permissionService->hasPermission($principal, 'disease.view');
            $canEws = $principal !== null && $permissionService->hasPermission($principal, 'ews.view');

            // 1. Agregat Populasi Ternak per Kecamatan (difilter tahun/triwulan atau akumulasi semua tahun)
            $snapshot = $canPop && $request->query('mode_populasi') === 'terbaru'
                ? app(PopulationSnapshot::class)->build($tahunInt, $triwulan) : null;
            $populasiMap = DB::table('populasi_ternak as pt')
                ->when($snapshot !== null, fn ($q) => $q->whereIntegerInRaw('pt.id', $snapshot['ids']))
                ->join('desa as d', 'd.id', '=', 'pt.desa_id')
                ->join('komoditas as k', 'k.id', '=', 'pt.komoditas_id')
                ->when($tahunInt !== null, fn ($q) => $q->where('pt.tahun', '=', $tahunInt))
                ->when($triwulan !== null, fn ($q) => $q->where('pt.triwulan', '=', $triwulan))
                ->groupBy('d.kecamatan_id')
                ->select(
                    'd.kecamatan_id',
                    DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'SAPI_POTONG' THEN pt.jumlah_total ELSE 0 END), 0) as pop_sapipotong"),
                    DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'SAPI_PERAH' THEN pt.jumlah_total ELSE 0 END), 0) as pop_sapiperah"),
                    DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'KAMBING' THEN pt.jumlah_total ELSE 0 END), 0) as pop_kambing"),
                    DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'KAMBING_PERAH' THEN pt.jumlah_total ELSE 0 END), 0) as pop_kambing_perah"),
                    DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'DOMBA' THEN pt.jumlah_total ELSE 0 END), 0) as pop_domba"),
                    DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'AYAM_POTONG' THEN pt.jumlah_total ELSE 0 END), 0) as pop_ayampotong"),
                    DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'AYAM_TELUR' THEN pt.jumlah_total ELSE 0 END), 0) as pop_ayamtelur"),
                    DB::raw('COALESCE(SUM(pt.jumlah_jantan), 0) as pop_jantan'),
                    DB::raw('COALESCE(SUM(pt.jumlah_betina), 0) as pop_betina'),
                    DB::raw('COALESCE(SUM(pt.jumlah_total), 0) as pop_total')
                )
                ->get()
                ->keyBy('kecamatan_id');

            // 2. Agregat Kasus Penyakit per Kecamatan (difilter tahun/triwulan atau akumulasi semua tahun)
            $kasusMap = DB::table('kasus_penyakit as kp')
                ->join('desa as d', 'd.id', '=', 'kp.desa_id')
                ->join('penyakit as py', 'py.id', '=', 'kp.penyakit_id')
                ->when($tahunInt !== null, fn ($q) => $q->where('kp.tahun', '=', $tahunInt))
                ->when($triwulan !== null, fn ($q) => $q->where('kp.triwulan', '=', $triwulan))
                ->groupBy('d.kecamatan_id')
                ->select(
                    'd.kecamatan_id',
                    DB::raw("COALESCE(SUM(CASE WHEN py.kode = 'PMK' THEN kp.kasus_positif ELSE 0 END), 0) as kasus_pmk"),
                    DB::raw("COALESCE(SUM(CASE WHEN py.kode = 'LSD' THEN kp.kasus_positif ELSE 0 END), 0) as kasus_lsd"),
                    DB::raw('COALESCE(SUM(kp.kasus_positif), 0) as kasus_total'),
                    DB::raw('COALESCE(SUM(kp.kasus_aktif), 0) as kasus_aktif'),
                    DB::raw('MAX(CASE WHEN kp.kasus_positif > 0 OR kp.kasus_aktif > 0 THEN kp.tahun ELSE NULL END) as kasus_tahun')
                )
                ->get()
                ->keyBy('kecamatan_id');

            // 3. Agregat Produksi (Daging, Susu, Telur) per Kecamatan
            $normalizedKomoditas = $komoditasKode !== null ? strtoupper(trim((string) $komoditasKode)) : '';
            $isAllKomoditas = $normalizedKomoditas === '' || in_array($normalizedKomoditas, ['ALL', 'SEMUA'], true);

            $prodQuery = DB::table('produksi_ternak as pt')
                ->join('desa as d', 'd.id', '=', 'pt.desa_id')
                ->join('kategori_produksi as kp', 'kp.id', '=', 'pt.kategori_produksi_id')
                ->join('komoditas as k', 'k.id', '=', 'pt.komoditas_id')
                ->when($tahunInt !== null, fn ($q) => $q->where('pt.tahun', '=', $tahunInt))
                ->when($triwulan !== null, fn ($q) => $q->where('pt.triwulan', '=', $triwulan))
                ->when(! $isAllKomoditas, fn ($q) => $q->where('k.kode', '=', $normalizedKomoditas));

            $this->analyticsService->applyCanonicalProductionFilter($prodQuery, 'kp', 'k');

            $produksiMap = $prodQuery->groupBy('d.kecamatan_id')
                ->select(array_merge(
                    ['d.kecamatan_id'],
                    $this->analyticsService->canonicalProductionSumExpressions('pt', 'kp', 'k', 'prod_daging', 'prod_susu', 'prod_telur'),
                    [
                        DB::raw("COALESCE(SUM(CASE WHEN LOWER(kp.nama) = 'daging' AND k.kode IN ('SAPI_POTONG', 'SAPI_PERAH') THEN pt.jumlah_produksi ELSE 0 END), 0) as daging_sapi"),
                        DB::raw("COALESCE(SUM(CASE WHEN LOWER(kp.nama) = 'daging' AND k.kode IN ('KAMBING', 'KAMBING_PERAH') THEN pt.jumlah_produksi ELSE 0 END), 0) as daging_kambing"),
                        DB::raw("COALESCE(SUM(CASE WHEN LOWER(kp.nama) = 'daging' AND k.kode = 'DOMBA' THEN pt.jumlah_produksi ELSE 0 END), 0) as daging_domba"),
                        DB::raw("COALESCE(SUM(CASE WHEN LOWER(kp.nama) = 'daging' AND k.kode IN ('AYAM_POTONG', 'AYAM_TELUR') THEN pt.jumlah_produksi ELSE 0 END), 0) as daging_ayam"),
                        DB::raw("COALESCE(SUM(CASE WHEN LOWER(kp.nama) = 'susu' AND k.kode = 'SAPI_PERAH' THEN pt.jumlah_produksi ELSE 0 END), 0) as susu_sapi"),
                        DB::raw("COALESCE(SUM(CASE WHEN LOWER(kp.nama) = 'susu' AND k.kode IN ('KAMBING', 'KAMBING_PERAH') THEN pt.jumlah_produksi ELSE 0 END), 0) as susu_kambing"),
                        DB::raw("COALESCE(SUM(CASE WHEN LOWER(kp.nama) = 'susu' AND k.kode = 'DOMBA' THEN pt.jumlah_produksi ELSE 0 END), 0) as susu_domba"),
                        DB::raw("COALESCE(SUM(CASE WHEN LOWER(kp.nama) = 'telur' AND k.kode = 'AYAM_TELUR' THEN pt.jumlah_produksi ELSE 0 END), 0) as telur_ayam"),
                    ]
                ))
                ->get()
                ->keyBy('kecamatan_id');

            // 4. Agregat Zonasi EWS Terkini (Mengambil status terparah MERAH > KUNING > HIJAU per kecamatan)
            $zonaQuery = DB::table('zona_snapshot_kecamatan')
                ->when($tahunInt !== null, fn ($q) => $q->where('tahun', '=', $tahunInt))
                ->when($triwulan !== null, fn ($q) => $q->where('triwulan', '=', $triwulan));
            $zonaMap = $zonaQuery->groupBy('kecamatan_id')
                ->select(
                    'kecamatan_id',
                    DB::raw("CASE 
                        WHEN MAX(CASE WHEN status_zona = 'MERAH' THEN 1 ELSE 0 END) = 1 THEN 'MERAH'
                        WHEN MAX(CASE WHEN status_zona = 'KUNING' THEN 1 ELSE 0 END) = 1 THEN 'KUNING'
                        ELSE 'HIJAU'
                    END as worst_status"),
                    DB::raw('SUM(total_kasus_aktif) as agg_kasus_aktif')
                )
                ->get()
                ->keyBy('kecamatan_id');

            // 5. Ambil geometri spasial KUGI (27 Kecamatan)
            $geomSelect = 'p.geom as geojson';
            if (DB::getDriverName() === 'pgsql') {
                try {
                    $hasPostgis = ! empty(DB::select("SELECT 1 FROM pg_extension WHERE extname = 'postgis'"));
                    if ($hasPostgis) {
                        $colType = DB::selectOne(
                            'SELECT udt_name FROM information_schema.columns WHERE table_name = ? AND column_name = ?',
                            ['v_kugi_administrasi_ar_peternakan', 'geom']
                        )?->udt_name;
                        $geomSelect = ($colType === 'geometry') ? 'ST_AsGeoJSON(p.geom) as geojson' : 'p.geom::text as geojson';
                    } else {
                        $geomSelect = 'p.geom::text as geojson';
                    }
                } catch (\Throwable) {
                    $geomSelect = 'p.geom as geojson';
                }
            }

            try {
                $rows = DB::table('v_kugi_administrasi_ar_peternakan as p')
                    ->leftJoin('v_kugi_administrasi_ar_penyakithewan as k', 'k.objectid', '=', 'p.objectid')
                    ->select(
                        'p.objectid', 'p.wadmkc', 'p.kdcpum',
                        DB::raw($geomSelect)
                    )
                    ->orderBy('p.objectid')
                    ->get();
            } catch (\Throwable) {
                $rows = Kecamatan::withGeoJson('geom')
                    ->orderBy('id')
                    ->get()
                    ->map(static fn (Kecamatan $kec): object => (object) [
                        'objectid' => $kec->id,
                        'wadmkc' => $kec->nama_kecamatan,
                        'kdcpum' => $kec->kode_kecamatan,
                        'geojson' => $kec->geom,
                    ]);
            }

            $kecamatanMetaMap = DB::table('kecamatan')
                ->select('id', 'luas_hmt_ha', 'luas_wilayah_km2', 'srs_id', 'updated_at')
                ->get()
                ->keyBy('id');

            $fasilitasMap = DB::table('fasilitas_rph')
                ->groupBy('kecamatan_id')
                ->select(
                    'kecamatan_id',
                    DB::raw("COALESCE(SUM(CASE WHEN tipe_fasilitas = 'Puskeswan' THEN 1 ELSE 0 END), 0) as poskeswan"),
                    DB::raw("COALESCE(SUM(CASE WHEN tipe_fasilitas = 'RPH' THEN 1 ELSE 0 END), 0) as rph"),
                    DB::raw("COALESCE(SUM(CASE WHEN tipe_fasilitas = 'Pasar Hewan' THEN 1 ELSE 0 END), 0) as pasar_hewan")
                )
                ->get()
                ->keyBy('kecamatan_id');

            // 6. Ambil interval kuantil choropleth untuk pewarnaan dinamis
            $targetKomoditas = $normalizedKomoditas !== '' ? $normalizedKomoditas : 'SAPI_POTONG';
            $metric = $isAllKomoditas ? 'populasi_total' : strtolower($normalizedKomoditas);
            if ($snapshot !== null) {
                $choroLookup = collect($snapshot['classes'])->map(fn ($items) => isset($items[$metric])
                    ? ['class_tier' => $items[$metric]['tier']] + $items[$metric] : []);
            } elseif ($tahunInt !== null) {
                $choropleth = $this->analyticsService->calculateChoroplethIntervals($tahunInt, $triwulan, $targetKomoditas);
                $choroLookup = collect($choropleth['data'])->keyBy('kecamatan_id');
            } else {
                $choroLookup = $this->buildMultiYearChoroplethLookup($rows, $populasiMap, $targetKomoditas);
            }

            $ewsThresholds = $this->zoningService->getThresholds();
            $ambangMerahMin = $ewsThresholds['ambang_merah_min'];
            $ambangKuningMin = $ewsThresholds['ambang_kuning_min'];

            $features = $rows->map(function ($row) use ($snapshot, $metric, $normalizedKomoditas, $choroLookup, $populasiMap, $kasusMap, $produksiMap, $zonaMap, $kecamatanMetaMap, $fasilitasMap, $ambangMerahMin, $ambangKuningMin, $canPop, $canProd, $canDisease, $canEws) {
                $kecId = (int) $row->objectid;
                $popInfo = $populasiMap->get($kecId);
                $kasusInfo = $kasusMap->get($kecId);
                $zonaInfo = $zonaMap->get($kecId);
                $kecInfo = $kecamatanMetaMap->get($kecId);
                $fasInfo = $fasilitasMap->get($kecId);

                if ($snapshot !== null) {
                    $kecValues = $snapshot['values'][$kecId] ?? [];
                    $popSapiPotong = array_key_exists('sapi_potong', $kecValues) ? (int) $kecValues['sapi_potong'] : null;
                    $popSapiPerah = array_key_exists('sapi_perah', $kecValues) ? (int) $kecValues['sapi_perah'] : null;
                    $popKambing = array_key_exists('kambing', $kecValues) ? (int) $kecValues['kambing'] : null;
                    $popKambingPerah = array_key_exists('kambing_perah', $kecValues) ? (int) $kecValues['kambing_perah'] : null;
                    $popDomba = array_key_exists('domba', $kecValues) ? (int) $kecValues['domba'] : null;
                    $popAyamPotong = array_key_exists('ayam_potong', $kecValues) ? (int) $kecValues['ayam_potong'] : null;
                    $popAyamTelur = array_key_exists('ayam_telur', $kecValues) ? (int) $kecValues['ayam_telur'] : null;
                    $popTotal = array_key_exists('populasi_total', $kecValues) ? (int) $kecValues['populasi_total'] : null;
                    $popJantan = $popTotal !== null ? (int) ($popInfo->pop_jantan ?? 0) : null;
                    $popBetina = $popTotal !== null ? (int) ($popInfo->pop_betina ?? 0) : null;
                } else {
                    $kecValues = [];
                    $popSapiPotong = (int) ($popInfo->pop_sapipotong ?? 0);
                    $popSapiPerah = (int) ($popInfo->pop_sapiperah ?? 0);
                    $popKambing = (int) ($popInfo->pop_kambing ?? 0);
                    $popKambingPerah = (int) ($popInfo->pop_kambing_perah ?? 0);
                    $popDomba = (int) ($popInfo->pop_domba ?? 0);
                    $popAyamPotong = (int) ($popInfo->pop_ayampotong ?? 0);
                    $popAyamTelur = (int) ($popInfo->pop_ayamtelur ?? 0);
                    $popJantan = (int) ($popInfo->pop_jantan ?? 0);
                    $popBetina = (int) ($popInfo->pop_betina ?? 0);
                    $popTotal = (int) ($popInfo->pop_total ?? 0);
                }

                $kasusPmk = (int) ($kasusInfo->kasus_pmk ?? 0);
                $kasusLsd = (int) ($kasusInfo->kasus_lsd ?? 0);
                $kasusTotal = (int) ($kasusInfo->kasus_total ?? 0);
                $kasusAktif = $kasusInfo !== null
                    ? (int) $kasusInfo->kasus_aktif
                    : (int) ($zonaInfo->agg_kasus_aktif ?? 0);
                $kasusTahun = ($kasusInfo !== null && $kasusInfo->kasus_tahun !== null)
                    ? (int) $kasusInfo->kasus_tahun
                    : null;

                $statusEws = $zonaInfo->worst_status ?? (
                    $kasusAktif >= $ambangMerahMin ? 'MERAH' : ($kasusAktif >= $ambangKuningMin ? 'KUNING' : 'HIJAU')
                );

                $prodInfo = $produksiMap->get($kecId);
                $dagingKg = (float) ($prodInfo->prod_daging ?? 0);
                $susuLiter = (float) ($prodInfo->prod_susu ?? 0);
                $telurButir = (float) ($prodInfo->prod_telur ?? 0);

                // Filter nilai populasi jika komoditas spesifik diminta
                $populasiNilai = $snapshot !== null
                    ? match ($normalizedKomoditas) {
                        'SAPI_POTONG' => $popSapiPotong,
                        'SAPI_PERAH' => $popSapiPerah,
                        'KAMBING' => $popKambing,
                        'KAMBING_PERAH' => $popKambingPerah,
                        'DOMBA' => $popDomba,
                        'AYAM_POTONG', 'AYAM_BROILER' => $popAyamPotong,
                        'AYAM_TELUR', 'AYAM_PETELUR' => $popAyamTelur,
                        'BESAR' => array_key_exists('besar', $kecValues) ? (int) $kecValues['besar'] : null,
                        'KECIL' => array_key_exists('kecil', $kecValues) ? (int) $kecValues['kecil'] : null,
                        'UNGGAS' => array_key_exists('unggas', $kecValues) ? (int) $kecValues['unggas'] : null,
                        default => $popTotal,
                    }
                : match ($normalizedKomoditas) {
                    'SAPI_POTONG' => $popSapiPotong,
                    'SAPI_PERAH' => $popSapiPerah,
                    'KAMBING' => $popKambing,
                    'KAMBING_PERAH' => $popKambingPerah,
                    'DOMBA' => $popDomba,
                    'AYAM_POTONG', 'AYAM_BROILER' => $popAyamPotong,
                    'AYAM_TELUR', 'AYAM_PETELUR' => $popAyamTelur,
                    'BESAR' => $popSapiPotong + $popSapiPerah,
                    'KECIL' => $popKambing + $popKambingPerah + $popDomba,
                    'UNGGAS' => $popAyamPotong + $popAyamTelur,
                    default => $popTotal,
                };

                $choroInfo = $choroLookup->get($kecId);
                $isMetricPending = $snapshot !== null && ! empty($snapshot['pending'][$kecId][$metric]);
                $colorHex = match ($statusEws) {
                    'MERAH' => '#ef4444',
                    'KUNING' => '#eab308',
                    default => '#22c55e',
                };

                $geometry = null;
                if (! empty($row->geojson)) {
                    $geometry = is_string($row->geojson) ? json_decode($row->geojson, true) : (is_array($row->geojson) ? $row->geojson : null);
                }

                $poskeswanCount = (int) ($fasInfo->poskeswan ?? 0);
                $rphCount = (int) ($fasInfo->rph ?? 0);
                $pasarHewanCount = (int) ($fasInfo->pasar_hewan ?? 0);

                return [
                    'type' => 'Feature',
                    'id' => $kecId,
                    'geometry' => $geometry,
                    'properties' => [
                        'population_classes' => $snapshot === null ? null : (object) ($snapshot['classes'][$kecId] ?? []),
                        'population_pending' => $snapshot === null ? null : (object) ($snapshot['pending'][$kecId] ?? []),
                        'population_values' => $snapshot === null ? null : (object) ($snapshot['values'][$kecId] ?? []),
                        'population_sources' => $snapshot === null ? null : (object) ($snapshot['source_quarters'][$kecId] ?? []),
                        'population_multi_quarter' => $snapshot === null ? null : (object) ($snapshot['multi_quarter'][$kecId] ?? []),
                        'objectid' => $kecId,
                        'kdcpum' => (string) $row->kdcpum,
                        'kode_kecamatan' => (string) $row->kdcpum,
                        'wadmkc' => $row->wadmkc,
                        'nama_kecamatan' => $row->wadmkc,
                        'luas_hmt_ha' => $kecInfo && $kecInfo->luas_hmt_ha !== null ? round((float) $kecInfo->luas_hmt_ha, 2) : null,
                        'luas_wilayah_km2' => $kecInfo && $kecInfo->luas_wilayah_km2 !== null ? round((float) $kecInfo->luas_wilayah_km2, 2) : null,
                        'srs_id' => $kecInfo->srs_id ?? 'EPSG:4326',
                        'last_updated' => $kecInfo && $kecInfo->updated_at ? Carbon::parse($kecInfo->updated_at)->toIso8601String() : null,
                        'poskeswan' => $poskeswanCount,
                        'rph' => $rphCount,
                        'pasar_hewan' => $pasarHewanCount,
                        'fasilitas' => [
                            'poskeswan' => $poskeswanCount,
                            'rph' => $rphCount,
                            'pasar_hewan' => $pasarHewanCount,
                        ],
                        'total_populasi' => $canPop ? $populasiNilai : null,
                        'populasi_terpilih' => $canPop ? $populasiNilai : null,
                        'produksi_daging_kg' => $canProd ? round($dagingKg, 2) : null,
                        'produksi_susu_liter' => $canProd ? round($susuLiter, 2) : null,
                        'produksi_telur_butir' => $canProd ? round($telurButir, 2) : null,
                        'status_zonasi_ews' => $canEws ? $statusEws : null,
                        'status_zonasi' => $canEws ? $statusEws : null,
                        'color_hex' => $canEws ? $colorHex : null,
                        'kasus_tahun' => $canDisease ? $kasusTahun : null,
                        'populasi' => $canPop ? [
                            'sapi_potong' => $popSapiPotong,
                            'sapi_perah' => $popSapiPerah,
                            'kambing' => $popKambing,
                            'kambing_perah' => $popKambingPerah,
                            'domba' => $popDomba,
                            'ayam_potong' => $popAyamPotong,
                            'ayam_telur' => $popAyamTelur,
                            'jantan' => $popJantan,
                            'betina' => $popBetina,
                            'total' => $popTotal,
                        ] : null,
                        'produksi' => $canProd ? [
                            'daging_kg' => round($dagingKg, 2),
                            'susu_liter' => round($susuLiter, 2),
                            'telur_butir' => round($telurButir, 2),
                            'daging_sapi' => round((float) ($prodInfo->daging_sapi ?? 0), 2),
                            'daging_kambing' => round((float) ($prodInfo->daging_kambing ?? 0), 2),
                            'daging_domba' => round((float) ($prodInfo->daging_domba ?? 0), 2),
                            'daging_ayam' => round((float) ($prodInfo->daging_ayam ?? 0), 2),
                            'susu_sapi' => round((float) ($prodInfo->susu_sapi ?? 0), 2),
                            'susu_kambing' => round((float) ($prodInfo->susu_kambing ?? 0), 2),
                            'susu_domba' => round((float) ($prodInfo->susu_domba ?? 0), 2),
                            'telur_ayam' => round((float) ($prodInfo->telur_ayam ?? 0), 2),
                        ] : null,
                        'kesehatan_hewan' => $canDisease ? [
                            'kasus_pmk' => $kasusPmk,
                            'kasus_lsd' => $kasusLsd,
                            'total_kasus' => $kasusTotal,
                            'kasus_aktif' => $kasusAktif,
                            'kasus_tahun' => $kasusTahun,
                        ] : null,
                        'choropleth' => $canPop ? [
                            'class_tier' => $choroInfo['class_tier'] ?? ($snapshot !== null ? 0 : 1),
                            'color_hex' => $choroInfo['color_hex'] ?? ($snapshot !== null ? '#777777' : '#14535E'),
                            'label' => $choroInfo['label'] ?? ($snapshot !== null ? ($isMetricPending ? 'Menunggu verifikasi' : 'Belum ada data') : 'Sangat Rendah'),
                        ] : null,
                    ],
                ];
            });

            // 7. Hitung metadata YoY growth & surveilans Antraks
            $popGrowth = null;
            $prodGrowth = null;
            if ($tahunInt !== null) {
                $prevTahun = $tahunInt - 1;
                if ($canPop) {
                    if ($snapshot !== null) {
                        $prevSnapshot = app(PopulationSnapshot::class)->build($prevTahun, $triwulan);
                        $prevPopTotal = (float) array_sum(array_column($prevSnapshot['values'], 'populasi_total'));
                        $currPopTotal = (float) array_sum(array_column($snapshot['values'], 'populasi_total'));
                        if (! empty($prevSnapshot['ids']) && ! empty($snapshot['ids']) && $prevPopTotal > 0) {
                            $popGrowth = round((($currPopTotal - $prevPopTotal) / $prevPopTotal) * 100, 1);
                        }
                    } else {
                        $prevPopRow = DB::table('populasi_ternak')
                            ->where('tahun', $prevTahun)
                            ->when($triwulan !== null, fn ($q) => $q->where('triwulan', $triwulan))
                            ->selectRaw('COUNT(*) as row_count, COALESCE(SUM(jumlah_total), 0) as total_pop')
                            ->first();
                        $currPopTotal = (float) $populasiMap->sum('pop_total');
                        if ($prevPopRow && (int) $prevPopRow->row_count > 0 && (float) $prevPopRow->total_pop > 0) {
                            $popGrowth = round((($currPopTotal - (float) $prevPopRow->total_pop) / (float) $prevPopRow->total_pop) * 100, 1);
                        }
                    }
                }
                if ($canProd) {
                    $prevProdQuery = DB::table('produksi_ternak as pt')
                        ->join('kategori_produksi as kp', 'kp.id', '=', 'pt.kategori_produksi_id')
                        ->join('komoditas as k', 'k.id', '=', 'pt.komoditas_id')
                        ->where('pt.tahun', $prevTahun)
                        ->when($triwulan !== null, fn ($q) => $q->where('pt.triwulan', $triwulan))
                        ->when(! $isAllKomoditas, fn ($q) => $q->where('k.kode', '=', $normalizedKomoditas));
                    $this->analyticsService->applyCanonicalProductionFilter($prevProdQuery, 'kp', 'k');
                    $prevProdRow = $prevProdQuery
                        ->selectRaw('COUNT(*) as row_count, COALESCE(SUM(pt.jumlah_produksi), 0) as total_prod')
                        ->first();
                    $currProdTotal = (float) $produksiMap->sum(fn ($p) => (float) ($p->prod_daging ?? 0) + (float) ($p->prod_susu ?? 0) + (float) ($p->prod_telur ?? 0));
                    if ($prevProdRow && (int) $prevProdRow->row_count > 0 && (float) $prevProdRow->total_prod > 0) {
                        $prodGrowth = round((($currProdTotal - (float) $prevProdRow->total_prod) / (float) $prevProdRow->total_prod) * 100, 1);
                    }
                }
            }

            $surveilansAntraks = null;
            if ($canDisease) {
                $antraksAktif = (int) DB::table('kasus_penyakit as kp')
                    ->join('penyakit as py', 'py.id', '=', 'kp.penyakit_id')
                    ->where(function ($q) {
                        $q->whereRaw("UPPER(py.kode) = 'ANTRAKS'")
                            ->orWhereRaw("LOWER(py.nama) LIKE '%antraks%'");
                    })
                    ->when($tahunInt !== null, fn ($q) => $q->where('kp.tahun', '=', $tahunInt))
                    ->when($triwulan !== null, fn ($q) => $q->where('kp.triwulan', '=', $triwulan))
                    ->sum('kp.kasus_aktif');

                $surveilansAntraks = $antraksAktif === 0
                    ? 'Bebas Antraks'
                    : "Waspada Antraks ({$antraksAktif} Kasus)";
            }

            // 8. Opsional ?include_desa=1 untuk memuat metrik seluruh 331 desa
            $includeDesa = filter_var($request->query('include_desa', false), FILTER_VALIDATE_BOOLEAN);
            $desaPayload = null;
            if ($includeDesa) {
                $allDesas = DB::table('desa')
                    ->select('id', 'kecamatan_id', 'kode_desa', 'nama_desa', 'jenis')
                    ->orderBy('kecamatan_id')
                    ->orderBy('id')
                    ->get();

                $desaPopMap = $canPop ? DB::table('populasi_ternak as pt')
                    ->when($snapshot !== null, fn ($q) => $q->whereIntegerInRaw('pt.id', $snapshot['ids']))
                    ->join('komoditas as k', 'k.id', '=', 'pt.komoditas_id')
                    ->when($tahunInt !== null, fn ($q) => $q->where('pt.tahun', '=', $tahunInt))
                    ->when($triwulan !== null, fn ($q) => $q->where('pt.triwulan', '=', $triwulan))
                    ->groupBy('pt.desa_id')
                    ->select(
                        'pt.desa_id',
                        DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'SAPI_POTONG' THEN pt.jumlah_total ELSE 0 END), 0) as pop_sapipotong"),
                        DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'SAPI_PERAH' THEN pt.jumlah_total ELSE 0 END), 0) as pop_sapiperah"),
                        DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'KAMBING' THEN pt.jumlah_total ELSE 0 END), 0) as pop_kambing"),
                        DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'KAMBING_PERAH' THEN pt.jumlah_total ELSE 0 END), 0) as pop_kambing_perah"),
                        DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'DOMBA' THEN pt.jumlah_total ELSE 0 END), 0) as pop_domba"),
                        DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'AYAM_POTONG' THEN pt.jumlah_total ELSE 0 END), 0) as pop_ayampotong"),
                        DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'AYAM_TELUR' THEN pt.jumlah_total ELSE 0 END), 0) as pop_ayamtelur"),
                        DB::raw('COALESCE(SUM(pt.jumlah_jantan), 0) as pop_jantan'),
                        DB::raw('COALESCE(SUM(pt.jumlah_betina), 0) as pop_betina'),
                        DB::raw('COALESCE(SUM(pt.jumlah_total), 0) as pop_total')
                    )
                    ->get()
                    ->keyBy('desa_id') : collect();

                $desaProdMap = collect();
                if ($canProd) {
                    $desaProdQuery = DB::table('produksi_ternak as pt')
                        ->join('kategori_produksi as kp', 'kp.id', '=', 'pt.kategori_produksi_id')
                        ->join('komoditas as k', 'k.id', '=', 'pt.komoditas_id')
                        ->when($tahunInt !== null, fn ($q) => $q->where('pt.tahun', '=', $tahunInt))
                        ->when($triwulan !== null, fn ($q) => $q->where('pt.triwulan', '=', $triwulan))
                        ->when(! $isAllKomoditas, fn ($q) => $q->where('k.kode', '=', $normalizedKomoditas));
                    $this->analyticsService->applyCanonicalProductionFilter($desaProdQuery, 'kp', 'k');
                    $desaProdMap = $desaProdQuery
                        ->groupBy('pt.desa_id')
                        ->select(array_merge(
                            ['pt.desa_id'],
                            $this->analyticsService->canonicalProductionSumExpressions('pt', 'kp', 'k', 'prod_daging', 'prod_susu', 'prod_telur')
                        ))
                        ->get()
                        ->keyBy('desa_id');
                }

                $desaKasusMap = ($canDisease || $canEws) ? DB::table('kasus_penyakit as kp')
                    ->join('penyakit as py', 'py.id', '=', 'kp.penyakit_id')
                    ->when($tahunInt !== null, fn ($q) => $q->where('kp.tahun', '=', $tahunInt))
                    ->when($triwulan !== null, fn ($q) => $q->where('kp.triwulan', '=', $triwulan))
                    ->groupBy('kp.desa_id')
                    ->select(
                        'kp.desa_id',
                        DB::raw("COALESCE(SUM(CASE WHEN py.kode = 'PMK' THEN kp.kasus_positif ELSE 0 END), 0) as kasus_pmk"),
                        DB::raw("COALESCE(SUM(CASE WHEN py.kode = 'LSD' THEN kp.kasus_positif ELSE 0 END), 0) as kasus_lsd"),
                        DB::raw('COALESCE(SUM(kp.kasus_positif), 0) as total_kasus'),
                        DB::raw('COALESCE(SUM(kp.kasus_aktif), 0) as kasus_aktif'),
                        DB::raw('MAX(CASE WHEN kp.kasus_positif > 0 OR kp.kasus_aktif > 0 THEN kp.tahun ELSE NULL END) as kasus_tahun')
                    )
                    ->get()
                    ->keyBy('desa_id') : collect();

                $desaPayload = $allDesas->map(function ($desa) use ($snapshot, $desaPopMap, $desaProdMap, $desaKasusMap, $ambangMerahMin, $ambangKuningMin, $canPop, $canProd, $canDisease, $canEws) {
                    $desaId = (int) $desa->id;
                    $pop = $desaPopMap->get($desa->id);
                    $prod = $desaProdMap->get($desa->id);
                    $kasus = $desaKasusMap->get($desa->id);
                    $kasusAktif = (int) ($kasus->kasus_aktif ?? 0);
                    $statusEws = $kasusAktif >= $ambangMerahMin ? 'MERAH' : ($kasusAktif >= $ambangKuningMin ? 'KUNING' : 'HIJAU');
                    $desaSources = $snapshot !== null ? ($snapshot['sources'][$desaId] ?? []) : null;
                    $desaTotalVerified = $snapshot !== null && array_key_exists($desaId, $snapshot['villageValues'])
                        ? (int) $snapshot['villageValues'][$desaId]
                        : null;

                    return [
                        'id' => $desaId,
                        'kecamatan_id' => (int) $desa->kecamatan_id,
                        'kode_desa' => (string) $desa->kode_desa,
                        'nama_desa' => (string) $desa->nama_desa,
                        'jenis' => (string) $desa->jenis,
                        'status_zonasi_ews' => $canEws ? $statusEws : null,
                        'population_pending' => $snapshot === null ? null : ! empty($snapshot['villagePending'][$desaId]),
                        'population_sources' => $snapshot === null ? null : (object) $desaSources,
                        'populasi' => $canPop ? ($snapshot !== null ? [
                            'sapi_potong' => array_key_exists('sapi_potong', $desaSources) ? (int) ($pop->pop_sapipotong ?? 0) : null,
                            'sapi_perah' => array_key_exists('sapi_perah', $desaSources) ? (int) ($pop->pop_sapiperah ?? 0) : null,
                            'kambing' => array_key_exists('kambing', $desaSources) ? (int) ($pop->pop_kambing ?? 0) : null,
                            'kambing_perah' => array_key_exists('kambing_perah', $desaSources) ? (int) ($pop->pop_kambing_perah ?? 0) : null,
                            'domba' => array_key_exists('domba', $desaSources) ? (int) ($pop->pop_domba ?? 0) : null,
                            'ayam_potong' => array_key_exists('ayam_potong', $desaSources) ? (int) ($pop->pop_ayampotong ?? 0) : null,
                            'ayam_telur' => array_key_exists('ayam_telur', $desaSources) ? (int) ($pop->pop_ayamtelur ?? 0) : null,
                            'jantan' => $desaTotalVerified !== null ? (int) ($pop->pop_jantan ?? 0) : null,
                            'betina' => $desaTotalVerified !== null ? (int) ($pop->pop_betina ?? 0) : null,
                            'total' => $desaTotalVerified,
                        ] : [
                            'sapi_potong' => (int) ($pop->pop_sapipotong ?? 0),
                            'sapi_perah' => (int) ($pop->pop_sapiperah ?? 0),
                            'kambing' => (int) ($pop->pop_kambing ?? 0),
                            'kambing_perah' => (int) ($pop->pop_kambing_perah ?? 0),
                            'domba' => (int) ($pop->pop_domba ?? 0),
                            'ayam_potong' => (int) ($pop->pop_ayampotong ?? 0),
                            'ayam_telur' => (int) ($pop->pop_ayamtelur ?? 0),
                            'jantan' => (int) ($pop->pop_jantan ?? 0),
                            'betina' => (int) ($pop->pop_betina ?? 0),
                            'total' => (int) ($pop->pop_total ?? 0),
                        ]) : null,
                        'produksi' => $canProd ? [
                            'daging_kg' => round((float) ($prod->prod_daging ?? 0), 2),
                            'susu_liter' => round((float) ($prod->prod_susu ?? 0), 2),
                            'telur_butir' => round((float) ($prod->prod_telur ?? 0), 2),
                        ] : null,
                        'kesehatan_hewan' => $canDisease ? [
                            'kasus_pmk' => (int) ($kasus->kasus_pmk ?? 0),
                            'kasus_lsd' => (int) ($kasus->kasus_lsd ?? 0),
                            'total_kasus' => (int) ($kasus->total_kasus ?? 0),
                            'kasus_aktif' => $kasusAktif,
                            'kasus_tahun' => ($kasus && $kasus->kasus_tahun !== null) ? (int) $kasus->kasus_tahun : null,
                        ] : null,
                    ];
                })->values()->all();
            }

            $responsePayload = [
                'type' => 'FeatureCollection',
                'metadata' => [
                    'kabupaten' => 'Banyumas',
                    'total_kecamatan' => $features->count(),
                    'srs' => 'EPSG:4326',
                    'standar' => 'KUGI 2.1 (ADMINISTRASI_AR_PETERNAKAN)',
                    'tahun' => $tahun,
                    'available_years' => $this->analyticsService->getAvailableYears(),
                    'periode' => ['tahun' => $tahun, 'triwulan' => $triwulan],
                    'filter_komoditas' => $komoditasKode,
                    'choropleth_legend' => DinasAnalyticsService::CHOROPLETH_PALETTE,
                    'population_intervals' => $snapshot['intervals'] ?? null,
                    'population_source_quarters' => $snapshot['sources'] ?? null,
                    'population_pending_desa' => $snapshot === null ? null : (object) $snapshot['villagePending'],
                    'population_kecamatan_source_quarters' => $snapshot['source_quarters'] ?? null,
                    'population_multi_quarter' => $snapshot['multi_quarter'] ?? null,
                    'thematic_intervals' => $this->analyticsService->getActiveThematicIntervals(),
                    'conversion_factors' => app(CarryingCapacityService::class)->getPolicyFactors(),
                    'ews_thresholds' => $ewsThresholds,
                    'kpi_growth' => [
                        'populasi' => $popGrowth,
                        'produksi' => $prodGrowth,
                    ],
                    'surveilans_antraks' => $surveilansAntraks,
                    'include_desa' => $includeDesa,
                    'updated_at' => now()->toIso8601String(),
                ],
                'features' => $features,
            ];

            if ($includeDesa) {
                $responsePayload['desa'] = $desaPayload;
                $responsePayload['metadata']['total_desa'] = count($desaPayload);
            }

            return response()->json($responsePayload);
        } catch (\Throwable $e) {
            Log::error('DinasDashboardController@getPetaKabupaten failed', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memuat data spasial peta kabupaten.',
            ], 500);
        }
    }

    /**
     * Hitung klasifikasi 5 kelas choropleth untuk agregasi multi-tahun (?tahun=all)
     * menggunakan DB thematic_intervals dengan fallback kuantil.
     */
    protected function buildMultiYearChoroplethLookup($rows, $populasiMap, string $targetKomoditas)
    {
        $valuesByKec = [];
        foreach ($rows as $row) {
            $kecId = (int) $row->objectid;
            $popInfo = $populasiMap->get($kecId);
            $valuesByKec[$kecId] = (float) match (strtoupper($targetKomoditas)) {
                'SAPI_POTONG' => $popInfo->pop_sapipotong ?? 0,
                'SAPI_PERAH' => $popInfo->pop_sapiperah ?? 0,
                'KAMBING' => $popInfo->pop_kambing ?? 0,
                'KAMBING_PERAH' => $popInfo->pop_kambing_perah ?? 0,
                'DOMBA' => $popInfo->pop_domba ?? 0,
                'AYAM_POTONG' => $popInfo->pop_ayampotong ?? 0,
                'AYAM_TELUR' => $popInfo->pop_ayamtelur ?? 0,
                default => $popInfo->pop_total ?? 0,
            };
        }

        $activeIntervals = $this->analyticsService->getActiveThematicIntervals('populasi');
        if (! empty($activeIntervals)) {
            usort($activeIntervals, static fn (array $a, array $b): int => (int) $a['tier'] <=> (int) $b['tier']);
            $lookup = [];
            foreach ($valuesByKec as $kecId => $val) {
                $matched = $activeIntervals[0];
                $found = false;
                foreach ($activeIntervals as $tier) {
                    $min = (float) $tier['min_value'];
                    $max = $tier['max_value'] !== null ? (float) $tier['max_value'] : null;
                    if ($val >= $min && ($max === null || $val <= $max)) {
                        $matched = $tier;
                        $found = true;
                        break;
                    }
                }
                if (! $found) {
                    foreach ($activeIntervals as $tier) {
                        if ($val >= (float) $tier['min_value']) {
                            $matched = $tier;
                        }
                    }
                }

                $tierNum = (int) $matched['tier'];
                $lookup[$kecId] = [
                    'kecamatan_id' => $kecId,
                    'nilai' => (int) $val,
                    'class_tier' => $tierNum,
                    'color_hex' => (string) $matched['color_hex'],
                    'color_class' => DinasAnalyticsService::CHOROPLETH_PALETTE[$tierNum]['class'] ?? "choro-q{$tierNum}",
                    'label' => (string) $matched['label'],
                ];
            }

            return collect($lookup);
        }

        $sorted = array_values($valuesByKec);
        sort($sorted);
        $count = count($sorted);
        $min = $count > 0 ? $sorted[0] : 0.0;
        $max = $count > 0 ? $sorted[$count - 1] : 0.0;

        if ($max <= $min || $count < 5) {
            $step = ($max - $min) / 5.0;
            $intervals = [
                round($min + $step, 1),
                round($min + ($step * 2), 1),
                round($min + ($step * 3), 1),
                round($min + ($step * 4), 1),
            ];
        } else {
            $intervals = [
                (float) $sorted[(int) floor($count * 0.20)],
                (float) $sorted[(int) floor($count * 0.40)],
                (float) $sorted[(int) floor($count * 0.60)],
                (float) $sorted[(int) floor($count * 0.80)],
            ];
        }

        $lookup = [];
        foreach ($valuesByKec as $kecId => $val) {
            $class = 1;
            if ($val > $intervals[3]) {
                $class = 5;
            } elseif ($val > $intervals[2]) {
                $class = 4;
            } elseif ($val > $intervals[1]) {
                $class = 3;
            } elseif ($val > $intervals[0]) {
                $class = 2;
            }

            $palette = DinasAnalyticsService::CHOROPLETH_PALETTE[$class];
            $lookup[$kecId] = [
                'kecamatan_id' => $kecId,
                'nilai' => (int) $val,
                'class_tier' => $class,
                'color_hex' => $palette['hex'],
                'color_class' => $palette['class'],
                'label' => $palette['label'],
            ];
        }

        return collect($lookup);
    }

    /**
     * Mengembalikan rincian geospasial drill-down: Poligon Kecamatan + Titik Balai Desa + Fasilitas RPH.
     */
    public function getDrilldownKecamatan(string $kecamatanId, Request $request): JsonResponse
    {
        $rawTahun = $request->query('tahun');
        if ($rawTahun !== null && ! is_scalar($rawTahun)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Parameter tahun tidak valid.',
                'errors' => ['tahun' => ['Parameter tahun harus berupa tahun 4 digit (2020-2035) atau "all".']],
            ], 422);
        }

        $tahun = (int) date('Y');
        $tahunInt = (int) date('Y');
        if ($request->has('tahun') && $rawTahun !== null) {
            $trimmedTahun = strtolower(trim((string) $rawTahun));
            if (in_array($trimmedTahun, ['all', 'semua', ''], true)) {
                $tahun = 'all';
                $tahunInt = null;
            } elseif (preg_match('/^\d{4}$/', $trimmedTahun) === 1) {
                $parsedTahun = (int) $trimmedTahun;
                if ($parsedTahun < 2020 || $parsedTahun > 2035) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Parameter tahun di luar rentang yang diizinkan (2020-2035).',
                        'errors' => ['tahun' => ['Parameter tahun harus antara 2020 dan 2035.']],
                    ], 422);
                }
                $tahun = $parsedTahun;
                $tahunInt = $parsedTahun;
            } else {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Parameter tahun tidak valid.',
                    'errors' => ['tahun' => ['Parameter tahun harus berupa tahun 4 digit (2020-2035) atau "all".']],
                ], 422);
            }
        }

        $rawTriwulan = $request->query('triwulan');
        if ($rawTriwulan !== null && ! is_scalar($rawTriwulan)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Parameter triwulan tidak valid.',
                'errors' => ['triwulan' => ['Parameter triwulan harus berupa angka 1-4 atau "all".']],
            ], 422);
        }

        $triwulan = null;
        if ($rawTriwulan !== null) {
            $trimmedTriwulan = strtolower(trim((string) $rawTriwulan));
            if (! in_array($trimmedTriwulan, ['all', 'semua', ''], true)) {
                if (preg_match('/^[1-4]$/', $trimmedTriwulan) !== 1) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Parameter triwulan tidak valid.',
                        'errors' => ['triwulan' => ['Parameter triwulan harus berupa angka 1-4 atau "all".']],
                    ], 422);
                }
                $triwulan = (int) $trimmedTriwulan;
            }
        }

        try {
            $principal = $this->resolvePermissionPrincipal($request);
            $permissionService = app(PermissionService::class);
            $canPop = $principal !== null && $permissionService->hasPermission($principal, 'population.view');
            $canProd = $principal !== null && $permissionService->hasPermission($principal, 'production.view');
            $canDisease = $principal !== null && $permissionService->hasPermission($principal, 'disease.view');
            $canEws = $principal !== null && $permissionService->hasPermission($principal, 'ews.view');

            $rawIdentifier = trim($kecamatanId);
            $kecamatan = null;
            if ($rawIdentifier !== '') {
                $baseQuery = Kecamatan::withGeoJson('geom');
                if (ctype_digit($rawIdentifier)) {
                    $kecamatan = (clone $baseQuery)->where('id', (int) $rawIdentifier)->first();
                    if (! $kecamatan) {
                        $kecamatan = (clone $baseQuery)
                            ->where(function ($q) use ($rawIdentifier) {
                                $q->where('kode_kecamatan', $rawIdentifier)
                                    ->orWhereRaw("REPLACE(kode_kecamatan, '.', '') = ?", [$rawIdentifier]);
                            })
                            ->first();
                    }
                } else {
                    $normalizedSlug = strtolower($rawIdentifier);
                    $slugAliases = [
                        'pwt_selatan' => 'purwokerto_selatan',
                        'pwt_utara' => 'purwokerto_utara',
                        'pwt_barat' => 'purwokerto_barat',
                        'pwt_timur' => 'purwokerto_timur',
                        'banyumas_kec' => 'banyumas',
                    ];
                    $normalizedSlug = $slugAliases[$normalizedSlug] ?? $normalizedSlug;
                    $normalizedDotsRemoved = str_replace('.', '', $rawIdentifier);
                    $kecamatan = (clone $baseQuery)
                        ->where(function ($q) use ($rawIdentifier, $normalizedDotsRemoved, $normalizedSlug) {
                            $q->where('kode_kecamatan', $rawIdentifier)
                                ->orWhereRaw("REPLACE(kode_kecamatan, '.', '') = ?", [$normalizedDotsRemoved])
                                ->orWhereRaw("LOWER(REPLACE(nama_kecamatan, ' ', '_')) = ?", [$normalizedSlug])
                                ->orWhereRaw('LOWER(nama_kecamatan) = ?', [$normalizedSlug]);
                        })
                        ->first();
                }
            }

            if (! $kecamatan) {
                throw (new ModelNotFoundException)->setModel(Kecamatan::class, [$kecamatanId]);
            }

            // Ambil titik balai desa dengan agregasi populasi, produksi & penyakit tingkat desa
            $desaList = Desa::where('kecamatan_id', $kecamatan->id)
                ->withGeoJson('titik_balai_desa')
                ->get();

            $desaIds = $desaList->pluck('id');

            $snapshot = $canPop && $request->query('mode_populasi') === 'terbaru'
                ? app(PopulationSnapshot::class)->build($tahunInt, $triwulan) : null;

            $populasiMap = ($canPop && $desaIds->isNotEmpty())
                ? DB::table('populasi_ternak as pt')
                    ->when($snapshot !== null, fn ($q) => $q->whereIntegerInRaw('pt.id', $snapshot['ids']))
                    ->join('komoditas as k', 'k.id', '=', 'pt.komoditas_id')
                    ->whereIn('pt.desa_id', $desaIds)
                    ->when($tahunInt !== null, fn ($q) => $q->where('pt.tahun', '=', $tahunInt))
                    ->when($triwulan !== null, fn ($q) => $q->where('pt.triwulan', '=', $triwulan))
                    ->groupBy('pt.desa_id')
                    ->select(
                        'pt.desa_id',
                        DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'SAPI_POTONG' THEN pt.jumlah_total ELSE 0 END), 0) as pop_sapipotong"),
                        DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'SAPI_PERAH' THEN pt.jumlah_total ELSE 0 END), 0) as pop_sapiperah"),
                        DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'KAMBING' THEN pt.jumlah_total ELSE 0 END), 0) as pop_kambing"),
                        DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'KAMBING_PERAH' THEN pt.jumlah_total ELSE 0 END), 0) as pop_kambing_perah"),
                        DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'DOMBA' THEN pt.jumlah_total ELSE 0 END), 0) as pop_domba"),
                        DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'AYAM_POTONG' THEN pt.jumlah_total ELSE 0 END), 0) as pop_ayampotong"),
                        DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'AYAM_TELUR' THEN pt.jumlah_total ELSE 0 END), 0) as pop_ayamtelur"),
                        DB::raw('COALESCE(SUM(pt.jumlah_total), 0) as pop_total')
                    )
                    ->get()
                    ->keyBy('desa_id')
                : collect();

            $produksiMap = collect();
            if ($canProd && $desaIds->isNotEmpty()) {
                $prodQuery = DB::table('produksi_ternak as pt')
                    ->join('kategori_produksi as kp', 'kp.id', '=', 'pt.kategori_produksi_id')
                    ->join('komoditas as k', 'k.id', '=', 'pt.komoditas_id')
                    ->whereIn('pt.desa_id', $desaIds)
                    ->when($tahunInt !== null, fn ($q) => $q->where('pt.tahun', '=', $tahunInt))
                    ->when($triwulan !== null, fn ($q) => $q->where('pt.triwulan', '=', $triwulan));

                $this->analyticsService->applyCanonicalProductionFilter($prodQuery, 'kp', 'k');

                $produksiMap = $prodQuery
                    ->groupBy('pt.desa_id')
                    ->select(array_merge(
                        ['pt.desa_id'],
                        $this->analyticsService->canonicalProductionSumExpressions('pt', 'kp', 'k', 'prod_daging', 'prod_susu', 'prod_telur')
                    ))
                    ->get()
                    ->keyBy('desa_id');
            }

            $kasusMap = (($canDisease || $canEws) && $desaIds->isNotEmpty())
                ? DB::table('kasus_penyakit as kp')
                    ->join('penyakit as py', 'py.id', '=', 'kp.penyakit_id')
                    ->whereIn('kp.desa_id', $desaIds)
                    ->when($tahunInt !== null, fn ($q) => $q->where('kp.tahun', '=', $tahunInt))
                    ->when($triwulan !== null, fn ($q) => $q->where('kp.triwulan', '=', $triwulan))
                    ->groupBy('kp.desa_id')
                    ->select(
                        'kp.desa_id',
                        DB::raw("COALESCE(SUM(CASE WHEN py.kode = 'PMK' THEN kp.kasus_positif ELSE 0 END), 0) as kasus_pmk"),
                        DB::raw("COALESCE(SUM(CASE WHEN py.kode = 'LSD' THEN kp.kasus_positif ELSE 0 END), 0) as kasus_lsd"),
                        DB::raw("COALESCE(SUM(CASE WHEN py.kode = 'PMK' THEN kp.kasus_aktif ELSE 0 END), 0) as kasus_pmk_aktif"),
                        DB::raw("COALESCE(SUM(CASE WHEN py.kode = 'LSD' THEN kp.kasus_aktif ELSE 0 END), 0) as kasus_lsd_aktif"),
                        DB::raw('COALESCE(SUM(kp.kasus_positif), 0) as total_kasus'),
                        DB::raw('COALESCE(SUM(kp.kasus_aktif), 0) as kasus_aktif'),
                        DB::raw('MAX(CASE WHEN kp.kasus_positif > 0 OR kp.kasus_aktif > 0 THEN kp.tahun ELSE NULL END) as kasus_tahun')
                    )
                    ->get()
                    ->keyBy('desa_id')
                : collect();

            $ewsThresholds = $this->zoningService->getThresholds();
            $ambangMerahMin = $ewsThresholds['ambang_merah_min'];
            $ambangKuningMin = $ewsThresholds['ambang_kuning_min'];

            $desaFeatures = $desaList->map(function ($desa) use ($snapshot, $populasiMap, $produksiMap, $kasusMap, $ambangMerahMin, $ambangKuningMin, $canPop, $canProd, $canDisease, $canEws) {
                $desaId = (int) $desa->id;
                $popInfo = $populasiMap->get($desa->id);
                if ($snapshot !== null) {
                    $desaSources = $snapshot['sources'][$desaId] ?? [];
                    $popSapiPotong = array_key_exists('sapi_potong', $desaSources) ? (int) ($popInfo->pop_sapipotong ?? 0) : null;
                    $popSapiPerah = array_key_exists('sapi_perah', $desaSources) ? (int) ($popInfo->pop_sapiperah ?? 0) : null;
                    $popKambing = array_key_exists('kambing', $desaSources) ? (int) ($popInfo->pop_kambing ?? 0) : null;
                    $popKambingPerah = array_key_exists('kambing_perah', $desaSources) ? (int) ($popInfo->pop_kambing_perah ?? 0) : null;
                    $popDomba = array_key_exists('domba', $desaSources) ? (int) ($popInfo->pop_domba ?? 0) : null;
                    $popAyamPotong = array_key_exists('ayam_potong', $desaSources) ? (int) ($popInfo->pop_ayampotong ?? 0) : null;
                    $popAyamTelur = array_key_exists('ayam_telur', $desaSources) ? (int) ($popInfo->pop_ayamtelur ?? 0) : null;
                    $totalPopulasi = array_key_exists($desaId, $snapshot['villageValues']) ? (int) $snapshot['villageValues'][$desaId] : null;
                } else {
                    $desaSources = null;
                    $popSapiPotong = (int) ($popInfo->pop_sapipotong ?? 0);
                    $popSapiPerah = (int) ($popInfo->pop_sapiperah ?? 0);
                    $popKambing = (int) ($popInfo->pop_kambing ?? 0);
                    $popKambingPerah = (int) ($popInfo->pop_kambing_perah ?? 0);
                    $popDomba = (int) ($popInfo->pop_domba ?? 0);
                    $popAyamPotong = (int) ($popInfo->pop_ayampotong ?? 0);
                    $popAyamTelur = (int) ($popInfo->pop_ayamtelur ?? 0);
                    $totalPopulasi = (int) ($popInfo->pop_total ?? 0);
                }

                $prodInfo = $produksiMap->get($desa->id);
                $dagingKg = (float) ($prodInfo->prod_daging ?? 0);
                $susuLiter = (float) ($prodInfo->prod_susu ?? 0);
                $telurButir = (float) ($prodInfo->prod_telur ?? 0);

                $kasusInfo = $kasusMap->get($desa->id);
                $kasusPmk = (int) ($kasusInfo->kasus_pmk ?? 0);
                $kasusLsd = (int) ($kasusInfo->kasus_lsd ?? 0);
                $kasusPmkAktif = (int) ($kasusInfo->kasus_pmk_aktif ?? 0);
                $kasusLsdAktif = (int) ($kasusInfo->kasus_lsd_aktif ?? 0);
                $kasusTotal = (int) ($kasusInfo->total_kasus ?? 0);
                $totalKasusAktif = (int) ($kasusInfo->kasus_aktif ?? 0);
                $kasusTahun = ($kasusInfo !== null && $kasusInfo->kasus_tahun !== null)
                    ? (int) $kasusInfo->kasus_tahun
                    : null;

                $statusEws = $totalKasusAktif >= $ambangMerahMin
                    ? 'MERAH'
                    : ($totalKasusAktif >= $ambangKuningMin ? 'KUNING' : 'HIJAU');

                $geometry = is_string($desa->titik_balai_desa) ? json_decode($desa->titik_balai_desa, true) : $desa->titik_balai_desa;

                return [
                    'type' => 'Feature',
                    'id' => $desa->id,
                    'geometry' => $geometry,
                    'properties' => [
                        'id' => $desa->id,
                        'nama_desa' => $desa->nama_desa,
                        'kode_desa' => $desa->kode_desa,
                        'jenis' => $desa->jenis,
                        'population_pending' => $snapshot === null ? null : ! empty($snapshot['villagePending'][$desaId]),
                        'population_sources' => $snapshot === null ? null : (object) $desaSources,
                        'total_populasi' => $canPop ? $totalPopulasi : null,
                        'total_kasus_aktif' => $canDisease ? $totalKasusAktif : null,
                        'status_zonasi_ews' => $canEws ? $statusEws : null,
                        'populasi' => $canPop ? [
                            'sapi_potong' => $popSapiPotong,
                            'sapi_perah' => $popSapiPerah,
                            'kambing' => $popKambing,
                            'kambing_perah' => $popKambingPerah,
                            'domba' => $popDomba,
                            'ayam_potong' => $popAyamPotong,
                            'ayam_telur' => $popAyamTelur,
                            'total' => $totalPopulasi,
                        ] : null,
                        'produksi' => $canProd ? [
                            'daging_kg' => round($dagingKg, 2),
                            'susu_liter' => round($susuLiter, 2),
                            'telur_butir' => round($telurButir, 2),
                        ] : null,
                        'kesehatan_hewan' => $canDisease ? [
                            'kasus_pmk' => $kasusPmk,
                            'kasus_lsd' => $kasusLsd,
                            'kasus_pmk_aktif' => $kasusPmkAktif,
                            'kasus_lsd_aktif' => $kasusLsdAktif,
                            'total_kasus' => $kasusTotal,
                            'kasus_aktif' => $totalKasusAktif,
                            'kasus_tahun' => $kasusTahun,
                        ] : null,
                    ],
                ];
            });

            // Ambil fasilitas RPH pada kecamatan ini
            $rphList = FasilitasRph::where('kecamatan_id', $kecamatan->id)
                ->withGeoJson('geom_titik')
                ->get();

            $rphFeatures = $rphList->map(function ($rph) {
                return [
                    'type' => 'Feature',
                    'id' => $rph->id,
                    'geometry' => is_string($rph->geom_titik) ? json_decode($rph->geom_titik, true) : $rph->geom_titik,
                    'properties' => [
                        'nama_rph' => $rph->nama_rph,
                        'alamat' => $rph->alamat_lengkap,
                        'pengelola' => $rph->jenis_pengelola,
                        'hewan_potong' => $rph->jenis_hewan_potong,
                        'kapasitas_harian' => $rph->kapasitas_potong_ekor_hari,
                        'status' => $rph->status_operasional,
                        'kontak' => $rph->nomor_kontak,
                    ],
                ];
            });

            return response()->json([
                'metadata' => [
                    'population_source_quarters' => $snapshot === null ? null : array_intersect_key($snapshot['sources'], array_flip($desaIds->all())),
                    'population_pending_desa' => $snapshot === null ? null : (object) array_intersect_key($snapshot['villagePending'], array_flip($desaIds->all())),
                    'population_multi_quarter' => $snapshot === null ? null : ($snapshot['multi_quarter'][$kecamatan->id] ?? []),
                    'tahun' => $tahun,
                    'triwulan' => $triwulan,
                    'kecamatan_id' => $kecamatan->id,
                    'kode_kecamatan' => $kecamatan->kode_kecamatan,
                    'nama_kecamatan' => $kecamatan->nama_kecamatan,
                ],
                'kecamatan' => [
                    'type' => 'Feature',
                    'id' => $kecamatan->id,
                    'geometry' => is_string($kecamatan->geom) ? json_decode($kecamatan->geom, true) : $kecamatan->geom,
                    'properties' => [
                        'kode_kecamatan' => $kecamatan->kode_kecamatan,
                        'nama_kecamatan' => $kecamatan->nama_kecamatan,
                        'luas_wilayah_km2' => (float) $kecamatan->luas_wilayah_km2,
                    ],
                ],
                'balai_desa' => [
                    'type' => 'FeatureCollection',
                    'features' => $desaFeatures,
                ],
                'fasilitas_rph' => [
                    'type' => 'FeatureCollection',
                    'features' => $rphFeatures,
                ],
            ]);
        } catch (ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('DinasDashboardController@getDrilldownKecamatan failed', [
                'kecamatan_id' => $kecamatanId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memuat rincian drill-down kecamatan.',
            ], 500);
        }
    }

    /**
     * Payload lengkap untuk komponen grafik analitik Vue-ECharts.
     */
    public function getAnalitikData(Request $request): JsonResponse
    {
        try {
            $rawTahun = $request->query('tahun');
            $tahun = (is_numeric($rawTahun) && (int) $rawTahun > 0) ? (int) $rawTahun : (int) date('Y');
            $triwulan = $this->normalizeTriwulan($request->query('triwulan'));
            $komoditas = $request->query('komoditas', 'SAPI_POTONG');

            $principal = $this->resolvePermissionPrincipal($request);
            $permissionService = app(PermissionService::class);
            $canPop = $principal !== null && $permissionService->hasPermission($principal, 'population.view');
            $canProd = $principal !== null && $permissionService->hasPermission($principal, 'production.view');
            $canDisease = $principal !== null && $permissionService->hasPermission($principal, 'disease.view');
            $canEws = $principal !== null && $permissionService->hasPermission($principal, 'ews.view');

            $kpi = $this->analyticsService->getSummaryMetrics($tahun, $triwulan);
            $kpiSummary = $kpi['kpi'];

            if (! $canPop) {
                $kpiSummary['populasi'] = null;
            }
            if (! $canProd) {
                $kpiSummary['produksi'] = null;
            }
            if (! $canDisease) {
                $kpiSummary['kesehatan_hewan'] = null;
            } elseif (! $canEws && isset($kpiSummary['kesehatan_hewan']) && is_array($kpiSummary['kesehatan_hewan'])) {
                $kpiSummary['kesehatan_hewan']['total_kasus_aktif'] = null;
                if (isset($kpiSummary['kesehatan_hewan']['pmk']) && is_array($kpiSummary['kesehatan_hewan']['pmk'])) {
                    $kpiSummary['kesehatan_hewan']['pmk']['aktif'] = null;
                }
                if (isset($kpiSummary['kesehatan_hewan']['lsd']) && is_array($kpiSummary['kesehatan_hewan']['lsd'])) {
                    $kpiSummary['kesehatan_hewan']['lsd']['aktif'] = null;
                }
            }

            $ranking = $canPop
                ? $this->analyticsService->getCommodityRankings($tahun, $triwulan, $komoditas, 5)
                : [
                    'komoditas' => $komoditas,
                    'tahun' => $tahun,
                    'triwulan' => $triwulan,
                    'top' => [],
                    'bottom' => [],
                ];

            $produksi = $canProd
                ? $this->analyticsService->getProductionBreakdown($tahun, $triwulan)
                : [
                    'Daging' => ['satuan' => 'kg', 'total' => null, 'items' => []],
                    'Susu' => ['satuan' => 'liter', 'total' => null, 'items' => []],
                    'Telur' => ['satuan' => 'butir/kg', 'total' => null, 'items' => []],
                ];

            $trenPenyakit = ($canDisease && $canEws)
                ? $this->analyticsService->getDiseaseTrends($tahun)
                : [
                    'tahun' => $tahun,
                    'categories' => [],
                    'series' => [],
                ];

            return response()->json([
                'status' => 'success',
                'periode' => ['tahun' => $tahun, 'triwulan' => $triwulan],
                'kpi_summary' => $kpiSummary,
                'ranking_komoditas' => $ranking,
                'breakdown_produksi' => $produksi,
                'tren_penyakit_historis' => $trenPenyakit,
            ]);
        } catch (\Throwable $e) {
            Log::error('DinasDashboardController@getAnalitikData failed', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memuat data analitik peternakan.',
            ], 500);
        }
    }

    /**
     * Mengunduh berkas laporan resmi eksekutif (PDF Landscape atau Excel Multi-Sheet).
     */
    public function downloadLaporan(Request $request): BinaryFileResponse|JsonResponse
    {
        $user = $this->resolvePermissionPrincipal($request);

        $format = strtolower((string) $request->input('format', $request->query('format', 'pdf')));
        $requiredPermission = in_array($format, ['excel', 'xlsx'], true) ? 'reports.export_excel' : 'reports.export_pdf';

        if (! $user || ! app(PermissionService::class)->hasPermission($user, $requiredPermission)) {
            $message = "Akses Ditolak: Anda tidak memiliki izin ({$requiredPermission}) untuk mengunduh laporan ini.";
            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'error_code' => 'PERMISSION_DENIED',
                    'message' => $message,
                ], 403);
            }

            abort(403, $message);
        }

        try {
            $rawTahun = $request->input('tahun', $request->query('tahun'));
            $tahun = (is_numeric($rawTahun) && (int) $rawTahun > 0) ? (int) $rawTahun : (int) date('Y');
            $triwulan = $this->normalizeTriwulan($request->input('triwulan', $request->query('triwulan')));

            if ($format === 'excel' || $format === 'xlsx') {
                $filePath = $this->reportBuilder->exportExcel($tahun, $triwulan);

                return response()->download($filePath, basename($filePath), [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ])->deleteFileAfterSend(true);
            }

            // Default: PDF Landscape
            $filePath = $this->reportBuilder->exportPdf($tahun, $triwulan);

            return response()->download($filePath, basename($filePath), [
                'Content-Type' => 'application/pdf',
            ])->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            Log::error('DinasDashboardController@downloadLaporan failed', [
                'error' => $e->getMessage(),
            ]);

            abort(500, 'Gagal menghasilkan berkas laporan eksekutif.');
        }
    }
}
