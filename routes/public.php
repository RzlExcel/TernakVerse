<?php

use App\Http\Controllers\Internal\PuskeswanCsContactController;
use App\Models\FasilitasRph;
use App\Models\Kecamatan;
use App\Models\Komoditas;
use App\Models\Penyakit;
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
});
