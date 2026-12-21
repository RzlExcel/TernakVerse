<?php

declare(strict_types=1);

namespace App\Services\Chatbot\Tools;

use App\Models\FasilitasRph;
use App\Models\KasusPenyakit;
use App\Models\Kecamatan;
use App\Models\Penyakit;
use App\Models\PopulasiTernak;
use App\Models\ZonaSnapshotKecamatan;
use App\Services\Chatbot\Contracts\ChatbotToolInterface;
use Illuminate\Support\Facades\DB;

/**
 * Geospatial and Veterinary Database Tools for TernakVerse AI Chatbot.
 * Provides ReAct function calling tools for zoning status, outbreak statistics,
 * RPH facilities, and livestock populations.
 */
class GeospatialVeterinaryTools
{
    /**
     * Get all registered database tools.
     *
     * @return list<ChatbotToolInterface>
     */
    public static function all(): array
    {
        return [
            new GetStatusZonasiTool,
            new GetStatistikKasusTool,
            new GetFasilitasRphTool,
            new GetPopulasiTernakTool,
        ];
    }

    /**
     * Helper dispatcher for getStatusZonasi.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public static function getStatusZonasi(array $arguments): array
    {
        return (new GetStatusZonasiTool)->execute($arguments);
    }

    /**
     * Helper dispatcher for getStatistikKasus.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public static function getStatistikKasus(array $arguments): array
    {
        return (new GetStatistikKasusTool)->execute($arguments);
    }

    /**
     * Helper dispatcher for getFasilitasRph.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public static function getFasilitasRph(array $arguments): array
    {
        return (new GetFasilitasRphTool)->execute($arguments);
    }

    /**
     * Helper dispatcher for getPopulasiTernak.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public static function getPopulasiTernak(array $arguments): array
    {
        return (new GetPopulasiTernakTool)->execute($arguments);
    }
}

/**
 * Tool 1: getStatusZonasi
 * Mengambil status zonasi epidemiologi terkini (HIJAU, KUNING, MERAH) pada tingkat kecamatan di Kabupaten Banyumas.
 */
class GetStatusZonasiTool implements ChatbotToolInterface
{
    public function getName(): string
    {
        return 'getStatusZonasi';
    }

    public function getDescription(): string
    {
        return 'Mengambil status zonasi risiko epidemiologi PMK, LSD, atau ANTHRAX (HIJAU, KUNING, MERAH) dan jumlah kasus aktif pada kecamatan di Kabupaten Banyumas beserta rekomendasi tindakan operasional.';
    }

