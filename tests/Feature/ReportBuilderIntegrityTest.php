<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\DinasAnalyticsService;
use App\Services\ReportBuilderService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use ReflectionMethod;
use Tests\TestCase;

final class ReportBuilderIntegrityTest extends TestCase
{
    use DatabaseTransactions;

    public function test_excel_multi_sheet_contains_five_sheets_and_matches_live_database_totals_including_wangon(): void
    {
        $reportService = app(ReportBuilderService::class);
        $analyticsService = app(DinasAnalyticsService::class);

        $excel2026Path = null;
        $excel2024Path = null;

        try {
            $excel2026Path = $reportService->exportExcel(2026);
            $excel2024Path = $reportService->exportExcel(2024);

            $this->assertFileExists($excel2026Path);
            $this->assertFileExists($excel2024Path);

            $spreadsheet2026 = IOFactory::load($excel2026Path);
            $spreadsheet2024 = IOFactory::load($excel2024Path);

            $this->assertSame(
                [
                    'Ringkasan Eksekutif',
                    'Populasi Ternak',
                    'Produksi Peternakan',
                    'Kesehatan Hewan & EWS',
                    'Sebaran Fasilitas RPH',
                ],
                $spreadsheet2026->getSheetNames()
            );

            // Verify Populasi Ternak structure (27 kecamatan + TOTAL KAB. BANYUMAS, including Domba & Ayam Telur)
            $popSheet2026 = $spreadsheet2026->getSheetByName('Populasi Ternak');
            $this->assertNotNull($popSheet2026);

            $this->assertSame('Domba (Ekor)', $popSheet2026->getCell('G4')->getValue());
            $this->assertSame('Ayam Telur (Ekor)', $popSheet2026->getCell('I4')->getValue());
            $this->assertSame('Total Populasi (Ekor)', $popSheet2026->getCell('J4')->getValue());
            $this->assertSame('TOTAL KAB. BANYUMAS', $popSheet2026->getCell('B32')->getValue());

            $kecamatanCount = 0;
            $wangonRow2026 = null;
            for ($row = 5; $row <= 31; $row++) {
                $namaKecamatan = (string) $popSheet2026->getCell("B{$row}")->getValue();
                $this->assertNotSame('', trim($namaKecamatan));
                $kecamatanCount++;

                $sumSixCommodities = (int) $popSheet2026->getCell("D{$row}")->getValue()
                    + (int) $popSheet2026->getCell("E{$row}")->getValue()
                    + (int) $popSheet2026->getCell("F{$row}")->getValue()
                    + (int) $popSheet2026->getCell("G{$row}")->getValue()
                    + (int) $popSheet2026->getCell("H{$row}")->getValue()
                    + (int) $popSheet2026->getCell("I{$row}")->getValue();
                $rowTotal = (int) $popSheet2026->getCell("J{$row}")->getValue();

                $this->assertSame(
                    $rowTotal,
                    $sumSixCommodities,
                    "Row {$row} ({$namaKecamatan}) commodity sum must equal Total Populasi."
                );

                if (strcasecmp($namaKecamatan, 'Wangon') === 0) {
                    $wangonRow2026 = [
                        'sapi_potong' => (int) $popSheet2026->getCell("D{$row}")->getValue(),
                        'sapi_perah' => (int) $popSheet2026->getCell("E{$row}")->getValue(),
                        'kambing' => (int) $popSheet2026->getCell("F{$row}")->getValue(),
                        'domba' => (int) $popSheet2026->getCell("G{$row}")->getValue(),
                        'ayam_potong' => (int) $popSheet2026->getCell("H{$row}")->getValue(),
                        'ayam_telur' => (int) $popSheet2026->getCell("I{$row}")->getValue(),
                        'total' => $rowTotal,
                    ];
                }
            }

            $this->assertSame(27, $kecamatanCount);
            $this->assertNotNull($wangonRow2026, 'Wangon row must exist in Populasi Ternak sheet.');

            // Verify Wangon 2026 Excel total against direct live database query
            $liveWangon2026 = (int) DB::table('populasi_ternak as pt')
                ->join('desa as d', 'd.id', '=', 'pt.desa_id')
                ->join('kecamatan as kc', 'kc.id', '=', 'd.kecamatan_id')
                ->where('pt.tahun', 2026)
                ->whereRaw('LOWER(kc.nama_kecamatan) = ?', ['wangon'])
                ->sum('pt.jumlah_total');

            $this->assertGreaterThan(0, $liveWangon2026);
            $this->assertSame($liveWangon2026, $wangonRow2026['total']);

            // Verify 2026 total population in Excel matches live DB
            $liveTotalPop2026 = (int) DB::table('populasi_ternak')
                ->where('tahun', 2026)
                ->sum('jumlah_total');
            $excelTotalPop2026 = (int) round((float) $popSheet2026->getCell('J32')->getCalculatedValue());
            $this->assertSame($liveTotalPop2026, $excelTotalPop2026);

            // Verify Ringkasan Eksekutif production KPIs match Produksi Peternakan sums and DinasAnalyticsService (incl. KAMBING_PERAH milk)
            $ringkasanSheet = $spreadsheet2026->getSheetByName('Ringkasan Eksekutif');
            $prodSheet = $spreadsheet2026->getSheetByName('Produksi Peternakan');
            $this->assertNotNull($ringkasanSheet);
            $this->assertNotNull($prodSheet);

            $this->assertSame('TOTAL BANYUMAS', $prodSheet->getCell('B32')->getValue());

            $excelSheetDaging = round((float) $prodSheet->getCell('D32')->getCalculatedValue(), 2);
            $excelSheetSusu = round((float) $prodSheet->getCell('E32')->getCalculatedValue(), 2);
            $excelSheetTelur = round((float) $prodSheet->getCell('F32')->getCalculatedValue(), 2);

            $ringkasanDaging = round((float) $ringkasanSheet->getCell('B10')->getValue(), 2);
            $ringkasanSusu = round((float) $ringkasanSheet->getCell('B11')->getValue(), 2);
            $ringkasanTelur = round((float) $ringkasanSheet->getCell('B12')->getValue(), 2);

            $metrics2026 = $analyticsService->getSummaryMetrics(2026);

            $liveProd = DB::table('produksi_ternak as pt')
                ->join('kategori_produksi as kp', 'kp.id', '=', 'pt.kategori_produksi_id')
                ->where('pt.tahun', 2026)
                ->select(
                    DB::raw("COALESCE(SUM(CASE WHEN LOWER(kp.nama) = 'daging' THEN pt.jumlah_produksi ELSE 0 END), 0) as total_daging"),
                    DB::raw("COALESCE(SUM(CASE WHEN LOWER(kp.nama) = 'susu' THEN pt.jumlah_produksi ELSE 0 END), 0) as total_susu"),
                    DB::raw("COALESCE(SUM(CASE WHEN LOWER(kp.nama) = 'telur' THEN pt.jumlah_produksi ELSE 0 END), 0) as total_telur")
                )
                ->first();

            $this->assertSame(round((float) $liveProd->total_daging, 2), $excelSheetDaging);
            $this->assertSame(round((float) $liveProd->total_susu, 2), $excelSheetSusu);
            $this->assertSame(round((float) $liveProd->total_telur, 2), $excelSheetTelur);

            $this->assertSame($excelSheetDaging, $ringkasanDaging);
            $this->assertSame($excelSheetSusu, $ringkasanSusu);
            $this->assertSame($excelSheetTelur, $ringkasanTelur);

            $this->assertSame($metrics2026['kpi']['produksi']['daging_kg'], $ringkasanDaging);
            $this->assertSame($metrics2026['kpi']['produksi']['susu_liter'], $ringkasanSusu);
            $this->assertSame($metrics2026['kpi']['produksi']['telur_butir'], $ringkasanTelur);

            // Verify multi-year ($tahun) filtering: Wangon 2024 vs Wangon 2026
            $popSheet2024 = $spreadsheet2024->getSheetByName('Populasi Ternak');
            $this->assertNotNull($popSheet2024);

            $wangonTotal2024 = null;
            for ($row = 5; $row <= 31; $row++) {
                if (strcasecmp((string) $popSheet2024->getCell("B{$row}")->getValue(), 'Wangon') === 0) {
                    $wangonTotal2024 = (int) $popSheet2024->getCell("J{$row}")->getValue();
                    break;
                }
            }

            $liveWangon2024 = (int) DB::table('populasi_ternak as pt')
                ->join('desa as d', 'd.id', '=', 'pt.desa_id')
                ->join('kecamatan as kc', 'kc.id', '=', 'd.kecamatan_id')
                ->where('pt.tahun', 2024)
                ->whereRaw('LOWER(kc.nama_kecamatan) = ?', ['wangon'])
                ->sum('pt.jumlah_total');

            $this->assertNotNull($wangonTotal2024);
            $this->assertSame($liveWangon2024, $wangonTotal2024);
            $this->assertNotSame(
                $wangonTotal2024,
                $wangonRow2026['total'],
                'Wangon 2024 and 2026 totals must differ, proving $tahun filtering is active.'
            );
        } finally {
            if ($excel2026Path !== null && is_file($excel2026Path)) {
                @unlink($excel2026Path);
            }
            if ($excel2024Path !== null && is_file($excel2024Path)) {
                @unlink($excel2024Path);
            }
        }
    }

