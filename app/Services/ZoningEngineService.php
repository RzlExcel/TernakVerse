<?php

namespace App\Services;

use App\Models\Kecamatan;
use App\Models\Penyakit;
use App\Models\ZonaSnapshotKecamatan;
use Illuminate\Support\Facades\DB;
use Throwable;

class ZoningEngineService
{
    public const DEFAULT_AMBANG_KUNING_MIN = 1;

    public const DEFAULT_AMBANG_KUNING_MAKS = 5;

    public const DEFAULT_AMBANG_MERAH_MIN = 6;

    public const DEFAULT_JENDELA_HARI_AKTIF = 14;

    public const DEFAULT_PENYAKIT_KODE = 'ALL';

    /**
     * Mengambil ambang batas EWS terpadu dari tabel parameter_zonasi (opsional per penyakit)
     * beserta override kebijakan SystemGovernanceService saat tidak difilter.
     *
     * @return array{
     *     ambang_kuning_min: int,
     *     ambang_kuning_maks: int,
     *     ambang_merah_min: int,
     *     jendela_hari_aktif: int,
     *     penyakit_kode: string
     * }
     */
    public function getThresholds(int|string|null $penyakitFilter = null): array
    {
        $penyakitId = null;
        $penyakitKodeFilter = null;

        if (is_int($penyakitFilter)) {
            $penyakitId = $penyakitFilter;
        } elseif (is_string($penyakitFilter)) {
            $trimmed = trim($penyakitFilter);
            $upper = strtoupper($trimmed);
            if ($trimmed !== '' && ! in_array($upper, ['ALL', 'SEMUA'], true)) {
                if (ctype_digit($trimmed)) {
                    $penyakitId = (int) $trimmed;
                } else {
                    $penyakitKodeFilter = $upper;
                }
            }
        }

        $isUnfiltered = $penyakitId === null && $penyakitKodeFilter === null;
        $param = null;
        $resolvedPenyakitKode = $penyakitKodeFilter ?? self::DEFAULT_PENYAKIT_KODE;

        try {
            if ($isUnfiltered) {
                $param = DB::table('parameter_zonasi')
                    ->orderBy('id')
                    ->first();
            } elseif ($penyakitId !== null) {
                $param = DB::table('parameter_zonasi as pz')
                    ->leftJoin('penyakit as p', 'p.id', '=', 'pz.penyakit_id')
                    ->where('pz.penyakit_id', $penyakitId)
                    ->select('pz.*', 'p.kode as penyakit_kode')
                    ->orderBy('pz.id')
                    ->first();

                if ($param && ! empty($param->penyakit_kode)) {
                    $resolvedPenyakitKode = strtoupper((string) $param->penyakit_kode);
                } else {
                    $kode = DB::table('penyakit')->where('id', $penyakitId)->value('kode');
                    if (is_string($kode) && trim($kode) !== '') {
                        $resolvedPenyakitKode = strtoupper(trim($kode));
                    }
                }
            } else {
                $param = DB::table('parameter_zonasi as pz')
                    ->join('penyakit as p', 'p.id', '=', 'pz.penyakit_id')
                    ->whereRaw('UPPER(p.kode) = ?', [$penyakitKodeFilter])
                    ->select('pz.*', 'p.kode as penyakit_kode')
                    ->orderBy('pz.id')
                    ->first();

                if ($param && ! empty($param->penyakit_kode)) {
                    $resolvedPenyakitKode = strtoupper((string) $param->penyakit_kode);
                }
            }
        } catch (Throwable) {
            $param = null;
        }

        $raw = $this->extractRawThresholds($param);
        $rawKuningMin = $raw['ambang_kuning_min'];
        $rawKuningMaks = $raw['ambang_kuning_maks'];
        $rawMerahMin = $raw['ambang_merah_min'];
        $jendelaHariAktif = $raw['jendela_hari_aktif'];

        if ($isUnfiltered) {
            try {
                if (function_exists('app')) {
                    $governance = app()->make(SystemGovernanceService::class);
                    $kuningMin = $governance->get('policy.ews_kuning_min');
                    $kuningMaks = $governance->get('policy.ews_kuning_maks');
                    $merahMin = $governance->get('policy.ews_merah_min');

                    if (is_numeric($kuningMin)) {
                        $rawKuningMin = (int) $kuningMin;
                    }
                    if (is_numeric($kuningMaks)) {
                        $rawKuningMaks = (int) $kuningMaks;
                    }
                    if (is_numeric($merahMin)) {
                        $rawMerahMin = (int) $merahMin;
                    }
                }
            } catch (Throwable) {
                // Fallback ke nilai parameter_zonasi / default aman jika SystemGovernanceService tidak tersedia
            }
        }

        $clamped = $this->clampThresholds($rawKuningMin, $rawKuningMaks, $rawMerahMin);

        return [
            'ambang_kuning_min' => $clamped['ambang_kuning_min'],
            'ambang_kuning_maks' => $clamped['ambang_kuning_maks'],
            'ambang_merah_min' => $clamped['ambang_merah_min'],
            'jendela_hari_aktif' => $jendelaHariAktif,
            'penyakit_kode' => $resolvedPenyakitKode,
        ];
    }