    public function getParametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'nama_kecamatan' => [
                    'type' => 'string',
                    'description' => 'Nama kecamatan di Kabupaten Banyumas, misalnya: Cilongok, Ajibarang, Baturraden, Sumbang, atau kosong/Semua untuk seluruh Kabupaten Banyumas.',
                ],
                'penyakit' => [
                    'type' => 'string',
                    'enum' => ['PMK', 'LSD', 'ANTHRAX'],
                    'description' => "Kode penyakit yang ingin diperiksa status zonasinya. Default bernilai 'PMK'.",
                ],
                'tahun' => [
                    'type' => 'integer',
                    'description' => 'Tahun snapshot data. Kosongkan untuk memilih snapshot terbaru.',
                ],
            ],
            'required' => [],
        ];
    }

    public function execute(array $arguments): array
    {
        $rawKecamatan = trim((string) ($arguments['nama_kecamatan'] ?? ''));
        $isCountyWide = ($rawKecamatan === '') || in_array(strtolower($rawKecamatan), [
            'semua', 'banyumas', 'seluruh', 'semua kecamatan', 'kabupaten banyumas', 'all', 'seluruh wilayah',
        ], true);

        $likeOperator = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';
        $kodePenyakit = strtoupper(trim((string) ($arguments['penyakit'] ?? 'PMK')));
        $penyakit = Penyakit::where('kode', $kodePenyakit)
            ->orWhere('nama', $likeOperator, '%'.$kodePenyakit.'%')
            ->first();

        if (! $penyakit) {
            return [
                'status' => 'error',
                'message' => "Master data penyakit '{$kodePenyakit}' tidak ditemukan.",
            ];
        }

        // Kabupaten-wide zoning query across all 27 kecamatan
        if ($isCountyWide) {
            $allKecamatan = Kecamatan::orderBy('nama_kecamatan')->get();
            $ringkasanZona = ['merah' => 0, 'kuning' => 0, 'hijau' => 0];
            $daftarMerah = [];
            $daftarKuning = [];
            $totalKasusAktif = 0;

            foreach ($allKecamatan as $kec) {
                $snapshotQuery = ZonaSnapshotKecamatan::where('kecamatan_id', $kec->id)
                    ->where('penyakit_id', $penyakit->id);

                if (! empty($arguments['tahun'])) {
                    $snapshotQuery->where('tahun', (int) $arguments['tahun']);
                }

                /** @var ZonaSnapshotKecamatan|null $snapshot */
                $snapshot = $snapshotQuery->orderByDesc('tahun')
                    ->orderByDesc('triwulan')
                    ->first();

                $statusZona = $snapshot ? strtoupper((string) ($snapshot->status_zona ?? 'HIJAU')) : 'HIJAU';
                $kasusAktif = $snapshot ? (int) $snapshot->total_kasus_aktif : 0;
                $totalKasusAktif += $kasusAktif;

                if ($statusZona === 'MERAH') {
                    $ringkasanZona['merah']++;
                    $daftarMerah[] = $kec->nama_kecamatan;
                } elseif ($statusZona === 'KUNING') {
                    $ringkasanZona['kuning']++;
                    $daftarKuning[] = $kec->nama_kecamatan;
                } else {
                    $ringkasanZona['hijau']++;
                }
            }

            if ($ringkasanZona['merah'] > 0) {
                $rekomendasi = "Terdapat {$ringkasanZona['merah']} kecamatan berstatus Zona Merah (".implode(', ', $daftarMerah).'). Pengawasan ketat lalu lintas ternak, pembatasan pasar hewan, dan percepatan vaksinasi darurat.';
            } elseif ($ringkasanZona['kuning'] > 0) {
                $rekomendasi = "Terdapat {$ringkasanZona['kuning']} kecamatan berstatus Zona Kuning (Waspada). Tingkatkan surveilans klinis aktif dan pastikan kelengkapan SKKH.";
            } else {
                $rekomendasi = 'Seluruh wilayah Kabupaten Banyumas berada dalam Zona Hijau (Aman). Pertahankan biosekuriti kandang dan vaksinasi berkala.';
            }

            return [
                'status' => 'success',
                'wilayah' => 'Kabupaten Banyumas (Seluruh Wilayah)',
                'penyakit' => $penyakit->kode,
                'total_kasus_aktif' => $totalKasusAktif,
                'ringkasan_zona' => $ringkasanZona,
                'daftar_merah' => $daftarMerah,
                'daftar_kuning' => $daftarKuning,
                'rekomendasi_tindakan' => $rekomendasi,
            ];
        }

        $kecamatan = Kecamatan::where('nama_kecamatan', $likeOperator, '%'.$rawKecamatan.'%')->first();
        if (! $kecamatan) {
            return [
                'status' => 'error',
                'message' => "Kecamatan '{$rawKecamatan}' tidak ditemukan di Kabupaten Banyumas.",
            ];
        }

        $snapshotQuery = ZonaSnapshotKecamatan::where('kecamatan_id', $kecamatan->id)
            ->where('penyakit_id', $penyakit->id);

        if (! empty($arguments['tahun'])) {
            $snapshotQuery->where('tahun', (int) $arguments['tahun']);
        }

        /** @var ZonaSnapshotKecamatan|null $snapshot */
        $snapshot = $snapshotQuery->orderByDesc('tahun')
            ->orderByDesc('triwulan')
            ->first();

        if (! $snapshot) {
            return [
                'status' => 'success',
                'wilayah' => 'Kecamatan '.$kecamatan->nama_kecamatan,
                'penyakit' => $penyakit->kode,
                'status_zona' => 'HIJAU',
                'total_kasus_aktif' => 0,
                'tahun' => ! empty($arguments['tahun']) ? (int) $arguments['tahun'] : (int) date('Y'),
                'triwulan' => 1,
                'waktu_kalkulasi' => now()->format('Y-m-d H:i:s'),
                'rekomendasi_tindakan' => 'Tidak ada rekaman kasus aktif. Wilayah aman (Zona Hijau). Tetap patuhi protokol biosekuriti kandang dan vaksinasi rutin.',
            ];
        }

        $statusZona = strtoupper((string) ($snapshot->status_zona ?? 'HIJAU'));
        $rekomendasi = match ($statusZona) {
            'MERAH' => 'Pengawasan ketat lalu lintas ternak keluar-masuk wilayah, pembatasan pasar hewan, karantina ternak terinfeksi, desinfeksi berkala, dan pelarangan mutasi ternak tanpa sertifikat veteriner.',
            'KUNING' => 'Vigilansi dan pemantauan aktif, pembatasan pergerakan ternak rentan, pemeriksaan klinis berkala di Puskeswan setempat, serta percepatan vaksinasi ternak di sekitar episentrum.',
            default => 'Zona aman. Pertahankan biosekuriti kandang standar, lakukan vaksinasi rutin, dan lengkapi Surat Keterangan Kesehatan Hewan (SKKH) sebelum lalu lintas perdagangan ternak.',
        };

        return [
            'status' => 'success',
            'wilayah' => 'Kecamatan '.$kecamatan->nama_kecamatan,
            'penyakit' => $penyakit->kode,
            'status_zona' => $statusZona,
            'total_kasus_aktif' => (int) $snapshot->total_kasus_aktif,
            'tahun' => (int) $snapshot->tahun,
            'triwulan' => (int) $snapshot->triwulan,
            'waktu_kalkulasi' => $snapshot->waktu_kalkulasi ? $snapshot->waktu_kalkulasi->format('Y-m-d H:i:s') : now()->format('Y-m-d H:i:s'),
            'rekomendasi_tindakan' => $rekomendasi,
        ];
    }
}