    public function test_pdf_executive_report_includes_domba_ayam_petelur_production_kpis_and_page_2_appendix(): void
    {
        $reportService = app(ReportBuilderService::class);
        $analyticsService = app(DinasAnalyticsService::class);

        $pdfPath = null;
        $excelPath = null;

        try {
            $metrics = $analyticsService->getSummaryMetrics(2026);
            $kecData = $reportService->getKecamatanPopulationAndDiseaseSummary(2026);
            $prodData = $reportService->getKecamatanProductionSummary(2026);

            $renderMethod = new ReflectionMethod(ReportBuilderService::class, 'renderPdfTemplate');
            $renderMethod->setAccessible(true);

            /** @var string $html */
            $html = $renderMethod->invoke(
                $reportService,
                2026,
                'Tahun 2026 (Kumulatif)',
                $metrics,
                $kecData,
                $prodData
            );

            // Verify required PDF structure, headers, 6 KPIs, and Page 2 Production Appendix
            $this->assertStringContainsString('Domba', $html);
            $this->assertStringContainsString('Ayam Petelur', $html);
            $this->assertStringContainsString('colspan="7"', $html);
            $this->assertStringContainsString('TOTAL KAB. BANYUMAS', $html);
            $this->assertStringContainsString('Produksi Daging', $html);
            $this->assertStringContainsString('Produksi Susu', $html);
            $this->assertStringContainsString('Produksi Telur', $html);
            $this->assertStringContainsString('page-break-before: always', $html);
            $this->assertStringContainsString(
                'Lampiran: Rincian Produksi Peternakan per Kecamatan (Daging, Susu & Telur)',
                $html
            );

            // Cross-check PDF Page 1 KPIs, PDF Page 2 TOTAL KAB. BANYUMAS, and Excel sheets for 100% parity
            $excelPath = $reportService->exportExcel(2026);
            $spreadsheet = IOFactory::load($excelPath);

            $ringkasanSheet = $spreadsheet->getSheetByName('Ringkasan Eksekutif');
            $popSheet = $spreadsheet->getSheetByName('Populasi Ternak');
            $prodSheet = $spreadsheet->getSheetByName('Produksi Peternakan');

            $this->assertNotNull($ringkasanSheet);
            $this->assertNotNull($popSheet);
            $this->assertNotNull($prodSheet);

            $excelDaging = round((float) $prodSheet->getCell('D32')->getCalculatedValue(), 2);
            $excelSusu = round((float) $prodSheet->getCell('E32')->getCalculatedValue(), 2);
            $excelTelur = round((float) $prodSheet->getCell('F32')->getCalculatedValue(), 2);

            $this->assertSame(round((float) $ringkasanSheet->getCell('B10')->getValue(), 2), $excelDaging);
            $this->assertSame(round((float) $ringkasanSheet->getCell('B11')->getValue(), 2), $excelSusu);
            $this->assertSame(round((float) $ringkasanSheet->getCell('B12')->getValue(), 2), $excelTelur);

            $formattedDaging = number_format($excelDaging, 2);
            $formattedSusu = number_format($excelSusu, 2);
            $formattedTelur = number_format($excelTelur, 2);

            // Page 1 production KPI cards match Excel 100%
            $this->assertStringContainsString("<div class=\"kpi-val\">{$formattedDaging} Kg</div>", $html);
            $this->assertStringContainsString("<div class=\"kpi-val\">{$formattedSusu} Liter</div>", $html);
            $this->assertStringContainsString("<div class=\"kpi-val\">{$formattedTelur} Kg</div>", $html);

            // Page 2 appendix TOTAL KAB. BANYUMAS matches Page 1 KPIs & Excel 100%
            $expectedProdTotalRow = "<td style='text-align: right;'>{$formattedDaging}</td>"
                ."\n                <td style='text-align: right;'>{$formattedSusu}</td>"
                ."\n                <td style='text-align: right;'>{$formattedTelur}</td>";
            $this->assertStringContainsString($expectedProdTotalRow, $html);

            // Verify every kecamatan row (all 27 including Wangon) in PDF Page 1 & Page 2 matches Excel 100%
            for ($row = 5; $row <= 31; $row++) {
                $kecName = e((string) $popSheet->getCell("B{$row}")->getValue());
                $kecCode = e((string) $popSheet->getCell("C{$row}")->getValue());
                $sapiPotong = number_format((int) $popSheet->getCell("D{$row}")->getValue());
                $sapiPerah = number_format((int) $popSheet->getCell("E{$row}")->getValue());
                $kambing = number_format((int) $popSheet->getCell("F{$row}")->getValue());
                $domba = number_format((int) $popSheet->getCell("G{$row}")->getValue());
                $ayamPotong = number_format((int) $popSheet->getCell("H{$row}")->getValue());
                $ayamTelur = number_format((int) $popSheet->getCell("I{$row}")->getValue());
                $popTotal = number_format((int) $popSheet->getCell("J{$row}")->getValue());

                $expectedKecPopSnippet = "<td><strong>{$kecName}</strong></td>"
                    ."\n                <td style='text-align: center;'>{$kecCode}</td>"
                    ."\n                <td style='text-align: right;'>{$sapiPotong}</td>"
                    ."\n                <td style='text-align: right;'>{$sapiPerah}</td>"
                    ."\n                <td style='text-align: right;'>{$kambing}</td>"
                    ."\n                <td style='text-align: right;'>{$domba}</td>"
                    ."\n                <td style='text-align: right;'>{$ayamPotong}</td>"
                    ."\n                <td style='text-align: right;'>{$ayamTelur}</td>"
                    ."\n                <td style='text-align: right; font-weight: bold;'>{$popTotal}</td>";
                $this->assertStringContainsString(
                    $expectedKecPopSnippet,
                    $html,
                    "PDF Page 1 population row must match Excel for {$kecName}."
                );

                $prodKecName = e((string) $prodSheet->getCell("B{$row}")->getValue());
                $prodKecCode = e((string) $prodSheet->getCell("C{$row}")->getValue());
                $prodDaging = number_format((float) $prodSheet->getCell("D{$row}")->getValue(), 2);
                $prodSusu = number_format((float) $prodSheet->getCell("E{$row}")->getValue(), 2);
                $prodTelur = number_format((float) $prodSheet->getCell("F{$row}")->getValue(), 2);

                $expectedKecProdSnippet = "<td><strong>{$prodKecName}</strong></td>"
                    ."\n                <td style='text-align: center;'>{$prodKecCode}</td>"
                    ."\n                <td style='text-align: right;'>{$prodDaging}</td>"
                    ."\n                <td style='text-align: right;'>{$prodSusu}</td>"
                    ."\n                <td style='text-align: right;'>{$prodTelur}</td>";
                $this->assertStringContainsString(
                    $expectedKecProdSnippet,
                    $html,
                    "PDF Page 2 production row must match Excel for {$prodKecName}."
                );
            }

            // Page 1 population TOTAL KAB. BANYUMAS row matches Excel Populasi Ternak row 32 (D32:J32) 100%
            $expectedPopTotals = [];
            foreach (['D', 'E', 'F', 'G', 'H', 'I', 'J'] as $col) {
                $expectedPopTotals[$col] = number_format((int) round((float) $popSheet->getCell("{$col}32")->getCalculatedValue()));
            }

            $expectedPopTotalRow = "<td style='text-align: right;'>{$expectedPopTotals['D']}</td>"
                ."\n                <td style='text-align: right;'>{$expectedPopTotals['E']}</td>"
                ."\n                <td style='text-align: right;'>{$expectedPopTotals['F']}</td>"
                ."\n                <td style='text-align: right;'>{$expectedPopTotals['G']}</td>"
                ."\n                <td style='text-align: right;'>{$expectedPopTotals['H']}</td>"
                ."\n                <td style='text-align: right;'>{$expectedPopTotals['I']}</td>"
                ."\n                <td style='text-align: right;'>{$expectedPopTotals['J']}</td>";
            $this->assertStringContainsString($expectedPopTotalRow, $html);

            // Verify exportPdf(2026) produces a valid non-trivial %PDF- binary
            $pdfPath = $reportService->exportPdf(2026);
            $this->assertFileExists($pdfPath);
            $pdfBytes = file_get_contents($pdfPath);
            $this->assertIsString($pdfBytes);
            $this->assertGreaterThan(5000, strlen($pdfBytes));
            $this->assertStringStartsWith('%PDF-', $pdfBytes);
        } finally {
            if ($pdfPath !== null && is_file($pdfPath)) {
                @unlink($pdfPath);
            }
            if ($excelPath !== null && is_file($excelPath)) {
                @unlink($excelPath);
            }
        }
    }