    /**
     * Mengekstrak nilai mentah ambang batas dari record atau model parameter_zonasi.
     *
     * @return array{ambang_kuning_min: int, ambang_kuning_maks: int, ambang_merah_min: int|null, jendela_hari_aktif: int}
     */
    protected function extractRawThresholds(?object $param): array
    {
        $kuningMin = ($param !== null && isset($param->ambang_kuning_min) && is_numeric($param->ambang_kuning_min))
            ? (int) $param->ambang_kuning_min
            : self::DEFAULT_AMBANG_KUNING_MIN;

        $kuningMaks = ($param !== null && isset($param->ambang_kuning_maks) && is_numeric($param->ambang_kuning_maks))
            ? (int) $param->ambang_kuning_maks
            : self::DEFAULT_AMBANG_KUNING_MAKS;

        $merahMin = ($param !== null && isset($param->ambang_merah_min) && is_numeric($param->ambang_merah_min))
            ? (int) $param->ambang_merah_min
            : null;

        $jendelaHariAktif = ($param !== null && isset($param->jendela_hari_aktif) && is_numeric($param->jendela_hari_aktif) && (int) $param->jendela_hari_aktif > 0)
            ? (int) $param->jendela_hari_aktif
            : self::DEFAULT_JENDELA_HARI_AKTIF;

        return [
            'ambang_kuning_min' => $kuningMin,
            'ambang_kuning_maks' => $kuningMaks,
            'ambang_merah_min' => $merahMin,
            'jendela_hari_aktif' => $jendelaHariAktif,
        ];
    }

    /**
     * Meng-clamp ambang batas agar selalu konsisten:
     * ambang_kuning_min >= 1, ambang_kuning_maks >= ambang_kuning_min, dan ambang_merah_min >= ambang_kuning_maks + 1.
     *
     * @return array{ambang_kuning_min: int, ambang_kuning_maks: int, ambang_merah_min: int}
     */
    protected function clampThresholds(int $kuningMin, int $kuningMaks, ?int $merahMin): array
    {
        $ambangKuningMin = max(1, $kuningMin);
        $ambangKuningMaks = max($ambangKuningMin, $kuningMaks);
        $ambangMerahMin = max($ambangKuningMaks + 1, $merahMin ?? ($ambangKuningMaks + 1));

        return [
            'ambang_kuning_min' => $ambangKuningMin,
            'ambang_kuning_maks' => $ambangKuningMaks,
            'ambang_merah_min' => $ambangMerahMin,
        ];
    }