/**
 * Tool 2: getStatistikKasus
 * Menghitung total kasus penyakit ternak (positif, sembuh, mati, potong bersyarat, kasus aktif).
 */
class GetStatistikKasusTool implements ChatbotToolInterface
{
    public function getName(): string
    {
        return 'getStatistikKasus';
    }

    public function getDescription(): string
    {
        return 'Mengambil data agregat kasus penyakit hewan meliputi jumlah kasus positif, sembuh, mati, potong bersyarat, dan kasus aktif berdasarkan kecamatan, penyakit, dan tahun.';
    }

    public function getParametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'nama_kecamatan' => [
                    'type' => 'string',
                    'description' => 'Nama kecamatan opsional untuk filter wilayah.',
                ],
                'penyakit' => [
                    'type' => 'string',
                    'description' => 'Kode atau nama penyakit seperti PMK, LSD, atau ANTHRAX.',
                ],
                'tahun' => [
                    'type' => 'integer',
                    'description' => 'Tahun pencatatan kasus.',
                ],
            ],
        ];
    }

    public function execute(array $arguments): array
    {
        $likeOperator = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

        $query = KasusPenyakit::query();

        $namaKecamatan = ! empty($arguments['nama_kecamatan']) ? trim((string) $arguments['nama_kecamatan']) : null;
        if ($namaKecamatan !== null && $namaKecamatan !== '') {
            $query->whereHas('desa.kecamatan', function ($q) use ($namaKecamatan, $likeOperator) {
                $q->where('nama_kecamatan', $likeOperator, '%'.$namaKecamatan.'%');
            });
        }

        $penyakitInput = ! empty($arguments['penyakit']) ? trim((string) $arguments['penyakit']) : null;
        if ($penyakitInput !== null && $penyakitInput !== '') {
            $query->whereHas('penyakit', function ($q) use ($penyakitInput, $likeOperator) {
                $q->where('kode', strtoupper($penyakitInput))
                    ->orWhere('nama', $likeOperator, '%'.$penyakitInput.'%');
            });
        }

        if (! empty($arguments['tahun'])) {
            $query->where('tahun', (int) $arguments['tahun']);
        }

        $stat = $query->selectRaw('
            COALESCE(SUM(kasus_positif), 0) as total_positif,
            COALESCE(SUM(kasus_sembuh), 0) as total_sembuh,
            COALESCE(SUM(kasus_mati), 0) as total_mati,
            COALESCE(SUM(potong_bersyarat), 0) as total_potong_bersyarat,
            COALESCE(SUM(kasus_aktif), 0) as total_aktif
        ')->first();

        $totalPositif = (int) ($stat->total_positif ?? 0);
        $totalSembuh = (int) ($stat->total_sembuh ?? 0);
        $totalMati = (int) ($stat->total_mati ?? 0);
        $totalPotongBersyarat = (int) ($stat->total_potong_bersyarat ?? 0);
        $totalAktif = (int) ($stat->total_aktif ?? 0);

        if ($totalAktif === 0 && $totalPositif > 0) {
            $totalAktif = max(0, $totalPositif - $totalSembuh - $totalMati - $totalPotongBersyarat);
        }

        return [
            'status' => 'success',
            'wilayah' => $namaKecamatan ? 'Kecamatan '.$namaKecamatan : 'Kabupaten Banyumas (Seluruh Wilayah)',
            'penyakit' => $penyakitInput ? strtoupper($penyakitInput) : 'Semua Penyakit',
            'tahun' => ! empty($arguments['tahun']) ? (int) $arguments['tahun'] : 'Semua Periode',
            'total_positif' => $totalPositif,
            'total_sembuh' => $totalSembuh,
            'total_mati' => $totalMati,
            'total_potong_bersyarat' => $totalPotongBersyarat,
            'total_aktif' => $totalAktif,
        ];
    }
}

