<?php

namespace App\Services;

use App\Models\FasilitasRph;
use App\Models\Kecamatan;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ReportBuilderService
{
    protected DinasAnalyticsService $analyticsService;

    public function __construct(DinasAnalyticsService $analyticsService)
    {
        $this->analyticsService = $analyticsService;
    }

    /**
     * Single source of truth: rekapitulasi populasi ternak (7 komoditas -> 6 kolom + total)
     * dan kesehatan hewan (PMK, LSD, kasus aktif, status EWS) per 27 kecamatan,
     * difilter langsung berdasarkan tahun dan triwulan dengan ANSI SQL (PostgreSQL & SQLite).
     */
    public function getKecamatanPopulationAndDiseaseSummary(int $tahun, ?int $triwulan = null): Collection
    {
        $popQuery = DB::table('populasi_ternak as pt')
            ->join('desa as d', 'd.id', '=', 'pt.desa_id')
            ->join('komoditas as k', 'k.id', '=', 'pt.komoditas_id')
            ->where('pt.tahun', '=', $tahun);

        if ($triwulan !== null) {
            $popQuery->where('pt.triwulan', '=', $triwulan);
        }

        $populasiMap = $popQuery->groupBy('d.kecamatan_id')
            ->select(
                'd.kecamatan_id',
                DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'SAPI_POTONG' THEN pt.jumlah_total ELSE 0 END), 0) as pop_sapipotong"),
                DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'SAPI_PERAH' THEN pt.jumlah_total ELSE 0 END), 0) as pop_sapiperah"),
                DB::raw("COALESCE(SUM(CASE WHEN k.kode IN ('KAMBING', 'KAMBING_PERAH') THEN pt.jumlah_total ELSE 0 END), 0) as pop_kambing"),
                DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'DOMBA' THEN pt.jumlah_total ELSE 0 END), 0) as pop_domba"),
                DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'AYAM_POTONG' THEN pt.jumlah_total ELSE 0 END), 0) as pop_ayampotong"),
                DB::raw("COALESCE(SUM(CASE WHEN k.kode = 'AYAM_TELUR' THEN pt.jumlah_total ELSE 0 END), 0) as pop_ayamtelur"),
                DB::raw('COALESCE(SUM(pt.jumlah_total), 0) as pop_total')
            )
            ->get()
            ->keyBy('kecamatan_id');

        $kasusQuery = DB::table('kasus_penyakit as kp')
            ->join('desa as d', 'd.id', '=', 'kp.desa_id')
            ->join('penyakit as py', 'py.id', '=', 'kp.penyakit_id')
            ->where('kp.tahun', '=', $tahun);

        if ($triwulan !== null) {
            $kasusQuery->where('kp.triwulan', '=', $triwulan);
        }

        $kasusMap = $kasusQuery->groupBy('d.kecamatan_id')
            ->select(
                'd.kecamatan_id',
                DB::raw("COALESCE(SUM(CASE WHEN py.kode = 'PMK' THEN kp.kasus_positif ELSE 0 END), 0) as kasus_pmk"),
                DB::raw("COALESCE(SUM(CASE WHEN py.kode = 'LSD' THEN kp.kasus_positif ELSE 0 END), 0) as kasus_lsd"),
                DB::raw('COALESCE(SUM(kp.kasus_positif), 0) as kasus_total'),
                DB::raw('COALESCE(SUM(kp.kasus_aktif), 0) as kasus_aktif')
            )
            ->get()
            ->keyBy('kecamatan_id');

        $zonaQuery = DB::table('zona_snapshot_kecamatan')
            ->where('tahun', '=', $tahun);

        if ($triwulan !== null) {
            $zonaQuery->where('triwulan', '=', $triwulan);
        }

        $zonaMap = $zonaQuery->groupBy('kecamatan_id')
            ->select(
                'kecamatan_id',
                DB::raw("CASE
                    WHEN MAX(CASE WHEN status_zona = 'MERAH' THEN 1 ELSE 0 END) = 1 THEN 'MERAH'
                    WHEN MAX(CASE WHEN status_zona = 'KUNING' THEN 1 ELSE 0 END) = 1 THEN 'KUNING'
                    ELSE 'HIJAU'
                END as status_zona")
            )
            ->get()
            ->keyBy('kecamatan_id');

        return Kecamatan::orderBy('nama_kecamatan')
            ->get(['id', 'nama_kecamatan', 'kode_kecamatan'])
            ->map(function (Kecamatan $kec) use ($populasiMap, $kasusMap, $zonaMap) {
                $pop = $populasiMap->get($kec->id);
                $kasus = $kasusMap->get($kec->id);
                $zona = $zonaMap->get($kec->id);
                $kasusAktif = (int) ($kasus->kasus_aktif ?? 0);
                $statusZona = $zona->status_zona ?? ($kasusAktif > 5 ? 'MERAH' : ($kasusAktif > 0 ? 'KUNING' : 'HIJAU'));

                return (object) [
                    'kecamatan_id' => (int) $kec->id,
                    'wadmkc' => (string) $kec->nama_kecamatan,
                    'kdcpum' => (string) $kec->kode_kecamatan,
                    'pop_sapipotong' => (int) ($pop->pop_sapipotong ?? 0),
                    'pop_sapiperah' => (int) ($pop->pop_sapiperah ?? 0),
                    'pop_kambing' => (int) ($pop->pop_kambing ?? 0),
                    'pop_domba' => (int) ($pop->pop_domba ?? 0),
                    'pop_ayampotong' => (int) ($pop->pop_ayampotong ?? 0),
                    'pop_ayamtelur' => (int) ($pop->pop_ayamtelur ?? 0),
                    'pop_total' => (int) ($pop->pop_total ?? 0),
                    'kasus_pmk' => (int) ($kasus->kasus_pmk ?? 0),
                    'kasus_lsd' => (int) ($kasus->kasus_lsd ?? 0),
                    'kasus_total' => (int) ($kasus->kasus_total ?? 0),
                    'kasus_aktif' => $kasusAktif,
                    'status_zona' => $statusZona,
                ];
            });
    }

    /**
     * Single source of truth: rekapitulasi produksi peternakan (Daging, Susu, Telur)
     * per 27 kecamatan, difilter langsung berdasarkan tahun dan triwulan.
     */
    public function getKecamatanProductionSummary(int $tahun, ?int $triwulan = null): Collection
    {
        $prodQuery = DB::table('produksi_ternak as pt')
            ->join('desa as d', 'd.id', '=', 'pt.desa_id')
            ->join('kategori_produksi as kp', 'kp.id', '=', 'pt.kategori_produksi_id')
            ->join('komoditas as k', 'k.id', '=', 'pt.komoditas_id')
            ->where('pt.tahun', '=', $tahun);

        if ($triwulan !== null) {
            $prodQuery->where('pt.triwulan', '=', $triwulan);
        }

        $this->analyticsService->applyCanonicalProductionFilter($prodQuery, 'kp', 'k');

        $produksiMap = $prodQuery->groupBy('d.kecamatan_id')
            ->select(array_merge(
                ['d.kecamatan_id'],
                $this->analyticsService->canonicalProductionSumExpressions(
                    'pt',
                    'kp',
                    'k',
                    'prod_daging',
                    'prod_susu',
                    'prod_telur'
                )
            ))
            ->get()
            ->keyBy('kecamatan_id');

        return Kecamatan::orderBy('nama_kecamatan')
            ->get(['id', 'nama_kecamatan', 'kode_kecamatan'])
            ->map(function (Kecamatan $kec) use ($produksiMap) {
                $prodInfo = $produksiMap->get($kec->id);

                return (object) [
                    'kecamatan_id' => (int) $kec->id,
                    'wadmkc' => (string) $kec->nama_kecamatan,
                    'kdcpum' => (string) $kec->kode_kecamatan,
                    'prod_daging' => round((float) ($prodInfo->prod_daging ?? 0), 2),
                    'prod_susu' => round((float) ($prodInfo->prod_susu ?? 0), 2),
                    'prod_telur' => round((float) ($prodInfo->prod_telur ?? 0), 2),
                ];
            });
    }

    /**
     * a. Menghasilkan Berkas Excel Multi-Sheet Resmi (.xlsx)
     */
    public function exportExcel(int $tahun, ?int $triwulan = null): string
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->removeSheetByIndex(0); // Hapus sheet default kosong

        $kecSummary = $this->getKecamatanPopulationAndDiseaseSummary($tahun, $triwulan);
        $prodSummary = $this->getKecamatanProductionSummary($tahun, $triwulan);

        // 1. Sheet 1: Ringkasan Eksekutif
        $this->buildSheetRingkasan($spreadsheet, $tahun, $triwulan, $prodSummary);

        // 2. Sheet 2: Populasi Ternak (27 Kecamatan x 6 Komoditas)
        $this->buildSheetPopulasi($spreadsheet, $tahun, $triwulan, $kecSummary);

        // 3. Sheet 3: Produksi Peternakan (Daging, Susu, Telur)
        $this->buildSheetProduksi($spreadsheet, $tahun, $triwulan, $prodSummary);

        // 4. Sheet 4: Kesehatan Hewan & EWS
        $this->buildSheetKesehatan($spreadsheet, $tahun, $triwulan, $kecSummary);

        // 5. Sheet 5: Sebaran Fasilitas RPH
        $this->buildSheetRph($spreadsheet);

        // Simpan ke direktori storage/app/private/reports
        $dir = storage_path('app/private/reports');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $fileName = (string) Str::uuid().'.xlsx';
        $filePath = "{$dir}/{$fileName}";

        $writer = new Xlsx($spreadsheet);
        $writer->save($filePath);

        return $filePath;
    }

    /**
     * b. Menghasilkan Berkas PDF Resmi Orientasi Landscape
     */
    public function exportPdf(int $tahun, ?int $triwulan = null): string
    {
        $metrics = $this->analyticsService->getSummaryMetrics($tahun, $triwulan);
        $periodeLabel = $triwulan ? "Triwulan {$triwulan} Tahun {$tahun}" : "Tahun {$tahun} (Kumulatif)";

        // Data rekapitulasi 27 kecamatan (single source of truth terfilter tahun & triwulan)
        $kecData = $this->getKecamatanPopulationAndDiseaseSummary($tahun, $triwulan);
        $prodData = $this->getKecamatanProductionSummary($tahun, $triwulan);

        $html = $this->renderPdfTemplate($tahun, $periodeLabel, $metrics, $kecData, $prodData);

        $options = new Options;
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'Helvetica');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        $dir = storage_path('app/private/reports');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $fileName = (string) Str::uuid().'.pdf';
        $filePath = "{$dir}/{$fileName}";

        file_put_contents($filePath, $dompdf->output());

        return $filePath;
    }

    // -------------------------------------------------------------
    // BUILDER SHEET EXCEL
    // -------------------------------------------------------------

    protected function buildSheetRingkasan(Spreadsheet $spreadsheet, int $tahun, ?int $triwulan, ?Collection $prodSummary = null): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Ringkasan Eksekutif');

        $metrics = $this->analyticsService->getSummaryMetrics($tahun, $triwulan);
        $prodRows = $prodSummary ?? $this->getKecamatanProductionSummary($tahun, $triwulan);
        $totDaging = round((float) $prodRows->sum('prod_daging'), 2);
        $totSusu = round((float) $prodRows->sum('prod_susu'), 2);
        $totTelur = round((float) $prodRows->sum('prod_telur'), 2);

        $sheet->setCellValue('A1', 'PEMERINTAH KABUPATEN BANYUMAS');
        $sheet->setCellValue('A2', 'DINAS PERTANIAN DAN KETAHANAN PANGAN');
        $sheet->setCellValue('A3', 'RINGKASAN EKSEKUTIF STATISTIK PETERNAKAN & KESEHATAN HEWAN');
        $sheet->setCellValue('A4', 'Periode: '.($triwulan ? "Triwulan {$triwulan} Tahun {$tahun}" : "Tahun {$tahun}"));

        $sheet->getStyle('A1:A4')->getFont()->setBold(true);
        $sheet->getStyle('A1:A3')->getFont()->setSize(12);

        // KPI Box
        $sheet->setCellValue('A6', 'INDIKATOR KINERJA UTAMA (KPI)');
        $sheet->setCellValue('B6', 'NILAI CAPAIAN');
        $sheet->setCellValue('C6', 'SATUAN');
        $sheet->setCellValue('D6', 'CATATAN STRATEGIS');

        $kpiRows = [
            ['Total Populasi Ternak Besar (Sapi Potong & Perah)', $metrics['kpi']['populasi']['ternak_besar'], 'Ekor', 'Sentra di Sumbang, Kalibagor, Baturraden'],
            ['Total Populasi Ternak Kecil (Kambing & Domba)', $metrics['kpi']['populasi']['ternak_kecil'], 'Ekor', 'Sentra di Cilongok, Pekuncen, Somagede'],
            ['Total Unggas (Ayam Potong & Telur)', $metrics['kpi']['populasi']['unggas'], 'Ekor', 'Peternakan rakyat & kemitraan'],
            ['Total Produksi Daging', $totDaging, 'Kg', 'Berasal dari sapi potong, perah, kambing, domba, ayam'],
            ['Total Produksi Susu Segar', $totSusu, 'Liter', 'Sentra klaster sapi perah Baturraden & Pekuncen'],
            ['Total Produksi Telur', $totTelur, 'Kg', 'Berasal dari ayam ras petelur (layer)'],
            ['Kasus Aktif PMK', $metrics['kpi']['kesehatan_hewan']['pmk']['aktif'], 'Kasus', 'Dalam penanganan surveilans ketat'],
            ['Kasus Aktif LSD', $metrics['kpi']['kesehatan_hewan']['lsd']['aktif'], 'Kasus', 'Vaksinasi berkala dan biosekuriti kandang'],
            ['Jumlah Fasilitas RPH Aktif', $metrics['kpi']['fasilitas_rph']['total_aktif'], 'Unit', 'Kapasitas total '.$metrics['kpi']['fasilitas_rph']['kapasitas_harian_ekor'].' ekor/hari'],
        ];

        $r = 7;
        foreach ($kpiRows as $kpi) {
            $sheet->setCellValue("A{$r}", $kpi[0]);
            $sheet->setCellValue("B{$r}", $kpi[1]);
            $sheet->setCellValue("C{$r}", $kpi[2]);
            $sheet->setCellValue("D{$r}", $kpi[3]);
            $r++;
        }

        $this->styleTableHeader($sheet, 'A6:D6');
        $this->styleTableBorder($sheet, 'A6:D'.($r - 1));
        $this->autoFitColumns($sheet, ['A', 'B', 'C', 'D']);
    }

    protected function buildSheetPopulasi(Spreadsheet $spreadsheet, int $tahun, ?int $triwulan, ?Collection $kecSummary = null): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Populasi Ternak');

        $sheet->setCellValue('A1', 'REKAPITULASI POPULASI TERNAK 27 KECAMATAN');
        $sheet->setCellValue('A2', 'Tahun: '.$tahun.($triwulan ? " (Triwulan {$triwulan})" : ''));
        $sheet->getStyle('A1:A2')->getFont()->setBold(true);

        $headers = [
            'No', 'Nama Kecamatan', 'Kode BPS',
            'Sapi Potong (Ekor)', 'Sapi Perah (Ekor)', 'Kambing (Ekor)',
            'Domba (Ekor)', 'Ayam Potong (Ekor)', 'Ayam Telur (Ekor)',
            'Total Populasi (Ekor)',
        ];

        $sheet->fromArray($headers, null, 'A4');
        $this->styleTableHeader($sheet, 'A4:J4');

        $rows = $kecSummary ?? $this->getKecamatanPopulationAndDiseaseSummary($tahun, $triwulan);

        $r = 5;
        $no = 1;
        foreach ($rows as $item) {
            $sheet->setCellValue("A{$r}", $no++);
            $sheet->setCellValue("B{$r}", $this->sanitizeCellValue($item->wadmkc));
            $sheet->setCellValue("C{$r}", $this->sanitizeCellValue($item->kdcpum));
            $sheet->setCellValue("D{$r}", $item->pop_sapipotong);
            $sheet->setCellValue("E{$r}", $item->pop_sapiperah);
            $sheet->setCellValue("F{$r}", $item->pop_kambing);
            $sheet->setCellValue("G{$r}", $item->pop_domba);
            $sheet->setCellValue("H{$r}", $item->pop_ayampotong);
            $sheet->setCellValue("I{$r}", $item->pop_ayamtelur);
            $sheet->setCellValue("J{$r}", $item->pop_total);
            $r++;
        }

        // Total Row
        $sheet->setCellValue("B{$r}", 'TOTAL KAB. BANYUMAS');
        for ($col = 'D'; $col <= 'J'; $col++) {
            $sheet->setCellValue("{$col}{$r}", $r > 5 ? "=SUM({$col}5:{$col}".($r - 1).')' : 0);
        }
        $sheet->getStyle("A{$r}:J{$r}")->getFont()->setBold(true);

        $this->styleTableBorder($sheet, "A4:J{$r}");
        $this->autoFitColumns($sheet, range('A', 'J'));
    }

    protected function buildSheetProduksi(Spreadsheet $spreadsheet, int $tahun, ?int $triwulan, ?Collection $prodSummary = null): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Produksi Peternakan');

        $sheet->setCellValue('A1', 'REKAPITULASI HASIL PRODUKSI PETERNAKAN 27 KECAMATAN');
        $sheet->setCellValue('A2', 'Tahun: '.$tahun.($triwulan ? " (Triwulan {$triwulan})" : ''));
        $sheet->getStyle('A1:A2')->getFont()->setBold(true);

        $headers = ['No', 'Nama Kecamatan', 'Kode BPS', 'Produksi Daging (Kg)', 'Produksi Susu (Liter)', 'Produksi Telur (Kg/Butir)'];
        $sheet->fromArray($headers, null, 'A4');
        $this->styleTableHeader($sheet, 'A4:F4');

        $rows = $prodSummary ?? $this->getKecamatanProductionSummary($tahun, $triwulan);
        $r = 5;
        $no = 1;

        foreach ($rows as $item) {
            $sheet->setCellValue("A{$r}", $no++);
            $sheet->setCellValue("B{$r}", $this->sanitizeCellValue($item->wadmkc));
            $sheet->setCellValue("C{$r}", $this->sanitizeCellValue($item->kdcpum));
            $sheet->setCellValue("D{$r}", $item->prod_daging);
            $sheet->setCellValue("E{$r}", $item->prod_susu);
            $sheet->setCellValue("F{$r}", $item->prod_telur);
            $r++;
        }

        $sheet->setCellValue("B{$r}", 'TOTAL BANYUMAS');
        for ($col = 'D'; $col <= 'F'; $col++) {
            $sheet->setCellValue("{$col}{$r}", $r > 5 ? "=SUM({$col}5:{$col}".($r - 1).')' : 0);
        }
        $sheet->getStyle("A{$r}:F{$r}")->getFont()->setBold(true);

        $this->styleTableBorder($sheet, "A4:F{$r}");
        $this->autoFitColumns($sheet, range('A', 'F'));
    }

    protected function buildSheetKesehatan(Spreadsheet $spreadsheet, int $tahun, ?int $triwulan, ?Collection $kecSummary = null): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Kesehatan Hewan & EWS');

        $sheet->setCellValue('A1', 'REKAPITULASI SURVEILANS KESEHATAN HEWAN & STATUS ZONASI EWS');
        $sheet->setCellValue('A2', 'Tahun: '.$tahun.($triwulan ? " (Triwulan {$triwulan})" : ''));
        $sheet->getStyle('A1:A2')->getFont()->setBold(true);

        $headers = ['No', 'Nama Kecamatan', 'Kode BPS', 'Kasus PMK (Kasus)', 'Kasus LSD (Kasus)', 'Total Kasus', 'Kasus Aktif', 'Status Zonasi EWS'];
        $sheet->fromArray($headers, null, 'A4');
        $this->styleTableHeader($sheet, 'A4:H4');

        $rows = $kecSummary ?? $this->getKecamatanPopulationAndDiseaseSummary($tahun, $triwulan);

        $r = 5;
        $no = 1;
        foreach ($rows as $item) {
            $status = $item->status_zona ?? ($item->kasus_aktif > 5 ? 'MERAH' : ($item->kasus_aktif > 0 ? 'KUNING' : 'HIJAU'));
            $sheet->setCellValue("A{$r}", $no++);
            $sheet->setCellValue("B{$r}", $this->sanitizeCellValue($item->wadmkc));
            $sheet->setCellValue("C{$r}", $this->sanitizeCellValue($item->kdcpum));
            $sheet->setCellValue("D{$r}", $item->kasus_pmk);
            $sheet->setCellValue("E{$r}", $item->kasus_lsd);
            $sheet->setCellValue("F{$r}", $item->kasus_total);
            $sheet->setCellValue("G{$r}", $item->kasus_aktif);
            $sheet->setCellValue("H{$r}", $this->sanitizeCellValue($status));
            $r++;
        }

        $sheet->setCellValue("B{$r}", 'TOTAL BANYUMAS');
        for ($col = 'D'; $col <= 'G'; $col++) {
            $sheet->setCellValue("{$col}{$r}", $r > 5 ? "=SUM({$col}5:{$col}".($r - 1).')' : 0);
        }
        $sheet->getStyle("A{$r}:H{$r}")->getFont()->setBold(true);

        $this->styleTableBorder($sheet, "A4:H{$r}");
        $this->autoFitColumns($sheet, range('A', 'H'));
    }

    protected function buildSheetRph(Spreadsheet $spreadsheet): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Sebaran Fasilitas RPH');

        $sheet->setCellValue('A1', 'DAFTAR RUMAH POTONG HEWAN (RPH) KABUPATEN BANYUMAS');
        $sheet->getStyle('A1')->getFont()->setBold(true);

        $headers = ['No', 'Nama RPH', 'Kecamatan', 'Alamat Lengkap', 'Jenis Pengelola', 'Hewan Potong', 'Kapasitas (Ekor/Hari)', 'Status Operasional', 'Kontak'];
        $sheet->fromArray($headers, null, 'A3');
        $this->styleTableHeader($sheet, 'A3:I3');

        $rphs = FasilitasRph::with('kecamatan')->orderBy('nama_rph')->get();
        $r = 4;
        $no = 1;
        foreach ($rphs as $rph) {
            $sheet->setCellValue("A{$r}", $no++);
            $sheet->setCellValue("B{$r}", $this->sanitizeCellValue($rph->nama_rph));
            $sheet->setCellValue("C{$r}", $this->sanitizeCellValue($rph->kecamatan->nama_kecamatan ?? '-'));
            $sheet->setCellValue("D{$r}", $this->sanitizeCellValue($rph->alamat_lengkap));
            $sheet->setCellValue("E{$r}", $this->sanitizeCellValue($rph->jenis_pengelola));
            $sheet->setCellValue("F{$r}", $this->sanitizeCellValue($rph->jenis_hewan_potong));
            $sheet->setCellValue("G{$r}", $rph->kapasitas_potong_ekor_hari);
            $sheet->setCellValue("H{$r}", $this->sanitizeCellValue($rph->status_operasional));
            $sheet->setCellValue("I{$r}", $this->sanitizeCellValue($rph->nomor_kontak ?? '-'));
            $r++;
        }

        $this->styleTableBorder($sheet, 'A3:I'.($r - 1));
        $this->autoFitColumns($sheet, range('A', 'I'));
    }

    // -------------------------------------------------------------
    // TEMPLATE PDF
    // -------------------------------------------------------------

    protected function renderPdfTemplate(int $tahun, string $periode, array $metrics, $kecData, $prodData = []): string
    {
        $tableRows = '';
        $no = 1;
        $totSapiPotong = 0;
        $totSapiPerah = 0;
        $totKambing = 0;
        $totDomba = 0;
        $totAyamPotong = 0;
        $totAyamTelur = 0;
        $totPopulasi = 0;
        $totPmk = 0;
        $totLsd = 0;
        $totAktif = 0;

        foreach ($kecData as $row) {
            $sapiPotong = (int) $row->pop_sapipotong;
            $sapiPerah = (int) $row->pop_sapiperah;
            $kambing = (int) $row->pop_kambing;
            $domba = (int) $row->pop_domba;
            $ayamPotong = (int) $row->pop_ayampotong;
            $ayamTelur = (int) $row->pop_ayamtelur;
            $popTotal = (int) $row->pop_total;
            $kasusPmk = (int) $row->kasus_pmk;
            $kasusLsd = (int) $row->kasus_lsd;
            $kasusAktif = (int) $row->kasus_aktif;

            $totSapiPotong += $sapiPotong;
            $totSapiPerah += $sapiPerah;
            $totKambing += $kambing;
            $totDomba += $domba;
            $totAyamPotong += $ayamPotong;
            $totAyamTelur += $ayamTelur;
            $totPopulasi += $popTotal;
            $totPmk += $kasusPmk;
            $totLsd += $kasusLsd;
            $totAktif += $kasusAktif;

            $status = $row->status_zona ?? ($kasusAktif > 5 ? 'MERAH' : ($kasusAktif > 0 ? 'KUNING' : 'HIJAU'));
            $statusBg = match ($status) {
                'MERAH' => '#FF4D4D',
                'KUNING' => '#FFD166',
                default => '#06D6A0',
            };

            $escapedWadmkc = e($row->wadmkc);
            $escapedKdcpum = e((string) $row->kdcpum);
            $escapedStatus = e($status);

            $tableRows .= "
            <tr>
                <td style='text-align: center;'>{$no}</td>
                <td><strong>{$escapedWadmkc}</strong></td>
                <td style='text-align: center;'>{$escapedKdcpum}</td>
                <td style='text-align: right;'>".number_format($sapiPotong)."</td>
                <td style='text-align: right;'>".number_format($sapiPerah)."</td>
                <td style='text-align: right;'>".number_format($kambing)."</td>
                <td style='text-align: right;'>".number_format($domba)."</td>
                <td style='text-align: right;'>".number_format($ayamPotong)."</td>
                <td style='text-align: right;'>".number_format($ayamTelur)."</td>
                <td style='text-align: right; font-weight: bold;'>".number_format($popTotal).'</td>
                <td style=\'text-align: center; color: #D00;\'>'.number_format($kasusPmk).'</td>
                <td style=\'text-align: center; color: #D00;\'>'.number_format($kasusLsd).'</td>
                <td style=\'text-align: center; font-weight: bold;\'>'.number_format($kasusAktif)."</td>
                <td style='text-align: center; background-color: {$statusBg}; font-weight: bold; color: #000;'>{$escapedStatus}</td>
            </tr>";
            $no++;
        }

        $tableRows .= "
            <tr class='total-row'>
                <td colspan='3' style='text-align: center;'>TOTAL KAB. BANYUMAS</td>
                <td style='text-align: right;'>".number_format($totSapiPotong)."</td>
                <td style='text-align: right;'>".number_format($totSapiPerah)."</td>
                <td style='text-align: right;'>".number_format($totKambing)."</td>
                <td style='text-align: right;'>".number_format($totDomba)."</td>
                <td style='text-align: right;'>".number_format($totAyamPotong)."</td>
                <td style='text-align: right;'>".number_format($totAyamTelur)."</td>
                <td style='text-align: right;'>".number_format($totPopulasi)."</td>
                <td style='text-align: center; color: #D00;'>".number_format($totPmk)."</td>
                <td style='text-align: center; color: #D00;'>".number_format($totLsd)."</td>
                <td style='text-align: center;'>".number_format($totAktif)."</td>
                <td style='text-align: center;'>-</td>
            </tr>";

        $prodTableRows = '';
        $prodNo = 1;
        $totDaging = 0.0;
        $totSusu = 0.0;
        $totTelur = 0.0;

        foreach ($prodData as $prodRow) {
            $daging = (float) ($prodRow->prod_daging ?? 0);
            $susu = (float) ($prodRow->prod_susu ?? 0);
            $telur = (float) ($prodRow->prod_telur ?? 0);

            $totDaging += $daging;
            $totSusu += $susu;
            $totTelur += $telur;

            $escapedProdWadmkc = e((string) $prodRow->wadmkc);
            $escapedProdKdcpum = e((string) $prodRow->kdcpum);

            $prodTableRows .= "
            <tr>
                <td style='text-align: center;'>{$prodNo}</td>
                <td><strong>{$escapedProdWadmkc}</strong></td>
                <td style='text-align: center;'>{$escapedProdKdcpum}</td>
                <td style='text-align: right;'>".number_format($daging, 2)."</td>
                <td style='text-align: right;'>".number_format($susu, 2)."</td>
                <td style='text-align: right;'>".number_format($telur, 2).'</td>
            </tr>';
            $prodNo++;
        }

        $prodTableRows .= "
            <tr class='total-row'>
                <td colspan='3' style='text-align: center;'>TOTAL KAB. BANYUMAS</td>
                <td style='text-align: right;'>".number_format($totDaging, 2)."</td>
                <td style='text-align: right;'>".number_format($totSusu, 2)."</td>
                <td style='text-align: right;'>".number_format($totTelur, 2).'</td>
            </tr>';

        $escapedPeriode = e($periode);
        $valTernakBesar = e(number_format((float) ($metrics['kpi']['populasi']['ternak_besar'] ?? 0)));
        $valTernakKecil = e(number_format((float) ($metrics['kpi']['populasi']['ternak_kecil'] ?? 0)));
        $valKasusAktif = e(number_format((float) ($metrics['kpi']['kesehatan_hewan']['total_kasus_aktif'] ?? 0)));
        $valDagingKg = e(number_format($totDaging, 2));
        $valSusuLiter = e(number_format($totSusu, 2));
        $valTelurKg = e(number_format($totTelur, 2));

        return <<<HTML
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Laporan Statistik Peternakan Banyumas</title>
    <style>
        @page { margin: 7mm 9mm; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 8pt; color: #222; margin: 0; padding: 0; }
        .kop-table { width: 100%; border-bottom: 3px double #000; margin-bottom: 5px; padding-bottom: 3px; }
        .kop-table td { vertical-align: middle; }
        .instansi-header { text-align: center; }
        .instansi-header h3 { margin: 0; font-size: 11pt; text-transform: uppercase; letter-spacing: 1px; }
        .instansi-header h2 { margin: 1px 0; font-size: 13pt; text-transform: uppercase; }
        .instansi-header p { margin: 0; font-size: 7.5pt; color: #444; }
        .judul-laporan { text-align: center; margin: 4px 0 5px 0; }
        .judul-laporan h4 { margin: 0; font-size: 10pt; text-decoration: underline; text-transform: uppercase; }
        .judul-laporan span { font-size: 8pt; color: #555; }

        table.kpi-table { width: 100%; border-collapse: separate; border-spacing: 5px 3px; margin: 0 -5px 4px -5px; }
        table.kpi-table td { width: 33.33%; border: 1px solid #999; padding: 3px 6px; background: #F8F9FA; vertical-align: top; }
        .kpi-title { font-size: 6.5pt; color: #555; text-transform: uppercase; font-weight: bold; }
        .kpi-val { font-size: 10pt; font-weight: bold; color: #0E7490; margin-top: 1px; }

        table.data-table { width: 100%; border-collapse: collapse; margin-top: 3px; font-size: 7pt; line-height: 1.15; }
        table.data-table th, table.data-table td { border: 1px solid #777; padding: 2px 4px; }
        table.data-table th { background-color: #0E7490; color: #FFF; text-transform: uppercase; font-size: 6.5pt; }
        table.data-table tr.total-row td { background-color: #E2E8F0; font-weight: bold; }

        .ttd-table { width: 100%; margin-top: 10px; border: none; font-size: 8pt; page-break-inside: avoid; }
        .ttd-table td { border: none; }
    </style>
</head>
<body>
    <table class="kop-table">
        <tr>
            <td class="instansi-header">
                <h3>Pemerintah Kabupaten Banyumas</h3>
                <h2>Dinas Pertanian dan Ketahanan Pangan</h2>
                <p>Bidang Peternakan, Kesehatan Hewan dan Kesmavet</p>
                <p>Jl. Prof. Dr. Soeharso No. 45 Purwokerto 53114 | Telp: (0281) 684123 | dinpertankp@banyumaskab.go.id</p>
            </td>
        </tr>
    </table>

    <div class="judul-laporan">
        <h4>Laporan Rekapitulasi Statistik Peternakan dan Peringatan Dini Kesehatan Hewan</h4>
        <span>Periode Pelaporan: {$escapedPeriode}</span>
    </div>

    <table class="kpi-table">
        <tr>
            <td>
                <div class="kpi-title">Ternak Besar (Sapi)</div>
                <div class="kpi-val">{$valTernakBesar} Ekor</div>
            </td>
            <td>
                <div class="kpi-title">Ternak Kecil (Kambing/Domba)</div>
                <div class="kpi-val">{$valTernakKecil} Ekor</div>
            </td>
            <td>
                <div class="kpi-title">Kasus Aktif PMK & LSD</div>
                <div class="kpi-val" style="color: #D00;">{$valKasusAktif} Kasus</div>
            </td>
        </tr>
        <tr>
            <td>
                <div class="kpi-title">Produksi Daging</div>
                <div class="kpi-val">{$valDagingKg} Kg</div>
            </td>
            <td>
                <div class="kpi-title">Produksi Susu</div>
                <div class="kpi-val">{$valSusuLiter} Liter</div>
            </td>
            <td>
                <div class="kpi-title">Produksi Telur</div>
                <div class="kpi-val">{$valTelurKg} Kg</div>
            </td>
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                <th rowspan="2">No</th>
                <th rowspan="2">Kecamatan</th>
                <th rowspan="2">Kode</th>
                <th colspan="7">Populasi Ternak (Ekor)</th>
                <th colspan="3">Kesehatan Hewan (Kasus)</th>
                <th rowspan="2">Status EWS</th>
            </tr>
            <tr>
                <th>Sapi Potong</th>
                <th>Sapi Perah</th>
                <th>Kambing</th>
                <th>Domba</th>
                <th>Ayam Potong</th>
                <th>Ayam Petelur</th>
                <th>Total</th>
                <th>PMK</th>
                <th>LSD</th>
                <th>Aktif</th>
            </tr>
        </thead>
        <tbody>
            {$tableRows}
        </tbody>
    </table>

    <div style="page-break-before: always;">
        <div class="judul-laporan">
            <h4>Lampiran: Rincian Produksi Peternakan per Kecamatan (Daging, Susu & Telur)</h4>
            <span>Periode Pelaporan: {$escapedPeriode}</span>
        </div>

        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 5%;">No</th>
                    <th style="width: 28%;">Kecamatan</th>
                    <th style="width: 13%;">Kode</th>
                    <th style="width: 18%;">Produksi Daging (Kg)</th>
                    <th style="width: 18%;">Produksi Susu (Liter)</th>
                    <th style="width: 18%;">Produksi Telur (Kg)</th>
                </tr>
            </thead>
            <tbody>
                {$prodTableRows}
            </tbody>
        </table>

        <table class="ttd-table">
            <tr>
                <td style="width: 60%;"></td>
                <td style="width: 40%; text-align: center;">
                    Purwokerto, {$escapedPeriode}<br>
                    <strong>Kepala Bidang Peternakan, Keswan dan Kesmavet</strong><br>
                    Dinas Pertanian Kab. Banyumas<br><br><br><br><br>
                    <strong><u>Kusbiono Jumadi Rahman, S.Pt., M.Pt.</u></strong><br>
                    NIP. 19780505 201001 1 021
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
HTML;
    }

    /**
     * Prevent CSV / Excel formula injection (CWE-1236).
     * Prefix any cell string starting with leading control/whitespace followed by =, +, -, @
     * or starting with \t, \r, \n with a single quote.
     */
    public function sanitizeCellValue(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        if ($value !== '' && (in_array($value[0], ["\t", "\r", "\n"], true) || preg_match('/^[\s]*[=+\-@]/u', $value) === 1)) {
            return "'".$value;
        }

        return $value;
    }

    // -------------------------------------------------------------
    // HELPERS FORMAT STYLING
    // -------------------------------------------------------------

    protected function styleTableHeader($sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0E7490']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
    }

    protected function styleTableBorder($sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CCCCCC']],
            ],
        ]);
    }

    protected function autoFitColumns($sheet, array $columns): void
    {
        foreach ($columns as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
    }
}