    /**
     * Mengekstrak dan meng-clamp nilai ambang batas dari satu record/model parameter_zonasi.
     *
     * @return array{ambang_kuning_min: int, ambang_kuning_maks: int, ambang_merah_min: int, jendela_hari_aktif: int}
     */
    protected function resolveThresholdsFromParam(?object $param): array
    {
        $raw = $this->extractRawThresholds($param);
        $clamped = $this->clampThresholds(
            $raw['ambang_kuning_min'],
            $raw['ambang_kuning_maks'],
            $raw['ambang_merah_min']
        );

        return [
            'ambang_kuning_min' => $clamped['ambang_kuning_min'],
            'ambang_kuning_maks' => $clamped['ambang_kuning_maks'],
            'ambang_merah_min' => $clamped['ambang_merah_min'],
            'jendela_hari_aktif' => $raw['jendela_hari_aktif'],
        ];
    }

    /**
     * Menjalankan kalkulasi ulang status zonasi Early Warning System (EWS)
     * untuk seluruh 27 Kecamatan di Kabupaten Banyumas.
     */
    public function recalculateZoning(int $tahun, int $triwulan): array
    {
        $penyakitList = Penyakit::with('parameterZonasi')->get();
        $kecamatanList = Kecamatan::all();

        $summary = [
            'tahun' => $tahun,
            'triwulan' => $triwulan,
            'total_kecamatan' => $kecamatanList->count(),
            'zonasi_rekap' => [
                'HIJAU' => 0,
                'KUNING' => 0,
                'MERAH' => 0,
            ],
            'per_penyakit' => [],
            'kecamatan_detail' => [],
        ];

        $thresholdsByPenyakit = [];
        foreach ($penyakitList as $penyakit) {
            $summary['per_penyakit'][$penyakit->kode] = [
                'HIJAU' => 0,
                'KUNING' => 0,
                'MERAH' => 0,
            ];
            $thresholdsByPenyakit[$penyakit->id] = $this->getThresholds(
                $penyakit->parameterZonasi !== null ? $penyakit->id : null
            );
        }

        // Batch load seluruh kasus aktif per kecamatan dan penyakit dalam 1 kueri JOIN + GROUP BY
        $kasusGrouped = DB::table('kasus_penyakit as kp')
            ->join('desa as d', 'd.id', '=', 'kp.desa_id')
            ->where('kp.tahun', $tahun)
            ->where('kp.triwulan', $triwulan)
            ->groupBy('d.kecamatan_id', 'kp.penyakit_id')
            ->select('d.kecamatan_id', 'kp.penyakit_id', DB::raw('SUM(kp.kasus_aktif) as total_aktif'))
            ->get();

        $kasusLookup = [];
        foreach ($kasusGrouped as $row) {
            $kasusLookup[$row->kecamatan_id][$row->penyakit_id] = (int) $row->total_aktif;
        }

        $recordsToUpsert = [];
        $now = now();

        foreach ($kecamatanList as $kec) {
            $worstStatus = 'HIJAU';
            $kecamatanKasusAktifTotal = 0;
            $statusPerPenyakit = [];

            foreach ($penyakitList as $penyakit) {
                $thresholds = $thresholdsByPenyakit[$penyakit->id];
                $ambangKuningMin = $thresholds['ambang_kuning_min'];
                $ambangMerahMin = $thresholds['ambang_merah_min'];

                // Ambil total kasus aktif dari lookup in-memory O(1)
                $totalAktif = (int) ($kasusLookup[$kec->id][$penyakit->id] ?? 0);

                $statusPenyakit = 'HIJAU';
                if ($totalAktif >= $ambangMerahMin) {
                    $statusPenyakit = 'MERAH';
                } elseif ($totalAktif >= $ambangKuningMin) {
                    $statusPenyakit = 'KUNING';
                }

                $recordsToUpsert[] = [
                    'kecamatan_id' => $kec->id,
                    'penyakit_id' => $penyakit->id,
                    'tahun' => $tahun,
                    'triwulan' => $triwulan,
                    'status_zona' => $statusPenyakit,
                    'total_kasus_aktif' => $totalAktif,
                    'waktu_kalkulasi' => $now,
                ];

                $summary['per_penyakit'][$penyakit->kode][$statusPenyakit]++;
                $statusPerPenyakit[$penyakit->kode] = [
                    'status' => $statusPenyakit,
                    'kasus_aktif' => $totalAktif,
                ];

                $kecamatanKasusAktifTotal += $totalAktif;

                // Terapkan worst-case scenario: MERAH > KUNING > HIJAU
                if ($statusPenyakit === 'MERAH') {
                    $worstStatus = 'MERAH';
                } elseif ($statusPenyakit === 'KUNING' && $worstStatus !== 'MERAH') {
                    $worstStatus = 'KUNING';
                }
            }

            $summary['zonasi_rekap'][$worstStatus]++;
            $summary['kecamatan_detail'][] = [
                'kecamatan_id' => $kec->id,
                'kode_kecamatan' => $kec->kode_kecamatan,
                'nama_kecamatan' => $kec->nama_kecamatan,
                'status_final' => $worstStatus,
                'total_kasus_aktif' => $kecamatanKasusAktifTotal,
                'rincian' => $statusPerPenyakit,
            ];
        }

        // Batch upsert snapshot tingkat kecamatan dalam 1 kueri tunggal O(1)
        if (! empty($recordsToUpsert)) {
            ZonaSnapshotKecamatan::upsert(
                $recordsToUpsert,
                ['kecamatan_id', 'penyakit_id', 'tahun', 'triwulan'],
                ['status_zona', 'total_kasus_aktif', 'waktu_kalkulasi']
            );
        }

        return $summary;
    }

