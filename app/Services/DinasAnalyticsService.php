<?php

namespace App\Services;

use App\Models\KasusPenyakit;
use App\Models\PopulasiTernak;
use App\Models\ThematicInterval;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class DinasAnalyticsService
{
    public const TELUR_COMMODITY_CODES = ['AYAM_TELUR'];

    public const SUSU_COMMODITY_CODES = ['SAPI_PERAH', 'KAMBING', 'KAMBING_PERAH', 'DOMBA'];

    public const DEFAULT_KOMODITAS_CODES = [
        'SAPI_POTONG',
        'SAPI_PERAH',
        'KAMBING',
        'KAMBING_PERAH',
        'DOMBA',
        'AYAM_POTONG',
        'AYAM_TELUR',
    ];

    public const CACHE_KEY_AVAILABLE_YEARS = 'dinas_available_years_v1';

    public const CACHE_KEY_PUBLIC_MAP = 'public_peta_kualitatif_v1';

    public const CACHE_KEY_PUBLIC_MAP_REGISTRY = 'public_peta_kualitatif_v1_keys';

    public const CACHE_KEY_PUBLIC_KOMODITAS = 'public_peta_kualitatif_komoditas_allowlist_v1';

    public const PUBLIC_KOMODITAS_BASE_ALLOWLIST = [
        'all',
        'semua',
        'besar',
        'kecil',
        'unggas',
        'ayam_petelur',
        'ayam_broiler',
        'sapi_potong',
        'sapi_perah',
        'kambing',
        'kambing_perah',
        'domba',
        'ayam_potong',
        'ayam_telur',
    ];

    public const STATIC_CACHE_KEYS = [
        'gis_geojson_banyumas',
        'gis_summary',
        'gis_thematic_intervals',
        self::CACHE_KEY_PUBLIC_MAP,
        self::CACHE_KEY_PUBLIC_KOMODITAS,
        'dinas_analytics_summary',
        'dinas_carrying_capacity_summary',
        'carrying_capacity_factors',
        self::CACHE_KEY_AVAILABLE_YEARS,
    ];

    /**
     * Palet Token Warna Choropleth DESIGN_RULE.md (Cyber-Green & Neon Spectrum)
     */
    public const CHOROPLETH_PALETTE = [
        1 => ['label' => 'Sangat Rendah', 'hex' => '#14535E', 'class' => 'choro-q1'],
        2 => ['label' => 'Rendah',        'hex' => '#0E7490', 'class' => 'choro-q2'],
        3 => ['label' => 'Sedang',        'hex' => '#06B6D4', 'class' => 'choro-q3'],
        4 => ['label' => 'Tinggi',        'hex' => '#19F5D4', 'class' => 'choro-q4'],
        5 => ['label' => 'Sangat Tinggi', 'hex' => '#39FF14', 'class' => 'choro-q5'],
    ];

    /**
     * a. Menghitung Kartu Ringkasan Metrik / KPI Cards Pimpinan Dinas
     */
    public function getSummaryMetrics(int $tahun, ?int $triwulan = null): array
    {
        // 1. Populasi Ternak Berdasarkan Kelompok
        $populasiQuery = PopulasiTernak::query()->where('tahun', $tahun);
        if ($triwulan !== null) {
            $populasiQuery->where('triwulan', $triwulan);
        }

        $populasiByKelompok = (clone $populasiQuery)
            ->join('komoditas', 'komoditas.id', '=', 'populasi_ternak.komoditas_id')
            ->select('komoditas.kelompok', DB::raw('SUM(populasi_ternak.jumlah_total) as total'))
            ->groupBy('komoditas.kelompok')
            ->pluck('total', 'kelompok')
            ->toArray();

        $totalTernakBesar = (int) ($populasiByKelompok['Ternak Besar'] ?? 0);
        $totalTernakKecil = (int) ($populasiByKelompok['Ternak Kecil'] ?? 0);
        $totalUnggas = (int) ($populasiByKelompok['Unggas'] ?? 0);
        $totalSemuaTernak = $totalTernakBesar + $totalTernakKecil + $totalUnggas;

        // 2. Produksi Ternak Sesuai Ketentuan Bisnis
        $prodTotals = $this->getCanonicalProductionTotals($tahun, $triwulan);

        $totalProduksiTelur = $prodTotals['telur'];
        $totalProduksiSusu = $prodTotals['susu'];
        $totalProduksiDaging = $prodTotals['daging'];

        // 3. Kasus Kesehatan Hewan & Wabah (PMK & LSD)
        $kasusQuery = KasusPenyakit::query()->where('tahun', $tahun);
        if ($triwulan !== null) {
            $kasusQuery->where('triwulan', $triwulan);
        }

        $kasusPerPenyakit = (clone $kasusQuery)
            ->join('penyakit', 'penyakit.id', '=', 'kasus_penyakit.penyakit_id')
            ->select(
                'penyakit.kode',
                DB::raw('SUM(kasus_penyakit.kasus_suspek) as total_suspek'),
                DB::raw('SUM(kasus_penyakit.kasus_positif) as total_positif'),
                DB::raw('SUM(kasus_penyakit.kasus_sembuh) as total_sembuh'),
                DB::raw('SUM(kasus_penyakit.kasus_mati) as total_mati'),
                DB::raw('SUM(kasus_penyakit.potong_bersyarat) as total_potong'),
                DB::raw('SUM(kasus_penyakit.kasus_aktif) as total_aktif')
            )
            ->groupBy('penyakit.kode')
            ->get()
            ->keyBy('kode');

        $pmkStat = $kasusPerPenyakit->get('PMK');
        $lsdStat = $kasusPerPenyakit->get('LSD');

        $totalKasusAktifPmk = (int) ($pmkStat->total_aktif ?? 0);
        $totalKasusAktifLsd = (int) ($lsdStat->total_aktif ?? 0);
        $totalSemuaKasusAktif = $totalKasusAktifPmk + $totalKasusAktifLsd;

        // 4. Rumah Potong Hewan (RPH)
        $rphAgg = DB::table('fasilitas_rph')
            ->where('tipe_fasilitas', 'RPH')
            ->where('status_operasional', 'Aktif')
            ->select(
                DB::raw('COUNT(*) as total_aktif'),
                DB::raw('COALESCE(SUM(kapasitas_potong_ekor_hari), 0) as total_kapasitas')
            )
            ->first();

        $totalRphAktif = (int) ($rphAgg->total_aktif ?? 0);
        $totalKapasitasPotongHarian = (int) ($rphAgg->total_kapasitas ?? 0);

        // 5. Hitung Pertumbuhan (Growth Rate) Terhadap Triwulan Sebelumnya
        $growth = $this->calculateGrowthRate($tahun, $triwulan, $totalSemuaTernak, $totalProduksiDaging + $totalProduksiTelur + $totalProduksiSusu);

        return [
            'periode' => [
                'tahun' => $tahun,
                'triwulan' => $triwulan,
                'label' => $triwulan ? "Triwulan {$triwulan} - {$tahun}" : "Tahun {$tahun} (Kumulatif)",
            ],
            'kpi' => [
                'populasi' => [
                    'total' => $totalSemuaTernak,
                    'ternak_besar' => $totalTernakBesar,
                    'ternak_kecil' => $totalTernakKecil,
                    'unggas' => $totalUnggas,
                    'growth_pct' => $growth['populasi'],
                ],
                'produksi' => [
                    'daging_kg' => round($totalProduksiDaging, 2),
                    'susu_liter' => round($totalProduksiSusu, 2),
                    'telur_butir' => round($totalProduksiTelur, 2),
                    'growth_pct' => $growth['produksi'],
                ],
                'kesehatan_hewan' => [
                    'total_kasus_aktif' => $totalSemuaKasusAktif,
                    'pmk' => [
                        'aktif' => $totalKasusAktifPmk,
                        'suspek' => (int) ($pmkStat->total_suspek ?? 0),
                        'positif' => (int) ($pmkStat->total_positif ?? 0),
                        'sembuh' => (int) ($pmkStat->total_sembuh ?? 0),
                        'mati' => (int) ($pmkStat->total_mati ?? 0),
                    ],
                    'lsd' => [
                        'aktif' => $totalKasusAktifLsd,
                        'suspek' => (int) ($lsdStat->total_suspek ?? 0),
                        'positif' => (int) ($lsdStat->total_positif ?? 0),
                        'sembuh' => (int) ($lsdStat->total_sembuh ?? 0),
                        'mati' => (int) ($lsdStat->total_mati ?? 0),
                    ],
                ],
                'fasilitas_rph' => [
                    'total_aktif' => $totalRphAktif,
                    'kapasitas_harian_ekor' => $totalKapasitasPotongHarian,
                ],
            ],
        ];
    }

    /**
     * b. Menghitung Top 5 dan Bottom 5 Kecamatan Berdasarkan Populasi Tertentu
     */
    public function getCommodityRankings(int $tahun, ?int $triwulan = null, string $komoditasKode = 'SAPI_POTONG', int $limit = 5): array
    {
        $normalizedKode = strtoupper(trim($komoditasKode));
        $isAll = in_array($normalizedKode, ['SEMUA', 'ALL', ''], true);

        $query = DB::table('kecamatan')
            ->join('desa', 'desa.kecamatan_id', '=', 'kecamatan.id')
            ->join('populasi_ternak', 'populasi_ternak.desa_id', '=', 'desa.id');

        if (! $isAll) {
            $query->join('komoditas', 'komoditas.id', '=', 'populasi_ternak.komoditas_id')
                ->where('komoditas.kode', $normalizedKode);
        }

        $query->where('populasi_ternak.tahun', $tahun);

        if ($triwulan !== null) {
            $query->where('populasi_ternak.triwulan', $triwulan);
        }

        $ranked = $query
            ->select(
                'kecamatan.id as kecamatan_id',
                'kecamatan.kode_kecamatan',
                'kecamatan.nama_kecamatan',
                DB::raw('COALESCE(SUM(populasi_ternak.jumlah_total), 0) as total_populasi'),
                DB::raw('COALESCE(SUM(populasi_ternak.jumlah_jantan), 0) as jantan'),
                DB::raw('COALESCE(SUM(populasi_ternak.jumlah_betina), 0) as betina')
            )
            ->groupBy('kecamatan.id', 'kecamatan.kode_kecamatan', 'kecamatan.nama_kecamatan')
            ->orderByDesc('total_populasi')
            ->get();

        $top = $ranked->take($limit)->values()->map(fn ($item, $idx) => [
            'rank' => $idx + 1,
            'nama_kecamatan' => $item->nama_kecamatan,
            'kode_kecamatan' => $item->kode_kecamatan,
            'total' => (int) $item->total_populasi,
            'jantan' => (int) $item->jantan,
            'betina' => (int) $item->betina,
        ]);

        $bottom = $ranked->sortBy('total_populasi')->take($limit)->values()->map(fn ($item, $idx) => [
            'rank' => $idx + 1,
            'nama_kecamatan' => $item->nama_kecamatan,
            'kode_kecamatan' => $item->kode_kecamatan,
            'total' => (int) $item->total_populasi,
            'jantan' => (int) $item->jantan,
            'betina' => (int) $item->betina,
        ]);

        return [
            'komoditas' => $komoditasKode,
            'tahun' => $tahun,
            'triwulan' => $triwulan,
            'top' => $top,
            'bottom' => $bottom,
        ];
    }

    /**
     * c. Breakdown Produksi Berdasarkan Komoditas untuk Donut Chart
     */
    public function getProductionBreakdown(int $tahun, ?int $triwulan = null): array
    {
        $query = DB::table('produksi_ternak')
            ->join('kategori_produksi', 'kategori_produksi.id', '=', 'produksi_ternak.kategori_produksi_id')
            ->join('komoditas', 'komoditas.id', '=', 'produksi_ternak.komoditas_id')
            ->where('produksi_ternak.tahun', $tahun);

        if ($triwulan !== null) {
            $query->where('produksi_ternak.triwulan', $triwulan);
        }

        $this->applyCanonicalProductionFilter($query, 'kategori_produksi', 'komoditas');

        $rows = $query
            ->select(
                'kategori_produksi.nama as kategori',
                'kategori_produksi.satuan',
                'komoditas.kode as komoditas_kode',
                'komoditas.nama as komoditas_nama',
                DB::raw('SUM(produksi_ternak.jumlah_produksi) as jumlah')
            )
            ->groupBy('kategori_produksi.nama', 'kategori_produksi.satuan', 'komoditas.kode', 'komoditas.nama')
            ->get();

        $result = [
            'Daging' => ['satuan' => 'kg', 'total' => 0.0, 'items' => []],
            'Susu' => ['satuan' => 'liter', 'total' => 0.0, 'items' => []],
            'Telur' => ['satuan' => 'butir/kg', 'total' => 0.0, 'items' => []],
        ];

        foreach ($rows as $row) {
            $kat = $row->kategori;
            if (! isset($result[$kat])) {
                continue;
            }

            if (! $this->isCanonicalProductionCategory($kat, (string) $row->komoditas_kode)) {
                continue;
            }

            $val = (float) $row->jumlah;
            $result[$kat]['total'] += $val;
            $result[$kat]['items'][] = [
                'kode' => $row->komoditas_kode,
                'nama' => $row->komoditas_nama,
                'jumlah' => round($val, 2),
            ];
        }

        // Hitung proporsi persentase untuk Donut Chart
        foreach ($result as $kat => &$data) {
            $total = $data['total'];
            foreach ($data['items'] as &$item) {
                $item['persentase'] = $total > 0 ? round(($item['jumlah'] / $total) * 100, 1) : 0.0;
            }
            $data['total'] = round($data['total'], 2);
        }

        return $result;
    }

    /**
     * d. Data Historis Tren Triwulan PMK & LSD untuk Multi-Line Chart
     */
    public function getDiseaseTrends(int $tahun): array
    {
        $rows = DB::table('kasus_penyakit')
            ->join('penyakit', 'penyakit.id', '=', 'kasus_penyakit.penyakit_id')
            ->where('kasus_penyakit.tahun', $tahun)
            ->select(
                'kasus_penyakit.triwulan',
                'penyakit.kode as penyakit_kode',
                DB::raw('SUM(kasus_penyakit.kasus_positif) as positif'),
                DB::raw('SUM(kasus_penyakit.kasus_sembuh) as sembuh'),
                DB::raw('SUM(kasus_penyakit.kasus_mati) as mati'),
                DB::raw('SUM(kasus_penyakit.kasus_aktif) as aktif')
            )
            ->groupBy('kasus_penyakit.triwulan', 'penyakit.kode')
            ->orderBy('kasus_penyakit.triwulan')
            ->get();

        $triwulans = [1, 2, 3, 4];
        $trends = [
            'PMK' => [],
            'LSD' => [],
        ];

        foreach (['PMK', 'LSD'] as $pk) {
            foreach ($triwulans as $tw) {
                $match = $rows->first(fn ($r) => $r->penyakit_kode === $pk && $r->triwulan == $tw);
                $trends[$pk][] = [
                    'triwulan' => $tw,
                    'label' => "TW {$tw}",
                    'positif' => (int) ($match->positif ?? 0),
                    'sembuh' => (int) ($match->sembuh ?? 0),
                    'mati' => (int) ($match->mati ?? 0),
                    'aktif' => (int) ($match->aktif ?? 0),
                ];
            }
        }

        return [
            'tahun' => $tahun,
            'categories' => ['TW 1', 'TW 2', 'TW 3', 'TW 4'],
            'series' => $trends,
        ];
    }

    /**
     * e. Algoritma Klasifikasi 5 Kelas Interval Warna Choropleth DESIGN_RULE.md
     */
    public function calculateChoroplethIntervals(int $tahun, ?int $triwulan = null, string $komoditasKode = 'SAPI_POTONG'): array
    {
        $normalizedKode = strtoupper(trim($komoditasKode));
        $isAll = in_array($normalizedKode, ['SEMUA', 'ALL', ''], true);

        $query = DB::table('kecamatan')
            ->leftJoin('desa', 'desa.kecamatan_id', '=', 'kecamatan.id')
            ->leftJoin('populasi_ternak', function ($join) use ($tahun, $triwulan) {
                $join->on('populasi_ternak.desa_id', '=', 'desa.id')
                    ->where('populasi_ternak.tahun', '=', $tahun);
                if ($triwulan !== null) {
                    $join->where('populasi_ternak.triwulan', '=', $triwulan);
                }
            });

        if (! $isAll) {
            $query->leftJoin('komoditas', function ($join) use ($normalizedKode) {
                $join->on('komoditas.id', '=', 'populasi_ternak.komoditas_id')
                    ->where('komoditas.kode', '=', $normalizedKode);
            })
                ->select(
                    'kecamatan.id as kecamatan_id',
                    'kecamatan.kode_kecamatan',
                    'kecamatan.nama_kecamatan',
                    DB::raw('COALESCE(SUM(CASE WHEN komoditas.id IS NOT NULL THEN populasi_ternak.jumlah_total ELSE 0 END), 0) as nilai')
                );
        } else {
            $query->select(
                'kecamatan.id as kecamatan_id',
                'kecamatan.kode_kecamatan',
                'kecamatan.nama_kecamatan',
                DB::raw('COALESCE(SUM(populasi_ternak.jumlah_total), 0) as nilai')
            );
        }

        $query = $query
            ->groupBy('kecamatan.id', 'kecamatan.kode_kecamatan', 'kecamatan.nama_kecamatan')
            ->get();

        $values = $query->pluck('nilai')->map(fn ($v) => (float) $v)->sort()->values()->toArray();
        $minVal = ! empty($values) ? min($values) : 0;
        $maxVal = ! empty($values) ? max($values) : 0;

        $activeIntervals = $this->getActiveThematicIntervals('populasi');

        if (! empty($activeIntervals)) {
            usort($activeIntervals, static fn (array $a, array $b): int => (int) $a['tier'] <=> (int) $b['tier']);

            $intervals = [];
            $legend = [];
            foreach ($activeIntervals as $tierItem) {
                $tierNum = (int) $tierItem['tier'];
                if ($tierItem['max_value'] !== null) {
                    $intervals[] = (float) $tierItem['max_value'];
                }
                $legend[$tierNum] = [
                    'label' => (string) $tierItem['label'],
                    'hex' => (string) $tierItem['color_hex'],
                    'class' => self::CHOROPLETH_PALETTE[$tierNum]['class'] ?? "choro-q{$tierNum}",
                    'min_value' => (float) $tierItem['min_value'],
                    'max_value' => $tierItem['max_value'] !== null ? (float) $tierItem['max_value'] : null,
                ];
            }

            $classified = $query->map(function ($item) use ($activeIntervals) {
                $val = (float) $item->nilai;
                $matched = $this->matchThematicTier($val, $activeIntervals);
                $tierNum = (int) $matched['tier'];

                return [
                    'kecamatan_id' => $item->kecamatan_id,
                    'kode_kecamatan' => $item->kode_kecamatan,
                    'nama_kecamatan' => $item->nama_kecamatan,
                    'nilai' => (int) $val,
                    'class_tier' => $tierNum,
                    'color_hex' => (string) $matched['color_hex'],
                    'color_class' => self::CHOROPLETH_PALETTE[$tierNum]['class'] ?? "choro-q{$tierNum}",
                    'label' => (string) $matched['label'],
                ];
            });

            return [
                'komoditas' => $komoditasKode,
                'tahun' => $tahun,
                'triwulan' => $triwulan,
                'min' => (int) $minVal,
                'max' => (int) $maxVal,
                'intervals' => $intervals,
                'legend' => $legend,
                'data' => $classified,
            ];
        }

        // Fallback: tentukan batas 5 kelas interval kuantil apabila interval kategori kosong
        $intervals = $this->computeQuintileThresholds($values, $minVal, $maxVal);

        $classified = $query->map(function ($item) use ($intervals) {
            $val = (float) $item->nilai;
            $class = 1;

            if ($val > $intervals[3]) {
                $class = 5;
            } elseif ($val > $intervals[2]) {
                $class = 4;
            } elseif ($val > $intervals[1]) {
                $class = 3;
            } elseif ($val > $intervals[0]) {
                $class = 2;
            } else {
                $class = 1;
            }

            $palette = self::CHOROPLETH_PALETTE[$class];

            return [
                'kecamatan_id' => $item->kecamatan_id,
                'kode_kecamatan' => $item->kode_kecamatan,
                'nama_kecamatan' => $item->nama_kecamatan,
                'nilai' => (int) $val,
                'class_tier' => $class,
                'color_hex' => $palette['hex'],
                'color_class' => $palette['class'],
                'label' => $palette['label'],
            ];
        });

        return [
            'komoditas' => $komoditasKode,
            'tahun' => $tahun,
            'triwulan' => $triwulan,
            'min' => (int) $minVal,
            'max' => (int) $maxVal,
            'intervals' => $intervals,
            'legend' => self::CHOROPLETH_PALETTE,
            'data' => $classified,
        ];
    }

    /**
     * Ambil interval tematik GIS aktif dari cache/DB dengan fallback 5-tier Forest Intelligence.
     *
     * @return list<array{id: int, kategori: string, tier: int, label: string, min_value: float, max_value: float|null, color_hex: string, satuan: string, calculation_mode: string, is_active: bool}>
     */
    public function getActiveThematicIntervals(?string $kategori = null): array
    {
        $all = Cache::remember('gis_thematic_intervals', 300, function (): array {
            $defaults = self::getDefaultThematicIntervals();

            try {
                if (Schema::hasTable('thematic_intervals')) {
                    $rows = ThematicInterval::query()
                        ->where('is_active', true)
                        ->orderBy('kategori')
                        ->orderBy('tier')
                        ->get();

                    if ($rows->isNotEmpty()) {
                        $dbIntervals = $rows->map(static fn (ThematicInterval $row): array => [
                            'id' => (int) $row->id,
                            'kategori' => (string) $row->kategori,
                            'tier' => (int) $row->tier,
                            'label' => (string) $row->label,
                            'min_value' => (float) $row->min_value,
                            'max_value' => $row->max_value !== null ? (float) $row->max_value : null,
                            'color_hex' => (string) $row->color_hex,
                            'satuan' => (string) $row->satuan,
                            'calculation_mode' => (string) ($row->calculation_mode ?? 'manual'),
                            'is_active' => (bool) $row->is_active,
                        ])->values()->all();

                        $presentCategories = array_flip(array_unique(array_column($dbIntervals, 'kategori')));
                        $missingDefaults = array_values(array_filter(
                            $defaults,
                            static fn (array $item): bool => ! isset($presentCategories[$item['kategori']])
                        ));

                        return array_merge($dbIntervals, $missingDefaults);
                    }
                }
            } catch (Throwable) {
                // Fallback ke default 5-tier bila query gagal atau tabel belum tersedia
            }

            return $defaults;
        });

        if ($kategori !== null) {
            return array_values(array_filter(
                $all,
                static fn (array $item): bool => $item['kategori'] === $kategori
            ));
        }

        return $all;
    }

    /**
     * Baseline 5-tier Forest Intelligence thematic intervals matching SystemGovernanceSeeder.
     *
     * @return list<array{id: int, kategori: string, tier: int, label: string, min_value: float, max_value: float|null, color_hex: string, satuan: string, calculation_mode: string, is_active: bool}>
     */
    public static function getDefaultThematicIntervals(): array
    {
        return [
            ['id' => 1, 'kategori' => 'populasi', 'tier' => 1, 'label' => 'Sangat Rendah', 'min_value' => 0.0, 'max_value' => 500.0, 'color_hex' => '#064B50', 'satuan' => 'ekor', 'calculation_mode' => 'manual', 'is_active' => true],
            ['id' => 2, 'kategori' => 'populasi', 'tier' => 2, 'label' => 'Rendah', 'min_value' => 501.0, 'max_value' => 2000.0, 'color_hex' => '#08736B', 'satuan' => 'ekor', 'calculation_mode' => 'manual', 'is_active' => true],
            ['id' => 3, 'kategori' => 'populasi', 'tier' => 3, 'label' => 'Sedang', 'min_value' => 2001.0, 'max_value' => 5000.0, 'color_hex' => '#159B78', 'satuan' => 'ekor', 'calculation_mode' => 'manual', 'is_active' => true],
            ['id' => 4, 'kategori' => 'populasi', 'tier' => 4, 'label' => 'Tinggi', 'min_value' => 5001.0, 'max_value' => 15000.0, 'color_hex' => '#36C99B', 'satuan' => 'ekor', 'calculation_mode' => 'manual', 'is_active' => true],
            ['id' => 5, 'kategori' => 'populasi', 'tier' => 5, 'label' => 'Sangat Tinggi', 'min_value' => 15001.0, 'max_value' => null, 'color_hex' => '#75E6C5', 'satuan' => 'ekor', 'calculation_mode' => 'manual', 'is_active' => true],

            ['id' => 6, 'kategori' => 'produksi', 'tier' => 1, 'label' => 'Sangat Rendah', 'min_value' => 0.0, 'max_value' => 1000.0, 'color_hex' => '#064B50', 'satuan' => 'kg', 'calculation_mode' => 'manual', 'is_active' => true],
            ['id' => 7, 'kategori' => 'produksi', 'tier' => 2, 'label' => 'Rendah', 'min_value' => 1001.0, 'max_value' => 5000.0, 'color_hex' => '#08736B', 'satuan' => 'kg', 'calculation_mode' => 'manual', 'is_active' => true],
            ['id' => 8, 'kategori' => 'produksi', 'tier' => 3, 'label' => 'Sedang', 'min_value' => 5001.0, 'max_value' => 20000.0, 'color_hex' => '#159B78', 'satuan' => 'kg', 'calculation_mode' => 'manual', 'is_active' => true],
            ['id' => 9, 'kategori' => 'produksi', 'tier' => 4, 'label' => 'Tinggi', 'min_value' => 20001.0, 'max_value' => 50000.0, 'color_hex' => '#36C99B', 'satuan' => 'kg', 'calculation_mode' => 'manual', 'is_active' => true],
            ['id' => 10, 'kategori' => 'produksi', 'tier' => 5, 'label' => 'Sangat Tinggi', 'min_value' => 50001.0, 'max_value' => null, 'color_hex' => '#75E6C5', 'satuan' => 'kg', 'calculation_mode' => 'manual', 'is_active' => true],

            ['id' => 11, 'kategori' => 'penyakit', 'tier' => 1, 'label' => 'Terkendali / Bebas', 'min_value' => 0.0, 'max_value' => 0.0, 'color_hex' => '#20B88A', 'satuan' => 'kasus', 'calculation_mode' => 'manual', 'is_active' => true],
            ['id' => 12, 'kategori' => 'penyakit', 'tier' => 2, 'label' => 'Rendah', 'min_value' => 1.0, 'max_value' => 5.0, 'color_hex' => '#86A65A', 'satuan' => 'kasus', 'calculation_mode' => 'manual', 'is_active' => true],
            ['id' => 13, 'kategori' => 'penyakit', 'tier' => 3, 'label' => 'Waspada / Sedang', 'min_value' => 6.0, 'max_value' => 15.0, 'color_hex' => '#E8B84C', 'satuan' => 'kasus', 'calculation_mode' => 'manual', 'is_active' => true],
            ['id' => 14, 'kategori' => 'penyakit', 'tier' => 4, 'label' => 'Tinggi', 'min_value' => 16.0, 'max_value' => 30.0, 'color_hex' => '#F07845', 'satuan' => 'kasus', 'calculation_mode' => 'manual', 'is_active' => true],
            ['id' => 15, 'kategori' => 'penyakit', 'tier' => 5, 'label' => 'Wabah / Bahaya', 'min_value' => 31.0, 'max_value' => null, 'color_hex' => '#DC625F', 'satuan' => 'kasus', 'calculation_mode' => 'manual', 'is_active' => true],

            ['id' => 16, 'kategori' => 'fasilitas', 'tier' => 1, 'label' => 'Sangat Rendah', 'min_value' => 0.0, 'max_value' => 1.0, 'color_hex' => '#064B50', 'satuan' => 'unit', 'calculation_mode' => 'manual', 'is_active' => true],
            ['id' => 17, 'kategori' => 'fasilitas', 'tier' => 2, 'label' => 'Rendah', 'min_value' => 2.0, 'max_value' => 3.0, 'color_hex' => '#08736B', 'satuan' => 'unit', 'calculation_mode' => 'manual', 'is_active' => true],
            ['id' => 18, 'kategori' => 'fasilitas', 'tier' => 3, 'label' => 'Sedang', 'min_value' => 4.0, 'max_value' => 6.0, 'color_hex' => '#159B78', 'satuan' => 'unit', 'calculation_mode' => 'manual', 'is_active' => true],
            ['id' => 19, 'kategori' => 'fasilitas', 'tier' => 4, 'label' => 'Tinggi', 'min_value' => 7.0, 'max_value' => 10.0, 'color_hex' => '#36C99B', 'satuan' => 'unit', 'calculation_mode' => 'manual', 'is_active' => true],
            ['id' => 20, 'kategori' => 'fasilitas', 'tier' => 5, 'label' => 'Sangat Tinggi', 'min_value' => 11.0, 'max_value' => null, 'color_hex' => '#75E6C5', 'satuan' => 'unit', 'calculation_mode' => 'manual', 'is_active' => true],
        ];
    }

    /**
     * Cocokkan nilai numerik terhadap daftar interval tematik aktif yang sudah diurutkan.
     *
     * @param  list<array<string, mixed>>  $sortedIntervals
     * @return array<string, mixed>
     */
    protected function matchThematicTier(float $val, array $sortedIntervals): array
    {
        foreach ($sortedIntervals as $tier) {
            $min = (float) $tier['min_value'];
            $max = $tier['max_value'] !== null ? (float) $tier['max_value'] : null;

            if ($val >= $min && ($max === null || $val <= $max)) {
                return $tier;
            }
        }

        $matched = $sortedIntervals[0];
        foreach ($sortedIntervals as $tier) {
            if ($val >= (float) $tier['min_value']) {
                $matched = $tier;
            }
        }

        return $matched;
    }

    /**
     * Hitung ambang batas 5 kuantil interval choropleth
     */
    protected function computeQuintileThresholds(array $values, float $min, float $max): array
    {
        if ($max <= $min || count($values) < 5) {
            $step = ($max - $min) / 5.0;

            return [
                round($min + $step, 1),
                round($min + ($step * 2), 1),
                round($min + ($step * 3), 1),
                round($min + ($step * 4), 1),
            ];
        }

        $count = count($values);

        return [
            (float) $values[(int) floor($count * 0.20)],
            (float) $values[(int) floor($count * 0.40)],
            (float) $values[(int) floor($count * 0.60)],
            (float) $values[(int) floor($count * 0.80)],
        ];
    }

    /**
     * Menghitung persentase pertumbuhan dibandingkan triwulan atau tahun sebelumnya
     */
    protected function calculateGrowthRate(int $tahun, ?int $triwulan, int $currPop, float $currProd): array
    {
        $prevTahun = $tahun;
        $prevTriwulan = $triwulan !== null ? $triwulan - 1 : null;

        if ($triwulan === null) {
            $prevTahun = $tahun - 1;
        } elseif ($prevTriwulan === 0) {
            $prevTahun = $tahun - 1;
            $prevTriwulan = 4;
        }

        $prevPopQuery = PopulasiTernak::query()->where('tahun', $prevTahun);

        if ($prevTriwulan !== null) {
            $prevPopQuery->where('triwulan', $prevTriwulan);
        }

        $prevPop = (int) $prevPopQuery->sum('jumlah_total');
        $prevProdTotals = $this->getCanonicalProductionTotals($prevTahun, $prevTriwulan);
        $prevProd = $prevProdTotals['daging'] + $prevProdTotals['susu'] + $prevProdTotals['telur'];

        $popGrowth = $prevPop > 0 ? round((($currPop - $prevPop) / $prevPop) * 100, 1) : 0.0;
        $prodGrowth = $prevProd > 0 ? round((($currProd - $prevProd) / $prevProd) * 100, 1) : 0.0;

        return [
            'populasi' => $popGrowth,
            'produksi' => $prodGrowth,
        ];
    }

    /**
     * Menghitung total produksi kanonis (Daging, Susu, Telur) sesuai aturan komoditas bisnis.
     *
     * @return array{daging: float, susu: float, telur: float}
     */
    public function getCanonicalProductionTotals(int $tahun, ?int $triwulan = null): array
    {
        $query = DB::table('produksi_ternak as pt')
            ->join('kategori_produksi as kp', 'kp.id', '=', 'pt.kategori_produksi_id')
            ->join('komoditas as k', 'k.id', '=', 'pt.komoditas_id')
            ->where('pt.tahun', $tahun)
            ->when($triwulan !== null, fn ($q) => $q->where('pt.triwulan', $triwulan));

        $this->applyCanonicalProductionFilter($query, 'kp', 'k');

        $row = $query
            ->select($this->canonicalProductionSumExpressions('pt', 'kp', 'k'))
            ->first();

        return [
            'daging' => (float) ($row->total_daging ?? 0),
            'susu' => (float) ($row->total_susu ?? 0),
            'telur' => (float) ($row->total_telur ?? 0),
        ];
    }

    /**
     * Menerapkan filter komoditas kanonis untuk kategori Produksi (Daging, Susu, Telur).
     */
    public function applyCanonicalProductionFilter(
        Builder $query,
        string $kategoriAlias = 'kp',
        string $komoditasAlias = 'k'
    ): Builder {
        $telurCodes = self::TELUR_COMMODITY_CODES;
        $susuCodes = self::SUSU_COMMODITY_CODES;

        return $query->where(function (Builder $q) use ($kategoriAlias, $komoditasAlias, $telurCodes, $susuCodes) {
            $q->whereRaw("LOWER({$kategoriAlias}.nama) = 'daging'")
                ->orWhere(function (Builder $sub) use ($kategoriAlias, $komoditasAlias, $telurCodes) {
                    $sub->whereRaw("LOWER({$kategoriAlias}.nama) = 'telur'")
                        ->whereIn("{$komoditasAlias}.kode", $telurCodes);
                })
                ->orWhere(function (Builder $sub) use ($kategoriAlias, $komoditasAlias, $susuCodes) {
                    $sub->whereRaw("LOWER({$kategoriAlias}.nama) = 'susu'")
                        ->whereIn("{$komoditasAlias}.kode", $susuCodes);
                });
        });
    }

    /**
     * Menghasilkan ekspresi SUM kanonis untuk Daging, Susu, dan Telur.
     *
     * @return list<Expression>
     */
    public function canonicalProductionSumExpressions(
        string $produksiAlias = 'pt',
        string $kategoriAlias = 'kp',
        string $komoditasAlias = 'k',
        string $dagingAlias = 'total_daging',
        string $susuAlias = 'total_susu',
        string $telurAlias = 'total_telur'
    ): array {
        $telurList = $this->quoteCodeList(self::TELUR_COMMODITY_CODES);
        $susuList = $this->quoteCodeList(self::SUSU_COMMODITY_CODES);

        return [
            DB::raw("COALESCE(SUM(CASE WHEN LOWER({$kategoriAlias}.nama) = 'daging' THEN {$produksiAlias}.jumlah_produksi ELSE 0 END), 0) as {$dagingAlias}"),
            DB::raw("COALESCE(SUM(CASE WHEN LOWER({$kategoriAlias}.nama) = 'susu' AND {$komoditasAlias}.kode IN ({$susuList}) THEN {$produksiAlias}.jumlah_produksi ELSE 0 END), 0) as {$susuAlias}"),
            DB::raw("COALESCE(SUM(CASE WHEN LOWER({$kategoriAlias}.nama) = 'telur' AND {$komoditasAlias}.kode IN ({$telurList}) THEN {$produksiAlias}.jumlah_produksi ELSE 0 END), 0) as {$telurAlias}"),
        ];
    }

    /**
     * Memvalidasi apakah pasangan kategori dan kode komoditas termasuk dalam agregasi produksi kanonis.
     */
    public function isCanonicalProductionCategory(string $kategoriNama, string $komoditasKode): bool
    {
        $kat = strtolower(trim($kategoriNama));
        $kode = strtoupper(trim($komoditasKode));

        return match ($kat) {
            'daging' => true,
            'telur' => in_array($kode, self::TELUR_COMMODITY_CODES, true),
            'susu' => in_array($kode, self::SUSU_COMMODITY_CODES, true),
            default => false,
        };
    }

    /**
     * Mengambil daftar tahun tersedia dari data populasi, produksi, dan kasus penyakit (terurut menurun).
     *
     * @return list<int>
     */
    public function getAvailableYears(): array
    {
        return Cache::remember(self::CACHE_KEY_AVAILABLE_YEARS, 300, function (): array {
            $years = [];

            foreach (['populasi_ternak', 'produksi_ternak', 'kasus_penyakit'] as $table) {
                try {
                    if (! Schema::hasTable($table)) {
                        continue;
                    }

                    $rows = DB::table($table)
                        ->whereNotNull('tahun')
                        ->distinct()
                        ->pluck('tahun');

                    foreach ($rows as $value) {
                        $year = filter_var($value, FILTER_VALIDATE_INT);
                        if ($year !== false && $year >= 2020 && $year <= 2100) {
                            $years[] = $year;
                        }
                    }
                } catch (Throwable) {
                    // Abaikan tabel yang belum tersedia atau gagal diakses pada lingkungan minimal
                }
            }

            $currentYear = (int) date('Y');

            if ($currentYear >= 2020 && $currentYear <= 2100) {
                $years[] = $currentYear;
            }

            $years = array_values(array_unique($years));
            rsort($years, SORT_NUMERIC);

            return array_values($years);
        });
    }

    /**
     * Daftar nilai filter ?komoditas yang diizinkan pada endpoint peta publik.
     *
     * @return list<string>
     */
    public function getAllowedPublicKomoditas(): array
    {
        return Cache::remember(self::CACHE_KEY_PUBLIC_KOMODITAS, 300, static function (): array {
            $dbCodes = [];
            try {
                if (Schema::hasTable('komoditas')) {
                    $dbCodes = DB::table('komoditas')
                        ->where('aktif', true)
                        ->pluck('kode')
                        ->map(static fn ($kode): string => strtolower(str_replace('-', '_', trim((string) $kode))))
                        ->filter(static fn (string $kode): bool => $kode !== '')
                        ->values()
                        ->all();
                }
            } catch (Throwable) {
                $dbCodes = [];
            }

            return array_values(array_unique(array_merge(self::PUBLIC_KOMODITAS_BASE_ALLOWLIST, $dbCodes)));
        });
    }

    /**
     * Catat kunci cache peta publik berparameter agar dapat dibersihkan tanpa Cache::tags().
     */
    public static function rememberPublicMapCacheKey(string $key): void
    {
        if ($key === '' || $key === self::CACHE_KEY_PUBLIC_MAP) {
            return;
        }

        $registry = Cache::get(self::CACHE_KEY_PUBLIC_MAP_REGISTRY, []);
        if (! is_array($registry)) {
            $registry = [];
        }

        if (! in_array($key, $registry, true)) {
            $registry[] = $key;
            if (count($registry) > 500) {
                $registry = array_slice($registry, -500);
            }
            Cache::forever(self::CACHE_KEY_PUBLIC_MAP_REGISTRY, $registry);
        }
    }

    /**
     * Menghapus cache payload dashboard Dinas & WebGIS secara aman untuk driver file/database tanpa Cache::tags().
     *
     * @param  list<string>  $komoditasCodes
     */
    public static function invalidateDashboardCaches(?int $tahun = null, array $komoditasCodes = []): void
    {
        foreach (self::STATIC_CACHE_KEYS as $key) {
            Cache::forget($key);
        }

        $trackedPublicKeys = Cache::get(self::CACHE_KEY_PUBLIC_MAP_REGISTRY, []);
        if (is_array($trackedPublicKeys)) {
            $remainingKeys = [];
            foreach ($trackedPublicKeys as $trackedKey) {
                if (! is_string($trackedKey) || $trackedKey === '') {
                    continue;
                }
                $matchesYear = $tahun === null
                    || str_starts_with($trackedKey, self::CACHE_KEY_PUBLIC_MAP."_{$tahun}_")
                    || str_starts_with($trackedKey, self::CACHE_KEY_PUBLIC_MAP.'_all_');

                if ($matchesYear) {
                    Cache::forget($trackedKey);
                } else {
                    $remainingKeys[] = $trackedKey;
                }
            }

            if ($remainingKeys === []) {
                Cache::forget(self::CACHE_KEY_PUBLIC_MAP_REGISTRY);
            } else {
                Cache::forever(self::CACHE_KEY_PUBLIC_MAP_REGISTRY, $remainingKeys);
            }
        }

        $years = $tahun !== null
            ? [$tahun]
            : range(2020, (int) date('Y') + 1);

        $rawCodes = array_merge(
            ['all', 'ALL', 'SEMUA'],
            self::DEFAULT_KOMODITAS_CODES,
            $komoditasCodes
        );

        $codes = [];
        foreach ($rawCodes as $code) {
            $trimmed = trim((string) $code);
            if ($trimmed === '') {
                continue;
            }
            $codes[] = $trimmed;
            $codes[] = strtoupper($trimmed);
            $codes[] = strtolower($trimmed);
        }
        $codes = array_values(array_unique($codes));

        foreach ($years as $year) {
            foreach (['all', '1', '2', '3', '4'] as $twKey) {
                foreach ($codes as $code) {
                    Cache::forget("dinas_dashboard_payload_{$year}_{$twKey}_{$code}");
                    Cache::forget("dinas_dashboard_payload_v2_{$year}_{$twKey}_{$code}");
                }
            }
        }

        $publicYears = $tahun !== null
            ? [$tahun, 'all']
            : array_merge(['all'], $years);

        $publicRawCodes = array_merge(
            ['all', 'semua', 'ayam_petelur', 'ayam_broiler', 'besar', 'kecil', 'unggas'],
            self::DEFAULT_KOMODITAS_CODES,
            $komoditasCodes
        );

        $publicCodes = [];
        foreach ($publicRawCodes as $code) {
            $normalized = strtolower(str_replace('-', '_', trim((string) $code)));
            if ($normalized !== '') {
                $publicCodes[] = $normalized;
            }
        }
        $publicCodes = array_values(array_unique($publicCodes));

        foreach ($publicYears as $year) {
            foreach (['all', '1', '2', '3', '4'] as $twKey) {
                foreach ($publicCodes as $code) {
                    Cache::forget(self::CACHE_KEY_PUBLIC_MAP."_{$year}_{$twKey}_{$code}");
                }
            }
        }
    }

    /**
     * @param  list<string>  $codes
     */
    protected function quoteCodeList(array $codes): string
    {
        return implode(', ', array_map(
            static fn (string $code): string => "'".str_replace("'", "''", $code)."'",
            $codes
        ));
    }
}