    public function test_sanitize_cell_value_neutralizes_formula_injection_and_leading_whitespace(): void
    {
        $reportService = app(ReportBuilderService::class);
        $sanitizeMethod = new ReflectionMethod(ReportBuilderService::class, 'sanitizeCellValue');
        $sanitizeMethod->setAccessible(true);

        $dangerousPayloads = [
            '=1+1',
            ' =1+1',
            "\t=1",
            "\n@SUM(A1)",
            "\r+1",
            '-2+3',
            "\u{00A0}=1",
            '+cmd|/C calc',
            '@SUM(A1:A10)',
        ];

        foreach ($dangerousPayloads as $payload) {
            $sanitized = $sanitizeMethod->invoke($reportService, $payload);
            $this->assertSame(
                "'".$payload,
                $sanitized,
                'Formula payload must be prefixed with a single quote: '.json_encode($payload)
            );
        }

        $safeInputs = [
            'Wangon',
            'Cilongok',
            '33.02.01',
            'RPH Purwokerto - Aktif',
            '',
            42,
            12.34,
            null,
        ];

        foreach ($safeInputs as $safeInput) {
            $sanitized = $sanitizeMethod->invoke($reportService, $safeInput);
            $this->assertSame($safeInput, $sanitized);
        }
    }

    public function test_canonical_production_aggregation_and_telur_butir_key_are_consistent_across_services(): void
    {
        $analyticsService = app(DinasAnalyticsService::class);
        $reportService = app(ReportBuilderService::class);

        $metrics = $analyticsService->getSummaryMetrics(2026);
        $breakdown = $analyticsService->getProductionBreakdown(2026);
        $canonicalTotals = $analyticsService->getCanonicalProductionTotals(2026);
        $kecProdSummary = $reportService->getKecamatanProductionSummary(2026);

        $this->assertArrayHasKey('telur_butir', $metrics['kpi']['produksi']);
        $this->assertArrayNotHasKey('telur_kg', $metrics['kpi']['produksi']);

        $this->assertSame(round($canonicalTotals['daging'], 2), $metrics['kpi']['produksi']['daging_kg']);
        $this->assertSame(round($canonicalTotals['susu'], 2), $metrics['kpi']['produksi']['susu_liter']);
        $this->assertSame(round($canonicalTotals['telur'], 2), $metrics['kpi']['produksi']['telur_butir']);

        $this->assertSame($metrics['kpi']['produksi']['daging_kg'], $breakdown['Daging']['total']);
        $this->assertSame($metrics['kpi']['produksi']['susu_liter'], $breakdown['Susu']['total']);
        $this->assertSame($metrics['kpi']['produksi']['telur_butir'], $breakdown['Telur']['total']);

        $this->assertSame($metrics['kpi']['produksi']['daging_kg'], round((float) $kecProdSummary->sum('prod_daging'), 2));
        $this->assertSame($metrics['kpi']['produksi']['susu_liter'], round((float) $kecProdSummary->sum('prod_susu'), 2));
        $this->assertSame($metrics['kpi']['produksi']['telur_butir'], round((float) $kecProdSummary->sum('prod_telur'), 2));
    }