    /**
     * Menjalankan kalkulasi ulang zonasi EWS untuk seluruh periode (tahun, triwulan)
     * yang memiliki data aktif di tabel kasus_penyakit, lalu mengembalikan ringkasan
     * periode aktif terbaru (atau periode preferensi jika tersedia).
     */
    public function recalculateActivePeriods(?int $preferredTahun = null, ?int $preferredTriwulan = null): array
    {
        $activePeriods = DB::table('kasus_penyakit')
            ->select('tahun', 'triwulan')
            ->distinct()
            ->orderByDesc('tahun')
            ->orderByDesc('triwulan')
            ->get()
            ->map(fn ($row) => [
                'tahun' => (int) $row->tahun,
                'triwulan' => (int) $row->triwulan,
            ])
            ->values()
            ->all();

        if (empty($activePeriods)) {
            $activePeriods = [[
                'tahun' => $preferredTahun ?? (int) date('Y'),
                'triwulan' => $preferredTriwulan ?? (int) ceil(date('n') / 3),
            ]];
        }

        $summaries = [];
        foreach ($activePeriods as $period) {
            $key = "{$period['tahun']}-{$period['triwulan']}";
            $summaries[$key] = $this->recalculateZoning($period['tahun'], $period['triwulan']);
        }

        $selectedSummary = null;
        if ($preferredTahun !== null && $preferredTriwulan !== null) {
            $exactKey = "{$preferredTahun}-{$preferredTriwulan}";
            if (isset($summaries[$exactKey])) {
                $selectedSummary = $summaries[$exactKey];
            }
        }

        if ($selectedSummary === null && $preferredTahun !== null) {
            foreach ($activePeriods as $period) {
                if ($period['tahun'] === $preferredTahun) {
                    $selectedSummary = $summaries["{$period['tahun']}-{$period['triwulan']}"];
                    break;
                }
            }
        }

        if ($selectedSummary === null) {
            $latest = $activePeriods[0];
            $selectedSummary = $summaries["{$latest['tahun']}-{$latest['triwulan']}"];
        }

        $selectedSummary['recalculated_periods'] = $activePeriods;

        return $selectedSummary;
    }
}
