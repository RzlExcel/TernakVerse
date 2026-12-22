<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Internal\FasilitasRphRequest;
use App\Http\Requests\Internal\KasusPenyakitRequest;
use App\Http\Requests\Internal\PopulasiTernakRequest;
use App\Http\Requests\Internal\ProduksiTernakRequest;
use App\Models\AuditLog;
use App\Models\FasilitasRph;
use App\Models\KasusPenyakit;
use App\Models\Komoditas;
use App\Models\ParameterZonasi;
use App\Models\PopulasiTernak;
use App\Models\ProduksiTernak;
use App\Models\User;
use App\Services\DinasAnalyticsService;
use App\Services\IsoMetadataGeneratorService;
use App\Services\PermissionService;
use App\Services\PopulationSnapshot;
use App\Services\ZoningEngineService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class AdminDataController extends Controller
{
    public function __construct(
        private readonly DinasAnalyticsService $analyticsService
    ) {}

    /**
     * Per-request cache for PostGIS geometry column checks.
     *
     * @var array<string, bool>
     */
    private array $postgisGeometryColumnCache = [];

    private function hasPostgisGeometryColumn(string $table, string $column): bool
    {
        $cacheKey = "{$table}.{$column}";
        if (array_key_exists($cacheKey, $this->postgisGeometryColumnCache)) {
            return $this->postgisGeometryColumnCache[$cacheKey];
        }

        if (DB::getDriverName() !== 'pgsql') {
            return $this->postgisGeometryColumnCache[$cacheKey] = false;
        }

        try {
            $hasPostgis = ! empty(DB::select("SELECT 1 FROM pg_extension WHERE extname = 'postgis'"));
            if (! $hasPostgis) {
                return $this->postgisGeometryColumnCache[$cacheKey] = false;
            }

            $col = DB::selectOne(
                "SELECT 1 FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ? AND column_name = ? AND udt_name = 'geometry'",
                [$table, $column]
            );

            return $this->postgisGeometryColumnCache[$cacheKey] = ($col !== null);
        } catch (\Throwable) {
            return $this->postgisGeometryColumnCache[$cacheKey] = false;
        }
    }

    // =========================================================================
    // 1. CRUD POPULASI TERNAK
    // =========================================================================

    public function indexPopulasi(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'desa_id' => ['nullable', 'integer', 'min:1'],
            'kecamatan_id' => ['nullable', 'integer', 'min:1'],
            'komoditas_id' => ['nullable', 'integer', 'min:1'],
            'tahun' => ['nullable', 'integer', 'min:1'],
            'triwulan' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = PopulasiTernak::with([
            'desa:id,kecamatan_id,nama_desa',
            'desa.kecamatan:id,kode_kecamatan,nama_kecamatan',
            'komoditas:id,kode,nama',
        ])
            ->orderByDesc('tahun')
            ->orderByDesc('triwulan');

        if (! empty($filters['desa_id'])) {
            $query->where('desa_id', (int) $filters['desa_id']);
        }
        if (! empty($filters['kecamatan_id'])) {
            $query->whereHas('desa', fn ($q) => $q->where('kecamatan_id', (int) $filters['kecamatan_id']));
        }
        if (! empty($filters['komoditas_id'])) {
            $query->where('komoditas_id', (int) $filters['komoditas_id']);
        }
        if (! empty($filters['tahun'])) {
            $query->where('tahun', (int) $filters['tahun']);
        }
        if (! empty($filters['triwulan'])) {
            $query->where('triwulan', (int) $filters['triwulan']);
        }

        $payload = $query->paginate(25)->toArray();

        return response()->json($payload);
    }

    public function storePopulasi(PopulasiTernakRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $record = DB::transaction(static function () use ($validated): PopulasiTernak {
            $record = PopulasiTernak::create($validated);

            AuditLog::catat('CREATE', 'populasi_ternak', $record->id, null, $record->toArray());

            $row = DB::table('populasi_ternak')->find($record->id);
            AuditLog::catat('UPDATE', 'population_reviews', $record->id, null, [
                'status' => 'desa',
                'signature' => PopulationSnapshot::signature($row),
                'alasan' => 'Laporan langsung per desa',
            ]);

            return $record;
        });

        $record->load([
            'desa:id,kecamatan_id,nama_desa',
            'desa.kecamatan:id,kode_kecamatan,nama_kecamatan',
            'komoditas:id,kode,nama',
        ]);

        DinasAnalyticsService::invalidateDashboardCaches(
            (int) $record->tahun,
            $record->komoditas?->kode ? [(string) $record->komoditas->kode] : []
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Catatan populasi ternak berhasil disimpan.',
            'data' => $record,
        ], Response::HTTP_CREATED);
    }

    public function showPopulasi(int $id): JsonResponse
    {
        $record = PopulasiTernak::with([
            'desa:id,kecamatan_id,nama_desa',
            'desa.kecamatan:id,kode_kecamatan,nama_kecamatan',
            'komoditas:id,kode,nama',
        ])->findOrFail($id);

        return response()->json(['status' => 'success', 'data' => $record]);
    }

    public function updatePopulasi(PopulasiTernakRequest $request, int $id): JsonResponse
    {
        $record = PopulasiTernak::findOrFail($id);
        $old = $record->toArray();
        $validated = $request->validated();

        $fresh = DB::transaction(static function () use ($record, $old, $validated): PopulasiTernak {
            $record->update($validated);

            $fresh = $record->fresh();

            AuditLog::catat('UPDATE', 'populasi_ternak', $record->id, $old, $fresh->toArray());

            $row = DB::table('populasi_ternak')->find($record->id);
            AuditLog::catat('UPDATE', 'population_reviews', $record->id, null, [
                'status' => 'desa',
                'signature' => PopulationSnapshot::signature($row),
                'alasan' => 'Laporan langsung per desa',
            ]);

            return $fresh;
        });

        DinasAnalyticsService::invalidateDashboardCaches();

        return response()->json([
            'status' => 'success',
            'message' => 'Catatan populasi ternak berhasil diperbarui.',
            'data' => $fresh->load([
                'desa:id,kecamatan_id,nama_desa',
                'desa.kecamatan:id,kode_kecamatan,nama_kecamatan',
                'komoditas:id,kode,nama',
            ]),
        ]);
    }

    public function destroyPopulasi(int $id): JsonResponse
    {
        $record = PopulasiTernak::findOrFail($id);
        $old = $record->toArray();
        $tahun = (int) $record->tahun;
        $komoditasCode = Komoditas::query()->whereKey($record->komoditas_id)->value('kode');
        $record->delete();

        AuditLog::catat('DELETE', 'populasi_ternak', $id, $old, null);

        DinasAnalyticsService::invalidateDashboardCaches(
            $tahun,
            $komoditasCode ? [(string) $komoditasCode] : []
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Catatan populasi ternak berhasil dihapus.',
        ]);
    }

    // =========================================================================
    // 2. CRUD PRODUKSI TERNAK
    // =========================================================================

    public function indexProduksi(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'desa_id' => ['nullable', 'integer', 'min:1'],
            'kecamatan_id' => ['nullable', 'integer', 'min:1'],
            'komoditas_id' => ['nullable', 'integer', 'min:1'],
            'kategori_produksi_id' => ['nullable', 'integer', 'min:1'],
            'tahun' => ['nullable', 'integer', 'min:1'],
            'triwulan' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $query = ProduksiTernak::with([
            'desa:id,kecamatan_id,nama_desa',
            'desa.kecamatan:id,kode_kecamatan,nama_kecamatan',
            'komoditas:id,kode,nama',
            'kategoriProduksi:id,nama,satuan',
        ])
            ->orderByDesc('tahun')
            ->orderByDesc('triwulan')
            ->orderByDesc('id');

        if (! empty($filters['desa_id'])) {
            $query->where('desa_id', (int) $filters['desa_id']);
        }
        if (! empty($filters['kecamatan_id'])) {
            $query->whereHas('desa', fn ($q) => $q->where('kecamatan_id', (int) $filters['kecamatan_id']));
        }
        if (! empty($filters['komoditas_id'])) {
            $query->where('komoditas_id', (int) $filters['komoditas_id']);
        }
        if (! empty($filters['kategori_produksi_id'])) {
            $query->where('kategori_produksi_id', (int) $filters['kategori_produksi_id']);
        }
        if (! empty($filters['tahun'])) {
            $query->where('tahun', (int) $filters['tahun']);
        }
        if (! empty($filters['triwulan'])) {
            $query->where('triwulan', (int) $filters['triwulan']);
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search, 'UTF-8'));
            $pattern = "%{$escaped}%";

            $query->where(function ($q) use ($pattern) {
                $q->whereHas('desa', function ($desaQuery) use ($pattern) {
                    $desaQuery->whereRaw("LOWER(nama_desa) LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereHas('kecamatan', function ($kecQuery) use ($pattern) {
                            $kecQuery->whereRaw("LOWER(nama_kecamatan) LIKE ? ESCAPE '!'", [$pattern]);
                        });
                })
                    ->orWhereHas('komoditas', function ($komQuery) use ($pattern) {
                        $komQuery->whereRaw("LOWER(nama) LIKE ? ESCAPE '!'", [$pattern])
                            ->orWhereRaw("LOWER(kode) LIKE ? ESCAPE '!'", [$pattern]);
                    })
                    ->orWhereHas('kategoriProduksi', function ($katQuery) use ($pattern) {
                        $katQuery->whereRaw("LOWER(nama) LIKE ? ESCAPE '!'", [$pattern]);
                    });
            });
        }

        $summaryRow = (clone $query)
            ->toBase()
            ->reorder()
            ->join('kategori_produksi as kp', 'kp.id', '=', 'produksi_ternak.kategori_produksi_id')
            ->join('komoditas as k', 'k.id', '=', 'produksi_ternak.komoditas_id')
            ->select([
                DB::raw('COUNT(*) as total_records'),
                ...$this->analyticsService->canonicalProductionSumExpressions(
                    'produksi_ternak',
                    'kp',
                    'k',
                    'daging',
                    'susu',
                    'telur'
                ),
            ])
            ->first();

        $payload = $query->paginate(25)->toArray();
        $payload['summary'] = [
            'daging' => round((float) ($summaryRow->daging ?? 0), 2),
            'susu' => round((float) ($summaryRow->susu ?? 0), 2),
            'telur' => round((float) ($summaryRow->telur ?? 0), 2),
            'total_records' => (int) ($summaryRow->total_records ?? 0),
        ];

        return response()->json($payload);
    }

    public function produksiOptions(): JsonResponse
    {
        $desa = DB::table('desa as d')
            ->leftJoin('kecamatan as k', 'k.id', '=', 'd.kecamatan_id')
            ->select([
                'd.id',
                'd.nama_desa',
                'd.kecamatan_id',
                'k.nama_kecamatan',
            ])
            ->orderBy('k.nama_kecamatan')
            ->orderBy('d.nama_desa')
            ->get();

        $komoditas = DB::table('komoditas')
            ->select(['id', 'kode', 'nama'])
            ->orderBy('id')
            ->get();

        $kategoriProduksi = DB::table('kategori_produksi')
            ->select(['id', 'nama', 'satuan'])
            ->orderBy('id')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => [
                'desa' => $desa,
                'komoditas' => $komoditas,
                'kategori_produksi' => $kategoriProduksi,
            ],
        ]);
    }

    public function storeProduksi(ProduksiTernakRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $record = ProduksiTernak::create($validated);

        AuditLog::catat('CREATE', 'produksi_ternak', $record->id, null, $record->toArray());

        $record->load([
            'desa:id,kecamatan_id,nama_desa',
            'desa.kecamatan:id,kode_kecamatan,nama_kecamatan',
            'komoditas:id,kode,nama',
            'kategoriProduksi:id,nama,satuan',
        ]);

        DinasAnalyticsService::invalidateDashboardCaches(
            (int) $record->tahun,
            $record->komoditas?->kode ? [(string) $record->komoditas->kode] : []
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Catatan hasil produksi berhasil disimpan.',
            'data' => $record,
        ], Response::HTTP_CREATED);
    }

    public function showProduksi(int $id): JsonResponse
    {
        $record = ProduksiTernak::with([
            'desa:id,kecamatan_id,nama_desa',
            'desa.kecamatan:id,kode_kecamatan,nama_kecamatan',
            'komoditas:id,kode,nama',
            'kategoriProduksi:id,nama,satuan',
        ])->findOrFail($id);

        return response()->json(['status' => 'success', 'data' => $record]);
    }

    public function updateProduksi(ProduksiTernakRequest $request, int $id): JsonResponse
    {
        $record = ProduksiTernak::findOrFail($id);
        $old = $record->toArray();

        $record->update($request->validated());

        $fresh = $record->fresh([
            'desa:id,kecamatan_id,nama_desa',
            'desa.kecamatan:id,kode_kecamatan,nama_kecamatan',
            'komoditas:id,kode,nama',
            'kategoriProduksi:id,nama,satuan',
        ]);

        AuditLog::catat('UPDATE', 'produksi_ternak', $record->id, $old, $fresh->toArray());

        $affectedKomoditasIds = array_values(array_unique(array_filter([
            (int) ($old['komoditas_id'] ?? 0),
            (int) $fresh->komoditas_id,
        ])));
        $komoditasCodes = $affectedKomoditasIds !== []
            ? Komoditas::query()->whereIn('id', $affectedKomoditasIds)->pluck('kode')->filter()->values()->all()
            : [];
        $affectedYears = array_values(array_unique(array_map(
            'intval',
            array_filter([$old['tahun'] ?? null, $fresh->tahun], static fn ($year): bool => $year !== null)
        )));
        foreach ($affectedYears as $tahun) {
            DinasAnalyticsService::invalidateDashboardCaches($tahun, $komoditasCodes);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Catatan hasil produksi berhasil diperbarui.',
            'data' => $fresh,
        ]);
    }

    public function destroyProduksi(int $id): JsonResponse
    {
        $record = ProduksiTernak::findOrFail($id);
        $old = $record->toArray();
        $tahun = (int) $record->tahun;
        $komoditasCode = Komoditas::query()->whereKey($record->komoditas_id)->value('kode');
        $record->delete();

        AuditLog::catat('DELETE', 'produksi_ternak', $id, $old, null);

        DinasAnalyticsService::invalidateDashboardCaches(
            $tahun,
            $komoditasCode ? [(string) $komoditasCode] : []
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Catatan hasil produksi berhasil dihapus.',
        ]);
    }

    // =========================================================================
    // 3. CRUD KASUS PENYAKIT (SURVEILANS WABAH)
    // =========================================================================

    public function indexKasus(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'desa_id' => ['nullable', 'integer', 'min:1'],
            'kecamatan_id' => ['nullable', 'integer', 'min:1'],
            'penyakit_id' => ['nullable', 'integer', 'min:1'],
            'komoditas_id' => ['nullable', 'integer', 'min:1'],
            'tahun' => ['nullable', 'integer', 'min:1'],
            'triwulan' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = KasusPenyakit::with([
            'desa:id,kecamatan_id,nama_desa',
            'desa.kecamatan:id,kode_kecamatan,nama_kecamatan',
            'komoditas:id,kode,nama',
            'penyakit:id,kode,nama,tingkat_bahaya',
        ])
            ->orderByDesc('tanggal_laporan');

        if (! empty($filters['desa_id'])) {
            $query->where('desa_id', (int) $filters['desa_id']);
        }
        if (! empty($filters['kecamatan_id'])) {
            $query->whereHas('desa', fn ($q) => $q->where('kecamatan_id', (int) $filters['kecamatan_id']));
        }
        if (! empty($filters['penyakit_id'])) {
            $query->where('penyakit_id', (int) $filters['penyakit_id']);
        }
        if (! empty($filters['komoditas_id'])) {
            $query->where('komoditas_id', (int) $filters['komoditas_id']);
        }
        if (! empty($filters['tahun'])) {
            $query->where('tahun', (int) $filters['tahun']);
        }
        if (! empty($filters['triwulan'])) {
            $query->where('triwulan', (int) $filters['triwulan']);
        }

        $payload = $query->paginate(25)->toArray();

        return response()->json($payload);
    }

    public function storeKasus(KasusPenyakitRequest $request, ZoningEngineService $engine): JsonResponse
    {
        $validated = $request->validated();
        $record = KasusPenyakit::create($validated);

        AuditLog::catat('CREATE', 'kasus_penyakit', $record->id, null, $record->toArray());

        // Otomasi pembaruan EWS jika ada kasus baru
        $engine->recalculateZoning($record->tahun, $record->triwulan);

        return response()->json([
            'status' => 'success',
            'message' => 'Laporan kejadian kasus penyakit berhasil dicatat dan zonasi EWS otomatis diperbarui.',
            'data' => $record->load([
                'desa:id,kecamatan_id,nama_desa',
                'desa.kecamatan:id,kode_kecamatan,nama_kecamatan',
                'komoditas:id,kode,nama',
                'penyakit:id,kode,nama,tingkat_bahaya',
            ]),
        ], Response::HTTP_CREATED);
    }

    public function showKasus(int $id): JsonResponse
    {
        $record = KasusPenyakit::with([
            'desa:id,kecamatan_id,nama_desa',
            'desa.kecamatan:id,kode_kecamatan,nama_kecamatan',
            'komoditas:id,kode,nama',
            'penyakit:id,kode,nama,tingkat_bahaya',
        ])->findOrFail($id);

        return response()->json(['status' => 'success', 'data' => $record]);
    }

    public function updateKasus(KasusPenyakitRequest $request, int $id, ZoningEngineService $engine): JsonResponse
    {
        $record = KasusPenyakit::findOrFail($id);
        $old = $record->toArray();

        $record->update($request->validated());

        AuditLog::catat('UPDATE', 'kasus_penyakit', $record->id, $old, $record->fresh()->toArray());

        // Otomasi pembaruan EWS
        $engine->recalculateZoning($record->tahun, $record->triwulan);

        return response()->json([
            'status' => 'success',
            'message' => 'Laporan kejadian kasus penyakit berhasil diperbarui.',
            'data' => $record->fresh([
                'desa:id,kecamatan_id,nama_desa',
                'desa.kecamatan:id,kode_kecamatan,nama_kecamatan',
                'komoditas:id,kode,nama',
                'penyakit:id,kode,nama,tingkat_bahaya',
            ]),
        ]);
    }

    public function destroyKasus(int $id, ZoningEngineService $engine): JsonResponse
    {
        $record = KasusPenyakit::findOrFail($id);
        $old = $record->toArray();
        $tahun = $record->tahun;
        $triwulan = $record->triwulan;

        $record->delete();

        AuditLog::catat('DELETE', 'kasus_penyakit', $id, $old, null);

        // Rekalkulasi EWS
        $engine->recalculateZoning($tahun, $triwulan);

        return response()->json([
            'status' => 'success',
            'message' => 'Catatan kasus penyakit berhasil dihapus.',
        ]);
    }

    // =========================================================================
    // 4. CRUD FASILITAS RPH (RUMAH POTONG HEWAN)
    // =========================================================================

    public function indexRph(): JsonResponse
    {
        $rphs = FasilitasRph::with('kecamatan:id,kode_kecamatan,nama_kecamatan')->withGeoJson('geom_titik')->get();

        return response()->json(['status' => 'success', 'data' => $rphs]);
    }

    public function storeRph(FasilitasRphRequest $request): JsonResponse
    {
        try {
            $val = $request->validated();
            $lng = (float) $val['longitude'];
            $lat = (float) $val['latitude'];

            $rph = new FasilitasRph;
            $rph->kecamatan_id = $val['kecamatan_id'];
            $rph->nama_rph = $val['nama_rph'];
            $rph->alamat_lengkap = $val['alamat_lengkap'];
            $rph->jenis_pengelola = $val['jenis_pengelola'];
            $rph->jenis_hewan_potong = $val['jenis_hewan_potong'];
            $rph->kapasitas_potong_ekor_hari = $val['kapasitas_potong_ekor_hari'];
            $rph->status_operasional = $val['status_operasional'];
            $rph->nomor_kontak = $val['nomor_kontak'] ?? null;

            $rph->geom_titik = [
                'type' => 'Point',
                'coordinates' => [$lng, $lat],
            ];
            $rph->save();

            if ($this->hasPostgisGeometryColumn('fasilitas_rph', 'geom_titik')) {
                DB::statement(
                    'UPDATE fasilitas_rph SET geom_titik = ST_SetSRID(ST_MakePoint(?, ?), 4326) WHERE id = ?',
                    [$lng, $lat, $rph->id]
                );
            }

            AuditLog::catat('CREATE', 'fasilitas_rph', $rph->id, null, $val);

            return response()->json([
                'status' => 'success',
                'message' => 'Fasilitas RPH baru berhasil ditambahkan.',
                'data' => $rph->load('kecamatan:id,kode_kecamatan,nama_kecamatan'),
            ], Response::HTTP_CREATED);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Gagal menambahkan fasilitas RPH: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Terjadi kesalahan sistem saat menyimpan data fasilitas RPH.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function showRph(int $id): JsonResponse
    {
        $rph = FasilitasRph::with('kecamatan:id,kode_kecamatan,nama_kecamatan')->withGeoJson('geom_titik')->findOrFail($id);

        return response()->json(['status' => 'success', 'data' => $rph]);
    }

    public function updateRph(FasilitasRphRequest $request, int $id): JsonResponse
    {
        try {
            $rph = FasilitasRph::findOrFail($id);
            $old = $rph->toArray();
            $val = $request->validated();
            $lng = (float) $val['longitude'];
            $lat = (float) $val['latitude'];

            $rph->kecamatan_id = $val['kecamatan_id'];
            $rph->nama_rph = $val['nama_rph'];
            $rph->alamat_lengkap = $val['alamat_lengkap'];
            $rph->jenis_pengelola = $val['jenis_pengelola'];
            $rph->jenis_hewan_potong = $val['jenis_hewan_potong'];
            $rph->kapasitas_potong_ekor_hari = $val['kapasitas_potong_ekor_hari'];
            $rph->status_operasional = $val['status_operasional'];
            $rph->nomor_kontak = $val['nomor_kontak'] ?? null;

            $rph->geom_titik = [
                'type' => 'Point',
                'coordinates' => [$lng, $lat],
            ];
            $rph->save();

            if ($this->hasPostgisGeometryColumn('fasilitas_rph', 'geom_titik')) {
                DB::statement(
                    'UPDATE fasilitas_rph SET geom_titik = ST_SetSRID(ST_MakePoint(?, ?), 4326) WHERE id = ?',
                    [$lng, $lat, $rph->id]
                );
            }

            AuditLog::catat('UPDATE', 'fasilitas_rph', $rph->id, $old, $val);

            return response()->json([
                'status' => 'success',
                'message' => 'Data fasilitas RPH berhasil diperbarui.',
                'data' => $rph->fresh('kecamatan:id,kode_kecamatan,nama_kecamatan'),
            ]);
        } catch (ValidationException|ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Gagal memperbarui fasilitas RPH: '.$e->getMessage(), [
                'id' => $id,
                'exception' => $e,
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Terjadi kesalahan sistem saat memperbarui data fasilitas RPH.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function destroyRph(int $id): JsonResponse
    {
        $rph = FasilitasRph::findOrFail($id);
        $old = $rph->toArray();
        $rph->delete();

        AuditLog::catat('DELETE', 'fasilitas_rph', $id, $old, null);

        return response()->json([
            'status' => 'success',
            'message' => 'Fasilitas RPH berhasil dihapus.',
        ]);
    }

    // =========================================================================
    // 5. PENGATURAN PARAMETER AMBANG BATAS EWS
    // =========================================================================

    public function getParameters(): JsonResponse
    {
        $params = ParameterZonasi::with('penyakit')->get();

        return response()->json(['status' => 'success', 'data' => $params]);
    }

    public function updateParameters(Request $request, ZoningEngineService $engine): JsonResponse
    {
        $old = ParameterZonasi::all()->toArray();

        if ($request->has('parameters')) {
            $request->validate([
                'parameters' => ['required', 'array'],
                'parameters.*.id' => ['required', 'integer', 'exists:parameter_zonasi,id'],
                'parameters.*.ambang_kuning_maks' => ['required', 'integer', 'min:1'],
                'parameters.*.ambang_merah_min' => ['nullable', 'integer', 'gt:parameters.*.ambang_kuning_maks'],
                'parameters.*.jendela_hari_aktif' => ['nullable', 'integer', 'min:1', 'max:90'],
            ]);
            $items = $request->input('parameters');
        } else {
            $kuningRuleField = $request->filled('ambang_kuning_maks')
                ? 'gt:ambang_kuning_maks'
                : ($request->filled('ambang_kuning') ? 'gt:ambang_kuning' : 'min:6');

            $val = $request->validate([
                'id' => ['nullable', 'integer', 'exists:parameter_zonasi,id'],
                'penyakit_id' => ['nullable', 'integer', 'exists:penyakit,id'],
                'ambang_kuning_maks' => ['nullable', 'integer', 'min:1'],
                'ambang_kuning' => ['nullable', 'integer', 'min:1'],
                'ambang_merah_min' => ['nullable', 'integer', $kuningRuleField],
                'jendela_hari_aktif' => ['nullable', 'integer', 'min:1', 'max:90'],
            ]);
            if (! empty($val['id'])) {
                $paramId = (int) $val['id'];
            } elseif (! empty($val['penyakit_id'])) {
                $paramByPenyakit = ParameterZonasi::where('penyakit_id', (int) $val['penyakit_id'])->first();
                if (! $paramByPenyakit) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Parameter zonasi untuk penyakit yang dipilih tidak ditemukan.',
                    ], Response::HTTP_NOT_FOUND);
                }
                $paramId = (int) $paramByPenyakit->id;
            } else {
                $firstParam = ParameterZonasi::first();
                $paramId = (int) ($firstParam?->id ?? 1);
            }
            $kuning = (int) ($val['ambang_kuning_maks'] ?? ($val['ambang_kuning'] ?? 5));
            $merahMin = isset($val['ambang_merah_min']) ? (int) $val['ambang_merah_min'] : ($kuning + 1);
            $items = [
                [
                    'id' => $paramId,
                    'ambang_kuning_maks' => $kuning,
                    'ambang_merah_min' => $merahMin,
                    'jendela_hari_aktif' => $val['jendela_hari_aktif'] ?? 30,
                ],
            ];
        }

        foreach ($items as $item) {
            $kuningMaks = (int) $item['ambang_kuning_maks'];
            $merahMin = isset($item['ambang_merah_min']) && $item['ambang_merah_min'] !== null
                ? (int) $item['ambang_merah_min']
                : ($kuningMaks + 1);
            $updateData = [
                'ambang_kuning_maks' => $kuningMaks,
                'ambang_merah_min' => $merahMin,
            ];
            if (! empty($item['jendela_hari_aktif'])) {
                $updateData['jendela_hari_aktif'] = $item['jendela_hari_aktif'];
            }
            ParameterZonasi::where('id', $item['id'])->update($updateData);
        }

        AuditLog::catat('CONFIG_CHANGE', 'parameter_zonasi', null, $old, $items);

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

        $canRecalculate = $user !== null && app(PermissionService::class)->hasPermission($user, 'ews.recalculate');
        $recalculationSummary = null;

        if ($canRecalculate) {
            // Jalankan rekalkulasi ulang zonasi seluruh periode aktif dengan ambang batas baru
            $recalculationSummary = $engine->recalculateActivePeriods(
                $request->integer('tahun') ?: null,
                $request->integer('triwulan') ?: null
            );
        }

        DinasAnalyticsService::invalidateDashboardCaches();

        return response()->json([
            'status' => 'success',
            'message' => $canRecalculate
                ? 'Ambang batas parameter EWS berhasil diperbarui dan zonasi wilayah otomatis disesuaikan.'
                : 'Ambang batas parameter EWS berhasil diperbarui. Rekalkulasi zonasi dilewati karena akun tidak memiliki izin ews.recalculate.',
            'recalculated' => $canRecalculate,
            'recalculation_summary' => $recalculationSummary,
            'data' => ParameterZonasi::with('penyakit')->get(),
        ]);
    }

    // =========================================================================
    // 6. EKSPOR DATA KUGI (GEOJSON) & METADATA ISO 19115 XML
    // =========================================================================

    public function eksporKugi(): JsonResponse
    {
        try {
            $hasKambingPerah = Schema::hasColumn('v_kugi_administrasi_ar_peternakan', 'pop_kambingperah');
            $selectColumns = [
                'objectid', 'wadmkc', 'kdcpum',
                'pop_sapipotong', 'pop_sapiperah', 'pop_kambing',
                ...($hasKambingPerah ? ['pop_kambingperah'] : []),
                'pop_domba', 'pop_ayampotong', 'pop_ayamtelur', 'pop_total',
                'fcode', 'metadata', 'shape', 'srs_id', 'remark',
            ];

            if ($this->hasPostgisGeometryColumn('v_kugi_administrasi_ar_peternakan', 'geom')) {
                $rows = DB::table('v_kugi_administrasi_ar_peternakan')
                    ->select([...$selectColumns, DB::raw('ST_AsGeoJSON(geom) as geojson')])
                    ->get();
            } else {
                $rows = DB::table('v_kugi_administrasi_ar_peternakan')
                    ->select([...$selectColumns, 'geom as geojson'])
                    ->get();
            }

            $features = $rows->map(function ($r) {
                return [
                    'type' => 'Feature',
                    'id' => $r->objectid,
                    'geometry' => is_string($r->geojson) ? json_decode($r->geojson, true) : $r->geojson,
                    'properties' => [
                        'OBJECTID' => $r->objectid,
                        'WADMKC' => $r->wadmkc,
                        'KDCPUM' => $r->kdcpum,
                        'POP_SAPIPOTONG' => (int) $r->pop_sapipotong,
                        'POP_SAPIPERAH' => (int) $r->pop_sapiperah,
                        'POP_KAMBING' => (int) $r->pop_kambing,
                        'POP_KAMBINGPERAH' => (int) ($r->pop_kambingperah ?? 0),
                        'POP_DOMBA' => (int) $r->pop_domba,
                        'POP_AYAMPOTONG' => (int) $r->pop_ayampotong,
                        'POP_AYAMTELUR' => (int) $r->pop_ayamtelur,
                        'POP_TOTAL' => (int) $r->pop_total,
                        'FCODE' => $r->fcode,
                        'METADATA' => $r->metadata,
                        'SRS_ID' => $r->srs_id,
                        'REMARK' => $r->remark,
                    ],
                ];
            });

            return response()->json([
                'type' => 'FeatureCollection',
                'name' => 'ADMINISTRASI_AR_PETERNAKAN_BMS_2026',
                'crs' => [
                    'type' => 'name',
                    'properties' => ['name' => 'urn:ogc:def:crs:OGC:1.3:CRS84'],
                ],
                'features' => $features,
            ]);
        } catch (\Throwable $e) {
            Log::error('Gagal mengekspor data KUGI: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Terjadi kesalahan sistem saat mengekspor data geospasial KUGI.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    public function eksporIsoXml(Request $request, IsoMetadataGeneratorService $iso): Response|JsonResponse
    {
        try {
            $rawType = (string) $request->query('tipe', 'PETERNAKAN');
            $normalizedType = strtolower(trim($rawType));

            $allowedTypes = [
                'peternakan' => 'PETERNAKAN',
                'penyakit' => 'PENYAKIT',
                'fasilitas' => 'FASILITAS',
                'populasi' => 'POPULASI',
                'kasus' => 'KASUS',
                'komoditas' => 'KOMODITAS',
            ];

            if (! array_key_exists($normalizedType, $allowedTypes)) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Tipe metadata ISO XML '{$rawType}' tidak valid. Tipe yang diizinkan: ".implode(', ', array_keys($allowedTypes)).'.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            $type = $allowedTypes[$normalizedType];
            $xml = $iso->generateIso19115Xml($type);
            $safeFilenameType = preg_replace('/[^A-Za-z0-9_-]/', '', $type);

            return response($xml, 200, [
                'Content-Type' => 'application/xml; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="ISO-19115-'.$safeFilenameType.'-BANYUMAS.xml"',
            ]);
        } catch (\Throwable $e) {
            Log::error('Gagal mengekspor metadata ISO XML: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Terjadi kesalahan sistem saat mengekspor metadata ISO 19115 XML.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
}