    public function test_invalidate_dashboard_caches_clears_payload_and_static_keys_without_tags(): void
    {
        Cache::put('gis_geojson_banyumas', ['cached' => true], 300);
        Cache::put('dinas_analytics_summary', ['cached' => true], 300);
        Cache::put('dinas_dashboard_payload_2026_all_SEMUA', ['cached' => true], 300);
        Cache::put('dinas_dashboard_payload_2026_1_all', ['cached' => true], 300);
        Cache::put('dinas_dashboard_payload_v2_2026_2_SAPI_POTONG', ['cached' => true], 300);
        Cache::put('dinas_dashboard_payload_v2_2026_all_ayam_telur', ['cached' => true], 300);
        Cache::put('unrelated_app_cache_key', ['keep' => true], 300);

        DinasAnalyticsService::invalidateDashboardCaches(2026, ['SAPI_POTONG', 'AYAM_TELUR']);

        $this->assertFalse(Cache::has('gis_geojson_banyumas'));
        $this->assertFalse(Cache::has('dinas_analytics_summary'));
        $this->assertFalse(Cache::has('dinas_dashboard_payload_2026_all_SEMUA'));
        $this->assertFalse(Cache::has('dinas_dashboard_payload_2026_1_all'));
        $this->assertFalse(Cache::has('dinas_dashboard_payload_v2_2026_2_SAPI_POTONG'));
        $this->assertFalse(Cache::has('dinas_dashboard_payload_v2_2026_all_ayam_telur'));
        $this->assertTrue(Cache::has('unrelated_app_cache_key'));

        Cache::forget('unrelated_app_cache_key');
    }
}
