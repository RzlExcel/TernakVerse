<?php

namespace App\Services;

use App\Models\Kecamatan;
use App\Models\Penyakit;
use App\Models\ZonaSnapshotKecamatan;
use Illuminate\Support\Facades\DB;

class ZoningEngineService
{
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
                $ambangKuningMaks = $param ? (int) $param->ambang_kuning_maks : 5;

                // Ambil total kasus aktif dari lookup in-memory O(1)
                $totalAktif = (int) ($kasusLookup[$kec->id][$penyakit->id] ?? 0);

                $statusPenyakit = 'HIJAU';
                if ($totalAktif > $ambangKuningMaks) {
                    $statusPenyakit = 'MERAH';
                } elseif ($totalAktif > 0) {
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