/**
 * Tool 3: getFasilitasRph
 * Mencari fasilitas Rumah Potong Hewan (RPH) resmi di Kabupaten Banyumas beserta kapasitas dan lokasi geospasial.
 */
class GetFasilitasRphTool implements ChatbotToolInterface
{
    public function getName(): string
    {
        return 'getFasilitasRph';
    }

    public function getDescription(): string
    {
        return 'Mencari fasilitas Rumah Potong Hewan (RPH), Pusat Kesehatan Hewan (Puskeswan), atau Pasar Hewan resmi di Kabupaten Banyumas beserta kapasitas, status operasional, alamat, dan jarak terdekat jika koordinat disediakan.';
    }

    public function getParametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'nama_kecamatan' => [
                    'type' => 'string',
                    'description' => 'Kecamatan lokasi fasilitas peternakan/RPH.',
                ],
                'tipe_fasilitas' => [
                    'type' => 'string',
                    'enum' => ['RPH', 'Puskeswan', 'Pasar Hewan', 'Semua'],
                    'description' => "Jenis fasilitas: 'RPH', 'Puskeswan', 'Pasar Hewan', atau 'Semua'. Default: 'RPH' atau seluruh fasilitas resmi.",
                ],
                'latitude' => [
                    'type' => 'number',
                    'description' => 'Titik latitude pengguna untuk perhitungan jarak terdekat.',
                ],
                'longitude' => [
                    'type' => 'number',
                    'description' => 'Titik longitude pengguna untuk perhitungan jarak terdekat.',
                ],
                'radius_km' => [
                    'type' => 'number',
                    'description' => 'Radius pencarian dalam kilometer. Default 15 km.',
                ],
            ],
        ];
    }

    public function execute(array $arguments): array
    {
        $isPgSql = DB::connection()->getDriverName() === 'pgsql';
        $likeOperator = $isPgSql ? 'ILIKE' : 'LIKE';

        $query = FasilitasRph::with('kecamatan');

        $tipeFasilitas = ! empty($arguments['tipe_fasilitas']) ? trim((string) $arguments['tipe_fasilitas']) : null;
        if ($tipeFasilitas !== null) {
            $lowerTipe = strtolower($tipeFasilitas);
            if (! in_array($lowerTipe, ['semua', 'all', 'seluruh', 'semua fasilitas'], true)) {
                if (str_contains($lowerTipe, 'puskeswan') || str_contains($lowerTipe, 'poskeswan')) {
                    $query->puskeswan();
                } elseif (str_contains($lowerTipe, 'pasar')) {
                    $query->pasarHewan();
                } elseif (str_contains($lowerTipe, 'rph') || str_contains($lowerTipe, 'potong')) {
                    $query->rph();
                } else {
                    $query->where('tipe_fasilitas', $tipeFasilitas);
                }
            }
        } else {
            $query->rph();
        }

        if (! empty($arguments['nama_kecamatan'])) {
            $namaKecamatan = trim((string) $arguments['nama_kecamatan']);
            $query->whereHas('kecamatan', function ($q) use ($namaKecamatan, $likeOperator) {
                $q->where('nama_kecamatan', $likeOperator, '%'.$namaKecamatan.'%');
            });
        }

        $hasCoordinates = ! empty($arguments['latitude']) && ! empty($arguments['longitude']);
        $lat = $hasCoordinates ? (float) $arguments['latitude'] : 0.0;
        $lng = $hasCoordinates ? (float) $arguments['longitude'] : 0.0;
        $radiusKm = ! empty($arguments['radius_km']) ? (float) $arguments['radius_km'] : 15.0;
        $radiusMeters = $radiusKm * 1000.0;
        $usePostgis = $hasCoordinates && $isPgSql && $this->supportsPostgisGeometry('fasilitas_rph', 'geom_titik');

        if ($usePostgis) {
            $query->whereRaw(
                'ST_DWithin(geom_titik::geography, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?)',
                [$lng, $lat, $radiusMeters]
            )->selectRaw(
                'fasilitas_rph.*, ST_Distance(geom_titik::geography, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography) as jarak_meter',
                [$lng, $lat]
            )->orderBy('jarak_meter');
        } else {
            $query->orderBy('nama_rph');
        }

        $records = $query->get();

        $facilities = [];
        foreach ($records as $record) {
            $jarakMeter = null;
            if (isset($record->jarak_meter)) {
                $jarakMeter = round((float) $record->jarak_meter);
            } elseif ($hasCoordinates) {
                $geom = $record->geom_titik;
                if (is_array($geom) && isset($geom['coordinates']) && is_array($geom['coordinates']) && count($geom['coordinates']) >= 2) {
                    $pointLng = (float) $geom['coordinates'][0];
                    $pointLat = (float) $geom['coordinates'][1];
                    $distance = $this->calculateHaversineDistance($lat, $lng, $pointLat, $pointLng);
                    if ($distance <= $radiusMeters) {
                        $jarakMeter = round($distance);
                    } else {
                        continue;
                    }
                }
            }

            $facilities[] = [
                'nama_rph' => $record->nama_rph,
                'tipe_fasilitas' => $record->tipe_fasilitas ?? 'RPH',
                'alamat_lengkap' => $record->alamat_lengkap ?? '-',
                'nama_kecamatan' => $record->kecamatan?->nama_kecamatan ?? 'Kabupaten Banyumas',
                'status_operasional' => $record->status_operasional ?? 'Aktif',
                'kapasitas_potong_harian' => (int) ($record->kapasitas_potong_ekor_hari ?? 0),
                'jarak_meter' => $jarakMeter,
                'penanggung_jawab' => $record->penanggung_jawab ?? null,
                'nomor_kontak' => $record->nomor_kontak ?? null,
            ];
        }

        if ($hasCoordinates && ! $usePostgis) {
            usort($facilities, function ($a, $b) {
                return ($a['jarak_meter'] ?? PHP_FLOAT_MAX) <=> ($b['jarak_meter'] ?? PHP_FLOAT_MAX);
            });
        }

        return [
            'status' => 'success',
            'total_ditemukan' => count($facilities),
            'fasilitas' => $facilities,
        ];
    }

    /**
     * Check whether PostgreSQL has both the PostGIS extension and a native geometry column.
     */
    protected function supportsPostgisGeometry(string $table, string $column): bool
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return false;
        }

        try {
            $hasPostgisExt = ! empty(DB::select("SELECT 1 FROM pg_extension WHERE extname = 'postgis'"));
            if (! $hasPostgisExt) {
                return false;
            }

            return ! empty(DB::select(
                "SELECT 1 FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ? AND column_name = ? AND udt_name = 'geometry'",
                [$table, $column]
            ));
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Calculate Haversine distance in meters between two lat/lng points.
     */
    protected function calculateHaversineDistance(float $latFrom, float $lngFrom, float $latTo, float $lngTo): float
    {
        $earthRadius = 6371000.0;

        $latDelta = deg2rad($latTo - $latFrom);
        $lngDelta = deg2rad($lngTo - $lngFrom);

        $a = sin($latDelta / 2) * sin($latDelta / 2) +
            cos(deg2rad($latFrom)) * cos(deg2rad($latTo)) *
            sin($lngDelta / 2) * sin($lngDelta / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }
}

/**
 * Tool 4: getPopulasiTernak
 * Memperoleh data sebaran jumlah populasi ternak (jantan, betina, total ekor).
 */
class GetPopulasiTernakTool implements ChatbotToolInterface
{
    public function getName(): string
    {
        return 'getPopulasiTernak';
    }

    public function getDescription(): string
    {
        return 'Mengambil data statistik populasi ternak (jantan, betina, total ekor) berdasarkan komoditas dan kecamatan di Kabupaten Banyumas.';
    }

    public function getParametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'komoditas' => [
                    'type' => 'string',
                    'description' => "Nama komoditas ternak, contoh: 'Sapi Potong', 'Sapi Perah', 'Kambing', 'Domba', atau 'Semua Komoditas'.",
                ],
                'nama_kecamatan' => [
                    'type' => 'string',
                    'description' => 'Nama kecamatan spesifik jika ingin memfilter wilayah.',
                ],
                'tahun' => [
                    'type' => 'integer',
                    'description' => 'Tahun sensus atau pencatatan populasi.',
                ],
            ],
            'required' => ['komoditas'],
        ];
    }

    public function execute(array $arguments): array
    {
        $komoditasInput = trim((string) ($arguments['komoditas'] ?? ''));
        $isSemua = empty($komoditasInput) || in_array(strtolower($komoditasInput), ['semua', 'semua komoditas', 'all', 'total', 'seluruh'], true);

        $likeOperator = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

        $query = PopulasiTernak::query();

        if (! $isSemua) {
            $query->whereHas('komoditas', function ($q) use ($komoditasInput, $likeOperator) {
                $q->where('nama', $likeOperator, '%'.$komoditasInput.'%')
                    ->orWhere('kode', strtoupper($komoditasInput));
            });
        }

        $namaKecamatan = ! empty($arguments['nama_kecamatan']) ? trim((string) $arguments['nama_kecamatan']) : null;
        if ($namaKecamatan !== null && $namaKecamatan !== '') {
            $query->whereHas('desa.kecamatan', function ($q) use ($namaKecamatan, $likeOperator) {
                $q->where('nama_kecamatan', $likeOperator, '%'.$namaKecamatan.'%');
            });
        }

        if (! empty($arguments['tahun'])) {
            $query->where('tahun', (int) $arguments['tahun']);
        }

        $desaQuery = clone $query;
        $komoditasQuery = clone $query;
        $topDesa = $desaQuery->with('desa')
            ->selectRaw('desa_id, SUM(jumlah_jantan) as jantan, SUM(jumlah_betina) as betina, SUM(jumlah_total) as total')
            ->groupBy('desa_id')
            ->orderByDesc('total')
            ->limit(5)
            ->get()
            ->map(fn ($r) => [
                'nama_desa' => $r->desa?->nama_desa ?? 'Desa '.$r->desa_id,
                'total' => (int) $r->total,
                'jantan' => (int) $r->jantan,
                'betina' => (int) $r->betina,
            ])->values()->all();

        $stat = $query->selectRaw('
            COALESCE(SUM(jumlah_jantan), 0) as total_jantan,
            COALESCE(SUM(jumlah_betina), 0) as total_betina,
            COALESCE(SUM(jumlah_total), 0) as grand_total
        ')->first();

        $totalJantan = (int) ($stat->total_jantan ?? 0);
        $totalBetina = (int) ($stat->total_betina ?? 0);
        $grandTotal = (int) ($stat->grand_total ?? 0);

        if ($grandTotal === 0 && ($totalJantan + $totalBetina) > 0) {
            $grandTotal = $totalJantan + $totalBetina;
        }

        $rincianKomoditas = [];
        if ($isSemua) {
            $rincianKomoditas = $komoditasQuery->with('komoditas')
                ->selectRaw('komoditas_id, SUM(jumlah_jantan) as jantan, SUM(jumlah_betina) as betina, SUM(jumlah_total) as total')
                ->groupBy('komoditas_id')
                ->orderByDesc('total')
                ->get()
                ->map(fn ($r) => [
                    'komoditas' => $r->komoditas?->nama ?? 'Komoditas '.$r->komoditas_id,
                    'total' => (int) $r->total,
                    'jantan' => (int) $r->jantan,
                    'betina' => (int) $r->betina,
                ])->values()->all();
        }

        $result = [
            'status' => 'success',
            'komoditas' => $isSemua ? 'Semua Komoditas' : $komoditasInput,
            'nama_kecamatan' => $namaKecamatan ? 'Kecamatan '.$namaKecamatan : 'Kabupaten Banyumas (Seluruh Wilayah)',
            'tahun' => ! empty($arguments['tahun']) ? (int) $arguments['tahun'] : 'Semua Periode',
            'total_jantan' => $totalJantan,
            'total_betina' => $totalBetina,
            'grand_total' => $grandTotal,
            'desa_terbanyak' => $topDesa[0] ?? null,
            'rincian_desa' => $topDesa,
        ];

        if ($isSemua) {
            $result['rincian_komoditas'] = $rincianKomoditas;
        }

        return $result;
    }
}
