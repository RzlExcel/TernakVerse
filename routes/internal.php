<?php

use App\Http\Controllers\Internal\AdminDataController;
use App\Http\Controllers\Internal\DinasDashboardController;
use App\Http\Controllers\Internal\MasterDataManagementController;
use App\Http\Controllers\Internal\RbacManagementController;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsureUserRole;
use App\Models\AuditLog;
use App\Services\DinasAnalyticsService;
use App\Services\ZoningEngineService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Internal Portal Routes — Domain: internal-ternak.banyumaskab.go.id
| Hak Akses: Petugas Dinas & Super Admin (Diproteksi RBAC Middleware)
|--------------------------------------------------------------------------
*/

Route::middleware([EnsureUserRole::class.':superadmin,admin,admin_dinas,staff,stakeholder'])->group(function () {

    // =========================================================================
    // 1. DINAS DASHBOARD CONTROLLER (PETA, ANALITIK ECHARTS, LAPORAN RESMI)
    // =========================================================================
    Route::prefix('peta')->middleware(EnsurePermission::class.':webgis.view,population.view,disease.view,dashboard.view')->group(function () {
        Route::get('/kabupaten', [DinasDashboardController::class, 'getPetaKabupaten']);
        Route::get('/kecamatan/{id}', [DinasDashboardController::class, 'getDrilldownKecamatan']);
        Route::get('/kecamatan/{id}/drilldown', [DinasDashboardController::class, 'getDrilldownKecamatan']);
    });

    Route::prefix('analitik')->middleware([
        EnsurePermission::class.':dashboard.view',
        EnsurePermission::class.':dashboard.analytics',
    ])->group(function () {
        Route::get('/data', [DinasDashboardController::class, 'getAnalitikData']);
        // Alias rute untuk integrasi modular
        Route::get('/metrik', [DinasDashboardController::class, 'getAnalitikData']);
    });

    Route::prefix('laporan')->group(function () {
        Route::get('/unduh', [DinasDashboardController::class, 'downloadLaporan'])
            ->middleware(EnsurePermission::class.':reports.export_pdf,reports.export_excel');
        Route::get('/download', [DinasDashboardController::class, 'downloadLaporan'])
            ->middleware(EnsurePermission::class.':reports.export_pdf,reports.export_excel');
        Route::get('/ekspor-excel', fn (Request $r) => app(DinasDashboardController::class)->downloadLaporan($r->merge(['format' => 'excel'])))
            ->middleware(EnsurePermission::class.':reports.export_excel');
        Route::get('/ekspor-pdf', fn (Request $r) => app(DinasDashboardController::class)->downloadLaporan($r->merge(['format' => 'pdf'])))
            ->middleware(EnsurePermission::class.':reports.export_pdf');
    });

    // Ekspor Geospasial KUGI & ISO 19115 XML (Read-Only: Staff, Admin, Super Admin)
    Route::prefix('admin')->group(function () {
        Route::get('/geospasial/ekspor-kugi', [AdminDataController::class, 'eksporKugi'])
            ->middleware(EnsurePermission::class.':reports.export_kugi');
        Route::get('/kugi/export', [AdminDataController::class, 'eksporKugi'])
            ->middleware(EnsurePermission::class.':reports.export_kugi');
        Route::get('/geospasial/metadata-iso', [AdminDataController::class, 'eksporIsoXml'])
            ->middleware(EnsurePermission::class.':reports.export_iso_xml');
        Route::get('/iso-xml/export', [AdminDataController::class, 'eksporIsoXml'])
            ->middleware(EnsurePermission::class.':reports.export_iso_xml');
    });

    // =========================================================================
    // 2. ADMIN DATA CONTROLLER — OPERASIONAL (Admin & Super Admin)
    // =========================================================================
    Route::prefix('admin')->middleware(EnsureUserRole::class.':superadmin,admin,admin_dinas')->group(function () {

        // CRUD Populasi Ternak
        Route::get('/populasi', [AdminDataController::class, 'indexPopulasi'])
            ->middleware(EnsurePermission::class.':population.view');
        Route::post('/populasi', [AdminDataController::class, 'storePopulasi'])
            ->middleware(EnsurePermission::class.':population.create');
        Route::get('/populasi/{id}', [AdminDataController::class, 'showPopulasi'])
            ->middleware(EnsurePermission::class.':population.view');
        Route::match(['put', 'patch'], '/populasi/{id}', [AdminDataController::class, 'updatePopulasi'])
            ->middleware(EnsurePermission::class.':population.update');
        Route::delete('/populasi/{id}', [AdminDataController::class, 'destroyPopulasi'])
            ->middleware(EnsurePermission::class.':population.delete');

        // CRUD Produksi Ternak
        Route::get('/produksi', [AdminDataController::class, 'indexProduksi'])
            ->middleware(EnsurePermission::class.':production.view');
        Route::get('/produksi/options', [AdminDataController::class, 'produksiOptions'])
            ->middleware(EnsurePermission::class.':production.view');
        Route::post('/produksi', [AdminDataController::class, 'storeProduksi'])
            ->middleware(EnsurePermission::class.':production.create');
        Route::get('/produksi/{id}', [AdminDataController::class, 'showProduksi'])
            ->middleware(EnsurePermission::class.':production.view');
        Route::match(['put', 'patch'], '/produksi/{id}', [AdminDataController::class, 'updateProduksi'])
            ->middleware(EnsurePermission::class.':production.update');
        Route::delete('/produksi/{id}', [AdminDataController::class, 'destroyProduksi'])
            ->middleware(EnsurePermission::class.':production.delete');

        // CRUD Kasus Penyakit (Wabah PMK & LSD)
        Route::get('/penyakit', [AdminDataController::class, 'indexKasus'])
            ->middleware(EnsurePermission::class.':disease.view');
        Route::post('/penyakit', [AdminDataController::class, 'storeKasus'])
            ->middleware(EnsurePermission::class.':disease.create');
        Route::get('/penyakit/{id}', [AdminDataController::class, 'showKasus'])
            ->middleware(EnsurePermission::class.':disease.view');
        Route::match(['put', 'patch'], '/penyakit/{id}', [AdminDataController::class, 'updateKasus'])
            ->middleware(EnsurePermission::class.':disease.update');
        Route::delete('/penyakit/{id}', [AdminDataController::class, 'destroyKasus'])
            ->middleware(EnsurePermission::class.':disease.delete');

        // CRUD Fasilitas Geospasial RPH
        Route::get('/rph', [AdminDataController::class, 'indexRph'])
            ->middleware(EnsurePermission::class.':webgis.view');
        Route::post('/rph', [AdminDataController::class, 'storeRph'])
            ->middleware(EnsurePermission::class.':webgis.manage_points');
        Route::get('/rph/{id}', [AdminDataController::class, 'showRph'])
            ->middleware(EnsurePermission::class.':webgis.view');
        Route::match(['put', 'patch'], '/rph/{id}', [AdminDataController::class, 'updateRph'])
            ->middleware(EnsurePermission::class.':webgis.manage_points');
        Route::delete('/rph/{id}', [AdminDataController::class, 'destroyRph'])
            ->middleware(EnsurePermission::class.':webgis.manage_points');

        // Konfigurasi Parameter EWS & Rekalkulasi
        Route::get('/ews/parameter', [AdminDataController::class, 'getParameters'])
            ->middleware(EnsurePermission::class.':ews.view');
        Route::get('/ews/parameters', [AdminDataController::class, 'getParameters'])
            ->middleware(EnsurePermission::class.':ews.view');
        Route::match(['post', 'put'], '/ews/parameter', [AdminDataController::class, 'updateParameters'])
            ->middleware(EnsurePermission::class.':ews.manage_threshold');
        Route::match(['post', 'put'], '/ews/parameters', [AdminDataController::class, 'updateParameters'])
            ->middleware(EnsurePermission::class.':ews.manage_threshold');
        Route::post('/ews/kalkulasi-ulang', function (Request $request, ZoningEngineService $eng) {
            $summary = $eng->recalculateActivePeriods(
                $request->integer('tahun') ?: null,
                $request->integer('triwulan') ?: null
            );
            DinasAnalyticsService::invalidateDashboardCaches();

            return response()->json([
                'status' => 'success',
                'data' => $summary,
            ]);
        })->middleware(EnsurePermission::class.':ews.recalculate');

        // Master Data Management Routes — Operasional Lapangan
        Route::prefix('master-data')->group(function () {
            Route::post('/fasilitas', [MasterDataManagementController::class, 'storeFasilitas'])
                ->middleware(EnsurePermission::class.':webgis.manage_points');
            Route::match(['put', 'patch'], '/fasilitas/{id}', [MasterDataManagementController::class, 'updateFasilitas'])
                ->middleware(EnsurePermission::class.':webgis.manage_points');
            Route::delete('/fasilitas/{id}', [MasterDataManagementController::class, 'destroyFasilitas'])
                ->middleware(EnsurePermission::class.':webgis.manage_points');
            Route::match(['put', 'patch'], '/kecamatan/{id}/hmt', [MasterDataManagementController::class, 'updateKecamatanHmt'])
                ->middleware(EnsurePermission::class.':population.update,webgis.manage_layers');
            Route::post('/survey-quarterly', [MasterDataManagementController::class, 'storeSurveyQuarterly'])
                ->middleware(EnsurePermission::class.':population.create,population.update,disease.create,disease.update');
        });

        Route::get('/survey-quarterly/desa', [MasterDataManagementController::class, 'getSurveyQuarterlyDesa'])
            ->middleware(EnsurePermission::class.':population.view,population.create,population.update,disease.view,disease.create,disease.update')
            ->name('survey.quarterly.desa');
        Route::post('/survey-quarterly/reset', [MasterDataManagementController::class, 'resetSurveyQuarterly'])
            ->middleware(EnsurePermission::class.':population.delete,disease.delete')
            ->name('api.internal.admin.survey.quarterly.reset');
    });

    // =========================================================================
    // 3. ADMINISTRASI SISTEM (Super Admin Only + Fine-Grained Permission)
    // =========================================================================
    Route::prefix('admin')->middleware(EnsureUserRole::class.':superadmin')->group(function () {

        // Audit Trail Logging Forensik
        Route::get('/audit-logs', function (Request $request) {
            $raw = $request->query('per_page');
            $perPage = (is_scalar($raw) && is_numeric($raw))
                ? max(1, min(100, (int) $raw))
                : 50;

            return response()->json(
                AuditLog::select(['id', 'user_id', 'action', 'table_name', 'record_id', 'created_at'])
                    ->with('user:id,nama,email')
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->paginate($perPage)
            );
        })->middleware(EnsurePermission::class.':audit.view');

        // Master Data Configuration Routes (Super Admin Only)
        Route::prefix('master-data')->group(function () {
            Route::get('/', [MasterDataManagementController::class, 'index']);
            Route::post('/komoditas', [MasterDataManagementController::class, 'storeKomoditas']);
            Route::match(['put', 'patch'], '/komoditas/{id}', [MasterDataManagementController::class, 'updateKomoditas']);
            Route::delete('/komoditas/{id}', [MasterDataManagementController::class, 'destroyKomoditas']);
            Route::get('/diseases', [MasterDataManagementController::class, 'indexDiseases']);
            Route::post('/diseases', [MasterDataManagementController::class, 'storeDisease']);
            Route::match(['put', 'patch'], '/diseases/{id}', [MasterDataManagementController::class, 'updateDisease']);
            Route::delete('/diseases/{id}', [MasterDataManagementController::class, 'destroyDisease']);
            Route::get('/production-categories', [MasterDataManagementController::class, 'indexProductionCategories']);
            Route::post('/production-categories', [MasterDataManagementController::class, 'storeProductionCategory']);
            Route::match(['put', 'patch'], '/production-categories/{id}', [MasterDataManagementController::class, 'updateProductionCategory']);
            Route::delete('/production-categories/{id}', [MasterDataManagementController::class, 'destroyProductionCategory']);
            Route::get('/maintenance-status', [MasterDataManagementController::class, 'maintenanceStatus']);
            Route::post('/clear-cache', [MasterDataManagementController::class, 'clearCache']);
        });

        // Dynamic RBAC Management Routes (Super Admin Only + Fine-Grained Permission)
        Route::prefix('rbac')->group(function () {
            Route::get('/roles', [RbacManagementController::class, 'indexRoles'])
                ->middleware(EnsurePermission::class.':rbac.view');
            Route::post('/roles', [RbacManagementController::class, 'storeRole'])
                ->middleware(EnsurePermission::class.':rbac.manage_roles');
            Route::put('/roles/{id}', [RbacManagementController::class, 'updateRole'])
                ->middleware(EnsurePermission::class.':rbac.manage_roles');
            Route::delete('/roles/{id}', [RbacManagementController::class, 'destroyRole'])
                ->middleware(EnsurePermission::class.':rbac.manage_roles');
            Route::get('/permissions', [RbacManagementController::class, 'indexPermissions'])
                ->middleware(EnsurePermission::class.':rbac.view');
            Route::get('/matrix', [RbacManagementController::class, 'matrix'])
                ->middleware(EnsurePermission::class.':rbac.view');
            Route::post('/assign', [RbacManagementController::class, 'assignPermissions'])
                ->middleware(EnsurePermission::class.':rbac.manage_permissions');
        });
    });

});
