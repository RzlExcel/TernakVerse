<?php

namespace App\Services;

use App\Models\Kecamatan;
use App\Models\Penyakit;
use App\Models\ZonaSnapshotKecamatan;
use Illuminate\Support\Facades\DB;

class ZoningEngineService
{
    /**
     * Mengambil ambang batas EWS terpadu dari tabel parameter_zonasi dengan fallback aman.
     *
     * @return array{ambang_kuning_min: int, ambang_kuning_maks: int, ambang_merah_min: int}
     */
    public function getThresholds(?int $penyakitId = null): array
    {
        $default = [
            'ambang_kuning_min' => 1,
            'ambang_kuning_maks' => 5,
            'ambang_merah_min' => 6,
        ];

        try {
            $query = DB::table('parameter_zonasi');
            if ($penyakitId !== null) {
                $query->where('penyakit_id', $penyakitId);
            }
            $param = $query->orderBy('id')->first();

            if (! $param) {
                return $default;
            }

            $ambangKuningMin = isset($param->ambang_kuning_min) ? max(1, (int) $param->ambang_kuning_min) : 1;
            $ambangKuningMaks = isset($param->ambang_kuning_maks) ? max($ambangKuningMin, (int) $param->ambang_kuning_maks) : 5;
            $ambangMerahMin = max($ambangKuningMaks + 1, (int) ($param->ambang_merah_min ?? ($ambangKuningMaks + 1)));

            return [
                'ambang_kuning_min' => $ambangKuningMin,
                'ambang_kuning_maks' => $ambangKuningMaks,
                'ambang_merah_min' => $ambangMerahMin,
            ];
        } catch (\Throwable) {
            return $default;
        }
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

        foreach ($penyakitList as $penyakit) {
            $summary['per_penyakit'][$penyakit->kode] = [
                'HIJAU' => 0,
                'KUNING' => 0,
                'MERAH' => 0,
            ];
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
                $param = $penyakit->parameterZonasi;
                $ambangKuningMin = $param && isset($param->ambang_kuning_min) ? max(1, (int) $param->ambang_kuning_min) : 1;
                $ambangKuningMaks = $param ? max($ambangKuningMin, (int) $param->ambang_kuning_maks) : 5;
                $ambangMerahMin = $param ? max($ambangKuningMaks + 1, (int) ($param->ambang_merah_min ?? ($ambangKuningMaks + 1))) : 6;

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
}
