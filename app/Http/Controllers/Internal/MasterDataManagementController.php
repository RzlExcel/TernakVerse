<?php

declare(strict_types=1);

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\FasilitasRph;
use App\Models\KasusPenyakit;
use App\Models\KategoriProduksi;
use App\Models\Kecamatan;
use App\Models\Komoditas;
use App\Models\ParameterZonasi;
use App\Models\Penyakit;
use App\Models\PopulasiTernak;
use App\Models\User;
use App\Services\DinasAnalyticsService;
use App\Services\PermissionService;
use App\Services\PopulationSnapshot;
use App\Services\ZoningEngineService;
use Illuminate\Cache\TaggableStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class MasterDataManagementController extends Controller
{
    /**
     * Display a listing of master data (commodities, facilities, and kecamatan HMT).
     */
    public function index(): JsonResponse
    {
        $komoditas = Komoditas::select(['id', 'kode', 'nama', 'kelompok', 'aktif'])
            ->orderBy('id')
            ->get();

        $fasilitasRecords = FasilitasRph::with('kecamatan')
            ->withGeoJson('geom_titik')
            ->orderBy('id')
            ->get();

        $fasilitas = $fasilitasRecords->map(function (FasilitasRph $f): array {
            [$lng, $lat] = $this->extractPointCoordinates($f->geom_titik);

            $item = $f->toArray();
            $item['lat'] = $lat;
            $item['lng'] = $lng;
            $item['latitude'] = $lat;
            $item['longitude'] = $lng;

            return $item;
        });

        $kecamatan = Kecamatan::select(['id', 'kode_kecamatan', 'nama_kecamatan', 'luas_hmt_ha'])
            ->orderBy('id')
            ->get();

        $penyakit = Penyakit::with('parameterZonasi')
            ->orderBy('id')
            ->get();

        $kategoriProduksi = KategoriProduksi::orderBy('id')
            ->get();

        return response()->json([
            'status' => 'success',
            'komoditas' => $komoditas,
            'fasilitas' => $fasilitas,
            'kecamatan' => $kecamatan,
            'penyakit' => $penyakit,
            'kategori_produksi' => $kategoriProduksi,
            'data' => [
                'komoditas' => $komoditas,
                'fasilitas' => $fasilitas,
                'kecamatan' => $kecamatan,
                'penyakit' => $penyakit,
                'kategori_produksi' => $kategoriProduksi,
            ],
        ]);
    }

    /**
     * Store a newly created commodity.
     */
    public function storeKomoditas(Request $request): JsonResponse
    {
        if ($request->has('kode') && is_string($request->input('kode'))) {
            $request->merge(['kode' => strtoupper(trim($request->input('kode')))]);
        }

        $validated = $request->validate([
            'kode' => ['required', 'string', 'max:50', 'unique:komoditas,kode'],
            'nama' => ['required', 'string', 'max:100'],
            'kelompok' => ['required', 'string', Rule::in(['Ternak Besar', 'Ternak Kecil', 'Unggas'])],
            'aktif' => ['nullable', 'boolean'],
        ]);

        $komoditas = Komoditas::create([
            'kode' => $validated['kode'],
            'nama' => $validated['nama'],
            'kelompok' => $validated['kelompok'],
            'aktif' => $request->boolean('aktif', true),
        ]);

        AuditLog::catat('CREATE', 'komoditas', (int) $komoditas->id, null, $komoditas->toArray());

        return response()->json([
            'status' => 'success',
            'message' => 'Komoditas berhasil ditambahkan.',
            'data' => $komoditas,
        ], Response::HTTP_CREATED);
    }

    /**
     * Update an existing commodity.
     */
    public function updateKomoditas(Request $request, int $id): JsonResponse
    {
        $komoditas = Komoditas::findOrFail($id);
        $old = $komoditas->toArray();

        $validated = $request->validate([
            'nama' => ['sometimes', 'required', 'string', 'max:100'],
            'kelompok' => ['sometimes', 'required', 'string', Rule::in(['Ternak Besar', 'Ternak Kecil', 'Unggas'])],
            'aktif' => ['sometimes', 'boolean'],
        ]);

        $komoditas->update($validated);

        AuditLog::catat('UPDATE', 'komoditas', (int) $komoditas->id, $old, $komoditas->fresh()->toArray());

        return response()->json([
            'status' => 'success',
            'message' => 'Komoditas berhasil diperbarui.',
            'data' => $komoditas->fresh(),
        ]);
    }

    /**
     * Delete or deactivate a commodity.
     */
    public function destroyKomoditas(int $id): JsonResponse
    {
        $komoditas = Komoditas::findOrFail($id);
        $old = $komoditas->toArray();

        $hasRelations = $komoditas->populasiTernak()->exists()
            || $komoditas->produksiTernak()->exists()
            || $komoditas->kasusPenyakit()->exists();

        if ($hasRelations) {
            $komoditas->update(['aktif' => false]);
            AuditLog::catat('UPDATE', 'komoditas', (int) $komoditas->id, $old, $komoditas->fresh()->toArray());

            return response()->json([
                'status' => 'success',
                'message' => 'Komoditas memiliki riwayat transaksi/data terkait, status berhasil dinonaktifkan.',
                'data' => $komoditas->fresh(),
            ]);
        }

        $komoditas->delete();
        AuditLog::catat('DELETE', 'komoditas', $id, $old, null);

        return response()->json([
            'status' => 'success',
            'message' => 'Komoditas berhasil dihapus.',
        ]);
    }

    /**
     * Normalize friendly operational status labels to canonical DB values before validation.
     */
    protected function normalizeStatusOperasional(Request $request): void
    {
        if (! $request->has('status_operasional') || ! is_string($request->input('status_operasional'))) {
            return;
        }

        $raw = trim($request->input('status_operasional'));
        $normalized = match (strtolower($raw)) {
            'aktif', 'aktif operasional', 'beroperasi' => 'Aktif',
            'renovasi', 'pemeliharaan', 'pemeliharaan terjadwal', 'perbaikan' => 'Renovasi',
            'tidak aktif', 'non-aktif', 'non-aktif sementara', 'nonaktif', 'non aktif', 'tutup' => 'Tidak Aktif',
            default => $raw,
        };

        $request->merge(['status_operasional' => $normalized]);
    }

    /**
     * Store a newly created facility (RPH, Puskeswan, Pasar Hewan).
     */
    public function storeFasilitas(Request $request): JsonResponse
    {
        if (! $request->has('lat') && $request->has('latitude')) {
            $request->merge(['lat' => $request->input('latitude')]);
        }
        if (! $request->has('lng') && $request->has('longitude')) {
            $request->merge(['lng' => $request->input('longitude')]);
        }
        $this->normalizeStatusOperasional($request);

        $validated = $request->validate([
            'kecamatan_id' => ['required', 'integer', 'exists:kecamatan,id'],
            'nama_rph' => ['required', 'string', 'max:150'],
            'alamat_lengkap' => ['required', 'string'],
            'tipe_fasilitas' => ['required', 'string', Rule::in(['RPH', 'Puskeswan', 'Pasar Hewan'])],
            'status_operasional' => ['required', 'string', Rule::in(['Aktif', 'Tidak Aktif', 'Renovasi'])],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'hari_pasaran' => ['nullable', 'string', 'max:100'],
            'wilayah_binaan' => ['nullable', 'string'],
            'penanggung_jawab' => ['nullable', 'string', 'max:150'],
            'nomor_kontak' => ['nullable', 'string', 'max:50'],
            'jenis_pengelola' => ['nullable', 'string', 'max:50'],
            'jenis_hewan_potong' => ['nullable', 'string', 'max:100'],
            'kapasitas_potong_ekor_hari' => ['nullable', 'integer', 'min:0'],
        ]);

        $lat = (float) $validated['lat'];
        $lng = (float) $validated['lng'];

        $facility = new FasilitasRph;
        $facility->kecamatan_id = (int) $validated['kecamatan_id'];
        $facility->nama_rph = $validated['nama_rph'];
        $facility->alamat_lengkap = $validated['alamat_lengkap'];
        $facility->tipe_fasilitas = $validated['tipe_fasilitas'];
        $facility->status_operasional = $validated['status_operasional'];
        $facility->hari_pasaran = $validated['hari_pasaran'] ?? null;
        $facility->wilayah_binaan = $validated['wilayah_binaan'] ?? null;
        $facility->penanggung_jawab = $validated['penanggung_jawab'] ?? null;
        $facility->nomor_kontak = $validated['nomor_kontak'] ?? null;
        $facility->jenis_pengelola = $validated['jenis_pengelola'] ?? 'Pemerintah';
        $facility->jenis_hewan_potong = $validated['jenis_hewan_potong'] ?? null;
        $facility->kapasitas_potong_ekor_hari = (int) ($validated['kapasitas_potong_ekor_hari'] ?? 0);

        $facility->geom_titik = [
            'type' => 'Point',
            'coordinates' => [$lng, $lat],
        ];

        $facility->save();

        if ($this->hasPostgisGeometryColumn('fasilitas_rph', 'geom_titik')) {
            DB::statement('UPDATE fasilitas_rph SET geom_titik = ST_SetSRID(ST_MakePoint(?, ?), 4326) WHERE id = ?', [$lng, $lat, $facility->id]);
        }

        AuditLog::catat('CREATE', 'fasilitas_rph', (int) $facility->id, null, $facility->toArray());

        $result = $facility->fresh('kecamatan');
        $data = $result ? $result->toArray() : $facility->toArray();
        $data['lat'] = $lat;
        $data['lng'] = $lng;

        return response()->json([
            'status' => 'success',
            'message' => 'Fasilitas baru berhasil disimpan.',
            'data' => $data,
        ], Response::HTTP_CREATED);
    }

    /**
     * Update an existing facility.
     */
    public function updateFasilitas(Request $request, int $id): JsonResponse
    {
        if (! $request->has('lat') && $request->has('latitude')) {
            $request->merge(['lat' => $request->input('latitude')]);
        }
        if (! $request->has('lng') && $request->has('longitude')) {
            $request->merge(['lng' => $request->input('longitude')]);
        }
        $this->normalizeStatusOperasional($request);

        $facility = FasilitasRph::withGeoJson('geom_titik')->findOrFail($id);
        $old = $facility->toArray();

        $validated = $request->validate([
            'kecamatan_id' => ['sometimes', 'required', 'integer', 'exists:kecamatan,id'],
            'nama_rph' => ['sometimes', 'required', 'string', 'max:150'],
            'alamat_lengkap' => ['sometimes', 'required', 'string'],
            'tipe_fasilitas' => ['sometimes', 'required', 'string', Rule::in(['RPH', 'Puskeswan', 'Pasar Hewan'])],
            'status_operasional' => ['sometimes', 'required', 'string', Rule::in(['Aktif', 'Tidak Aktif', 'Renovasi'])],
            'lat' => ['sometimes', 'required', 'numeric', 'between:-90,90'],
            'lng' => ['sometimes', 'required', 'numeric', 'between:-180,180'],
            'hari_pasaran' => ['nullable', 'string', 'max:100'],
            'wilayah_binaan' => ['nullable', 'string'],
            'penanggung_jawab' => ['nullable', 'string', 'max:150'],
            'nomor_kontak' => ['nullable', 'string', 'max:50'],
            'jenis_pengelola' => ['nullable', 'string', 'max:50'],
            'jenis_hewan_potong' => ['nullable', 'string', 'max:100'],
            'kapasitas_potong_ekor_hari' => ['nullable', 'integer', 'min:0'],
        ]);

        foreach ([
            'kecamatan_id',
            'nama_rph',
            'alamat_lengkap',
            'tipe_fasilitas',
            'status_operasional',
            'hari_pasaran',
            'wilayah_binaan',
            'penanggung_jawab',
            'nomor_kontak',
            'jenis_pengelola',
            'jenis_hewan_potong',
            'kapasitas_potong_ekor_hari',
        ] as $field) {
            if (array_key_exists($field, $validated)) {
                $facility->{$field} = $validated[$field];
            }
        }

        $newLng = null;
        $newLat = null;

        if (isset($validated['lat']) || isset($validated['lng'])) {
            [$existingLng, $existingLat] = $this->extractPointCoordinates($facility->geom_titik);

            if (($existingLng === null || $existingLat === null) && $this->hasPostgisGeometryColumn('fasilitas_rph', 'geom_titik')) {
                try {
                    $pt = DB::selectOne('SELECT ST_X(geom_titik) AS lng, ST_Y(geom_titik) AS lat FROM fasilitas_rph WHERE id = ?', [$facility->id]);
                    if ($pt !== null && $pt->lng !== null && $pt->lat !== null) {
                        $existingLng = (float) $pt->lng;
                        $existingLat = (float) $pt->lat;
                    }
                } catch (\Throwable) {
                    // Fallback gracefully if PostGIS extraction fails
                }
            }

            $newLng = isset($validated['lng']) ? (float) $validated['lng'] : $existingLng;
            $newLat = isset($validated['lat']) ? (float) $validated['lat'] : $existingLat;

            if ($newLng !== null && $newLat !== null) {
                $facility->geom_titik = [
                    'type' => 'Point',
                    'coordinates' => [$newLng, $newLat],
                ];
            }
        }

        $facility->save();

        if (isset($newLng, $newLat) && $newLng !== null && $newLat !== null && $this->hasPostgisGeometryColumn('fasilitas_rph', 'geom_titik')) {
            DB::statement('UPDATE fasilitas_rph SET geom_titik = ST_SetSRID(ST_MakePoint(?, ?), 4326) WHERE id = ?', [$newLng, $newLat, $facility->id]);
        }

        AuditLog::catat('UPDATE', 'fasilitas_rph', (int) $facility->id, $old, $facility->fresh()->toArray());

        return response()->json([
            'status' => 'success',
            'message' => 'Data fasilitas berhasil diperbarui.',
            'data' => $facility->fresh('kecamatan'),
        ]);
    }

    /**
     * Delete a facility.
     */
    public function destroyFasilitas(int $id): JsonResponse
    {
        $facility = FasilitasRph::withGeoJson('geom_titik')->findOrFail($id);
        $old = $facility->toArray();
        $facility->delete();

        AuditLog::catat('DELETE', 'fasilitas_rph', $id, $old, null);

        return response()->json([
            'status' => 'success',
            'message' => 'Fasilitas berhasil dihapus.',
        ]);
    }

    /**
     * Update forage land area (luas_hmt_ha) for a kecamatan.
     */
    public function updateKecamatanHmt(Request $request, int $id): JsonResponse
    {
        $kecamatan = Kecamatan::findOrFail($id);
        $old = $kecamatan->toArray();

        $validated = $request->validate([
            'luas_hmt_ha' => ['required', 'numeric', 'min:0'],
        ]);

        $kecamatan->update([
            'luas_hmt_ha' => $validated['luas_hmt_ha'],
        ]);

        AuditLog::catat('UPDATE', 'kecamatan', (int) $kecamatan->id, $old, $kecamatan->fresh()->toArray());

        DinasAnalyticsService::invalidateDashboardCaches();

        return response()->json([
            'status' => 'success',
            'message' => "Luas lahan HMT Kecamatan {$kecamatan->nama_kecamatan} berhasil diperbarui.",
            'data' => $kecamatan->fresh(),
        ]);
    }

    /**
     * Display a listing of diseases (penyakit) with EWS parameters.
     */
    public function indexDiseases(): JsonResponse
    {
        $diseases = Penyakit::with('parameterZonasi')
            ->orderBy('id')
            ->get()
            ->each(function (Penyakit $disease): void {
                if ($disease->parameterZonasi && $disease->parameterZonasi->ambang_merah_min === null) {
                    $disease->parameterZonasi->ambang_merah_min = (int) $disease->parameterZonasi->ambang_kuning_maks + 1;
                }
            });

        return response()->json([
            'status' => 'success',
            'data' => $diseases,
        ]);
    }

    /**
     * Store a newly created disease.
     */
    public function storeDisease(Request $request): JsonResponse
    {
        if ($request->has('kode') && is_string($request->input('kode'))) {
            $request->merge(['kode' => strtoupper(trim($request->input('kode')))]);
        }

        $hasKuning = $request->filled('ambang_kuning_maks');
        $validated = $request->validate([
            'kode' => ['required', 'string', 'max:50', 'unique:penyakit,kode'],
            'nama' => ['required', 'string', 'max:100'],
            'nama_latin' => ['nullable', 'string', 'max:150'],
            'tingkat_bahaya' => ['required', 'string', Rule::in(['Rendah', 'Sedang', 'Tinggi', 'Sangat Tinggi'])],
            'fcode' => ['nullable', 'string', 'max:20'],
            'hewan_rentan' => ['nullable', 'string', 'max:255'],
            'deskripsi' => ['nullable', 'string', 'max:2000'],
            'ambang_kuning_maks' => ['nullable', 'integer', 'min:0'],
            'ambang_merah_min' => ['nullable', 'integer', $hasKuning ? 'gt:ambang_kuning_maks' : 'min:6'],
            'jendela_hari_aktif' => ['nullable', 'integer', 'min:1'],
        ]);

        $disease = Penyakit::create([
            'kode' => $validated['kode'],
            'nama' => $validated['nama'],
            'nama_latin' => $validated['nama_latin'] ?? null,
            'tingkat_bahaya' => $validated['tingkat_bahaya'],
            'fcode' => $validated['fcode'] ?? 'CA0010',
        ]);

        $optionalDirty = false;
        foreach (['hewan_rentan', 'deskripsi'] as $optionalCol) {
            if (array_key_exists($optionalCol, $validated) && Schema::hasColumn('penyakit', $optionalCol)) {
                $disease->setAttribute($optionalCol, $validated[$optionalCol]);
                $optionalDirty = true;
            }
        }
        if ($optionalDirty) {
            $disease->save();
        }

        if (
            array_key_exists('ambang_kuning_maks', $validated)
            || array_key_exists('ambang_merah_min', $validated)
            || array_key_exists('jendela_hari_aktif', $validated)
        ) {
            $ambangKuningMaks = (int) ($validated['ambang_kuning_maks'] ?? 5);
            $ambangMerahMin = isset($validated['ambang_merah_min'])
                ? (int) $validated['ambang_merah_min']
                : ($ambangKuningMaks + 1);

            ParameterZonasi::create([
                'penyakit_id' => $disease->id,
                'jendela_hari_aktif' => $validated['jendela_hari_aktif'] ?? 14,
                'ambang_kuning_maks' => $ambangKuningMaks,
                'ambang_merah_min' => $ambangMerahMin,
            ]);
        }

        AuditLog::catat('CREATE', 'penyakit', (int) $disease->id, null, $disease->fresh('parameterZonasi')->toArray());

        return response()->json([
            'status' => 'success',
            'message' => 'Data penyakit berhasil ditambahkan.',
            'data' => $disease->fresh('parameterZonasi'),
        ], Response::HTTP_CREATED);
    }

    /**
     * Update an existing disease.
     */
    public function updateDisease(Request $request, int $id): JsonResponse
    {
        $disease = Penyakit::findOrFail($id);
        $old = $disease->load('parameterZonasi')->toArray();

        $existingKuning = (int) ($disease->parameterZonasi?->ambang_kuning_maks ?? 5);
        $hasKuning = $request->filled('ambang_kuning_maks');

        $validated = $request->validate([
            'nama' => ['sometimes', 'required', 'string', 'max:100'],
            'nama_latin' => ['sometimes', 'nullable', 'string', 'max:150'],
            'tingkat_bahaya' => ['sometimes', 'required', 'string', Rule::in(['Rendah', 'Sedang', 'Tinggi', 'Sangat Tinggi'])],
            'fcode' => ['sometimes', 'nullable', 'string', 'max:20'],
            'hewan_rentan' => ['sometimes', 'nullable', 'string', 'max:255'],
            'deskripsi' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'ambang_kuning_maks' => ['sometimes', 'integer', 'min:0'],
            'ambang_merah_min' => ['nullable', 'integer', $hasKuning ? 'gt:ambang_kuning_maks' : 'min:'.($existingKuning + 1)],
            'jendela_hari_aktif' => ['sometimes', 'integer', 'min:1'],
        ]);

        $diseaseFields = array_intersect_key($validated, array_flip(['nama', 'nama_latin', 'tingkat_bahaya', 'fcode']));
        if (! empty($diseaseFields)) {
            $disease->update($diseaseFields);
        }

        $optionalDirty = false;
        foreach (['hewan_rentan', 'deskripsi'] as $optionalCol) {
            if (array_key_exists($optionalCol, $validated) && Schema::hasColumn('penyakit', $optionalCol)) {
                $disease->setAttribute($optionalCol, $validated[$optionalCol]);
                $optionalDirty = true;
            }
        }
        if ($optionalDirty) {
            $disease->save();
        }

        if (
            array_key_exists('ambang_kuning_maks', $validated)
            || array_key_exists('ambang_merah_min', $validated)
            || array_key_exists('jendela_hari_aktif', $validated)
        ) {
            $param = ParameterZonasi::firstOrNew(['penyakit_id' => $disease->id]);
            if (isset($validated['ambang_kuning_maks'])) {
                $param->ambang_kuning_maks = (int) $validated['ambang_kuning_maks'];
            } elseif ($param->ambang_kuning_maks === null) {
                $param->ambang_kuning_maks = 5;
            }
            if (isset($validated['ambang_merah_min'])) {
                $param->ambang_merah_min = (int) $validated['ambang_merah_min'];
            } elseif (
                $param->ambang_merah_min === null
                || (int) $param->ambang_merah_min <= (int) $param->ambang_kuning_maks
            ) {
                $param->ambang_merah_min = (int) $param->ambang_kuning_maks + 1;
            }
            if (isset($validated['jendela_hari_aktif'])) {
                $param->jendela_hari_aktif = (int) $validated['jendela_hari_aktif'];
            } elseif ($param->jendela_hari_aktif === null) {
                $param->jendela_hari_aktif = 14;
            }
            $param->save();
        }

        AuditLog::catat('UPDATE', 'penyakit', (int) $disease->id, $old, $disease->fresh('parameterZonasi')->toArray());

        return response()->json([
            'status' => 'success',
            'message' => 'Data penyakit berhasil diperbarui.',
            'data' => $disease->fresh('parameterZonasi'),
        ]);
    }

    /**
     * Delete a disease.
     */
    public function destroyDisease(int $id): JsonResponse
    {
        $disease = Penyakit::findOrFail($id);
        $old = $disease->load('parameterZonasi')->toArray();

        $hasRelations = $disease->kasusPenyakit()->exists()
            || $disease->zonaSnapshotsKecamatan()->exists()
            || $disease->zonaSnapshotsDesa()->exists();

        if ($hasRelations) {
            return response()->json([
                'status' => 'error',
                'message' => "Penyakit {$disease->nama} memiliki rekaman kasus aktif atau histori snapshot zonasi dan tidak dapat dihapus.",
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($disease->parameterZonasi) {
            $disease->parameterZonasi->delete();
        }

        $disease->delete();

        AuditLog::catat('DELETE', 'penyakit', $id, $old, null);

        return response()->json([
            'status' => 'success',
            'message' => 'Data penyakit berhasil dihapus.',
        ]);
    }

    /**
     * Display a listing of production categories.
     */
    public function indexProductionCategories(): JsonResponse
    {
        $categories = KategoriProduksi::orderBy('id')->get();

        return response()->json([
            'status' => 'success',
            'data' => $categories,
        ]);
    }

    /**
     * Store a newly created production category.
     */
    public function storeProductionCategory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:100', 'unique:kategori_produksi,nama'],
            'satuan' => ['required', 'string', 'max:50'],
            'deskripsi' => ['nullable', 'string', 'max:1000'],
        ]);

        $category = KategoriProduksi::create([
            'nama' => $validated['nama'],
            'satuan' => $validated['satuan'],
        ]);

        if (array_key_exists('deskripsi', $validated) && Schema::hasColumn('kategori_produksi', 'deskripsi')) {
            $category->setAttribute('deskripsi', $validated['deskripsi']);
            $category->save();
        }

        AuditLog::catat('CREATE', 'kategori_produksi', (int) $category->id, null, $category->toArray());

        return response()->json([
            'status' => 'success',
            'message' => 'Kategori produksi berhasil ditambahkan.',
            'data' => $category,
        ], Response::HTTP_CREATED);
    }

    /**
     * Update an existing production category.
     */
    public function updateProductionCategory(Request $request, int $id): JsonResponse
    {
        $category = KategoriProduksi::findOrFail($id);
        $old = $category->toArray();

        $validated = $request->validate([
            'nama' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('kategori_produksi', 'nama')->ignore($id)],
            'satuan' => ['sometimes', 'required', 'string', 'max:50'],
            'deskripsi' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        $categoryFields = array_intersect_key($validated, array_flip(['nama', 'satuan']));
        if (! empty($categoryFields)) {
            $category->update($categoryFields);
        }

        if (array_key_exists('deskripsi', $validated) && Schema::hasColumn('kategori_produksi', 'deskripsi')) {
            $category->setAttribute('deskripsi', $validated['deskripsi']);
            $category->save();
        }

        AuditLog::catat('UPDATE', 'kategori_produksi', (int) $category->id, $old, $category->fresh()->toArray());

        return response()->json([
            'status' => 'success',
            'message' => 'Kategori produksi berhasil diperbarui.',
            'data' => $category->fresh(),
        ]);
    }

    /**
     * Delete a production category.
     */
    public function destroyProductionCategory(int $id): JsonResponse
    {
        $category = KategoriProduksi::findOrFail($id);
        $old = $category->toArray();

        if ($category->produksiTernak()->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => "Kategori produksi {$category->nama} memiliki relasi data produksi aktif dan tidak dapat dihapus.",
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $category->delete();

        AuditLog::catat('DELETE', 'kategori_produksi', $id, $old, null);

        return response()->json([
            'status' => 'success',
            'message' => 'Kategori produksi berhasil dihapus.',
        ]);
    }

    /**
     * Get system maintenance and infrastructure status.
     */
    public function maintenanceStatus(): JsonResponse
    {
        $dbConnected = false;
        $driver = 'unknown';

        try {
            DB::connection()->getPdo();
            $dbConnected = true;
            $driver = DB::getDriverName();
        } catch (\Throwable) {
            $dbConnected = false;
        }

        return response()->json([
            'status' => 'success',
            'database' => $dbConnected ? 'connected' : 'disconnected',
            'driver' => $driver,
            'server_time' => now()->toIso8601String(),
            'cache_status' => 'active',
            'cache_driver' => config('cache.default', 'file'),
        ]);
    }

    /**
     * Clear system and application caches.
     */
    public function clearCache(Request $request): JsonResponse
    {
        $allowedTags = ['dinas_analytics', 'webgis_map', 'system_governance', 'chatbot'];

        if ($request->filled('tag') || $request->filled('tags') || $request->filled('key')) {
            $rawTag = $request->input('tag') ?? $request->input('tags') ?? $request->input('key');
            $tags = is_array($rawTag) ? $rawTag : explode(',', (string) $rawTag);
            $tags = array_map('trim', $tags);

            foreach ($tags as $tag) {
                if (! in_array($tag, $allowedTags, true)) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Tag cache tidak valid atau tidak diizinkan.',
                    ], Response::HTTP_UNPROCESSABLE_ENTITY);
                }
            }

            try {
                foreach ($tags as $tag) {
                    if (Cache::getStore() instanceof TaggableStore) {
                        Cache::tags([$tag])->flush();
                    } else {
                        Cache::forget($tag);
                    }
                }

                return response()->json([
                    'status' => 'success',
                    'message' => 'Tag cache terpilih berhasil dibersihkan.',
                ]);
            } catch (\Throwable $e) {
                Log::error('Gagal membersihkan cache tag: '.$e->getMessage(), [
                    'exception' => $e,
                    'tags' => $tags,
                ]);

                return response()->json([
                    'status' => 'error',
                    'message' => 'Terjadi kesalahan sistem saat membersihkan cache.',
                ], Response::HTTP_INTERNAL_SERVER_ERROR);
            }
        }

        try {
            Artisan::call('optimize:clear');
            $output = Artisan::output();

            return response()->json([
                'status' => 'success',
                'message' => 'Cache aplikasi dan konfigurasi berhasil dibersihkan.',
                'output' => trim($output),
            ]);
        } catch (\Throwable $e) {
            Log::error('Gagal membersihkan cache aplikasi: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Terjadi kesalahan sistem saat membersihkan cache aplikasi.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Resolve the currently authenticated user, including session fallback.
     */
    protected function resolveAuthenticatedUser(Request $request): ?User
    {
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

        return $user instanceof User ? $user : null;
    }

    /**
     * Fetch desa options for a kecamatan and optionally prefill existing quarterly survey values for a selected desa.
     */
    public function getSurveyQuarterlyDesa(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'kecamatan_id' => ['nullable', 'integer', 'min:1'],
            'kode_kec' => ['nullable', 'string', 'max:50'],
            'nama' => ['nullable', 'string', 'max:150'],
            'desa_id' => ['nullable', 'integer', 'min:1'],
            'tahun' => ['nullable', 'integer', 'between:2020,2100'],
            'triwulan' => ['nullable', 'integer', 'between:1,4'],
        ]);

        $user = $this->resolveAuthenticatedUser($request);
        $permissionService = app(PermissionService::class);
        $canReadPop = $user !== null && (
            $permissionService->hasPermission($user, 'population.view')
            || $permissionService->hasPermission($user, 'population.create')
            || $permissionService->hasPermission($user, 'population.update')
        );
        $canReadDisease = $user !== null && (
            $permissionService->hasPermission($user, 'disease.view')
            || $permissionService->hasPermission($user, 'disease.create')
            || $permissionService->hasPermission($user, 'disease.update')
        );

        if (! $canReadPop && ! $canReadDisease) {
            abort(Response::HTTP_FORBIDDEN, 'Anda tidak memiliki izin untuk melihat data survei triwulan.');
        }

        $kecamatan = null;
        if (! empty($validated['kecamatan_id'])) {
            $kecamatan = Kecamatan::find((int) $validated['kecamatan_id']);
        }

        if (! $kecamatan && ! empty($validated['kode_kec'])) {
            $kecamatan = Kecamatan::where('kode_kecamatan', trim((string) $validated['kode_kec']))->first();
        }

        if (! $kecamatan && ! empty($validated['nama'])) {
            $nama = trim((string) $validated['nama']);
            $cleanNama = trim((string) preg_replace('/^kecamatan\s+/i', '', $nama));
            $escapedCleanNama = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $cleanNama);

            $kecamatan = Kecamatan::where(function ($q) use ($cleanNama, $nama, $escapedCleanNama) {
                $q->whereRaw('LOWER(nama_kecamatan) = ?', [strtolower($cleanNama)])
                    ->orWhereRaw('LOWER(nama_kecamatan) = ?', [strtolower($nama)]);

                if (strlen($cleanNama) >= 3) {
                    $q->orWhereRaw("LOWER(nama_kecamatan) LIKE ? ESCAPE '!'", ['%'.strtolower($escapedCleanNama).'%']);
                }
            })->first();
        }

        if (! $kecamatan) {
            return response()->json([
                'status' => 'error',
                'message' => 'Wilayah/Kecamatan tidak ditemukan dalam basis data.',
            ], 422);
        }

        $desaList = DB::table('desa')
            ->where('kecamatan_id', $kecamatan->id)
            ->orderBy('nama_desa')
            ->get(['id', 'kode_desa', 'nama_desa', 'jenis'])
            ->map(fn ($row): array => [
                'id' => (int) $row->id,
                'kode_desa' => (string) ($row->kode_desa ?? ''),
                'nama_desa' => (string) $row->nama_desa,
                'jenis' => (string) ($row->jenis ?? 'Desa'),
            ])
            ->values()
            ->all();

        $responseData = [
            'kecamatan' => [
                'id' => (int) $kecamatan->id,
                'kode_kecamatan' => (string) $kecamatan->kode_kecamatan,
                'nama_kecamatan' => (string) $kecamatan->nama_kecamatan,
                'luas_hmt_ha' => (float) ($kecamatan->luas_hmt_ha ?? 0),
            ],
            'desa_list' => $desaList,
            'selected_desa' => null,
            'existing' => null,
        ];

        if ($request->filled('desa_id')) {
            $desaId = (int) $validated['desa_id'];
            $selectedDesa = DB::table('desa')
                ->where('id', $desaId)
                ->where('kecamatan_id', $kecamatan->id)
                ->first(['id', 'kode_desa', 'nama_desa', 'jenis']);

            if (! $selectedDesa) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Desa tidak ditemukan pada kecamatan terpilih.',
                ], 422);
            }

            if (! isset($validated['tahun']) || ! isset($validated['triwulan'])) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Parameter tahun dan triwulan wajib diisi saat memilih desa.',
                ], 422);
            }

            $tahun = (int) $validated['tahun'];
            $triwulan = (int) $validated['triwulan'];

            $selectedDesaPayload = [
                'id' => (int) $selectedDesa->id,
                'kode_desa' => (string) ($selectedDesa->kode_desa ?? ''),
                'nama_desa' => (string) $selectedDesa->nama_desa,
                'jenis' => (string) ($selectedDesa->jenis ?? 'Desa'),
            ];

            $hasPopRecord = false;
            $hasDiseaseRecord = false;

            $existing = [
                'selected_desa' => $selectedDesaPayload,
                'tahun' => $tahun,
                'triwulan' => $triwulan,
                'has_record' => false,
                'has_population_record' => $canReadPop ? false : null,
                'has_disease_record' => $canReadDisease ? false : null,
            ];

            if ($canReadPop) {
                $populationFieldMap = [
                    'SAPI_POTONG' => 'sapi_potong',
                    'SAPI_PERAH' => 'sapi_perah',
                    'KAMBING' => 'kambing',
                    'KAMBING_PERAH' => 'kambing_perah',
                    'DOMBA' => 'domba',
                    'AYAM_POTONG' => 'ayam_broiler',
                    'AYAM_TELUR' => 'ayam_petelur',
                ];

                $popData = [
                    'sapi_potong' => 0,
                    'sapi_perah' => 0,
                    'kambing' => 0,
                    'kambing_perah' => 0,
                    'domba' => 0,
                    'ayam_broiler' => 0,
                    'ayam_petelur' => 0,
                ];

                $komoditasKodeById = Komoditas::pluck('kode', 'id')->all();
                $popRows = PopulasiTernak::where('desa_id', $desaId)
                    ->where('tahun', $tahun)
                    ->where('triwulan', $triwulan)
                    ->get(['komoditas_id', 'jumlah_jantan', 'jumlah_betina']);

                $hasPopRecord = $popRows->isNotEmpty();

                foreach ($popRows as $row) {
                    $kode = strtoupper((string) ($komoditasKodeById[$row->komoditas_id] ?? ''));
                    if (isset($populationFieldMap[$kode])) {
                        $field = $populationFieldMap[$kode];
                        $popData[$field] += (int) $row->jumlah_jantan + (int) $row->jumlah_betina;
                    }
                }

                $existing = array_merge($existing, $popData);
            }

            if ($canReadDisease) {
                $diseaseData = [
                    'pmk' => 0,
                    'pmk_suspek' => 0,
                    'pmk_sembuh' => 0,
                    'pmk_mati' => 0,
                    'pmk_aktif' => 0,
                    'lsd' => 0,
                    'lsd_suspek' => 0,
                    'lsd_sembuh' => 0,
                    'lsd_mati' => 0,
                    'lsd_aktif' => 0,
                    'total_kasus_aktif' => 0,
                ];

                $penyakitKodeById = Penyakit::pluck('kode', 'id')->all();
                $diseaseRows = KasusPenyakit::where('desa_id', $desaId)
                    ->where('tahun', $tahun)
                    ->where('triwulan', $triwulan)
                    ->get([
                        'penyakit_id',
                        'kasus_positif',
                        'kasus_suspek',
                        'kasus_sembuh',
                        'kasus_mati',
                        'potong_bersyarat',
                        'kasus_aktif',
                    ]);

                $hasDiseaseRecord = $diseaseRows->isNotEmpty();

                foreach ($diseaseRows as $row) {
                    $kode = strtoupper((string) ($penyakitKodeById[$row->penyakit_id] ?? ''));
                    $rowAktif = $row->kasus_aktif !== null
                        ? (int) $row->kasus_aktif
                        : max(0, (int) $row->kasus_positif - (int) $row->kasus_sembuh - (int) $row->kasus_mati - (int) ($row->potong_bersyarat ?? 0));

                    if ($kode === 'PMK') {
                        $diseaseData['pmk'] += (int) $row->kasus_positif;
                        $diseaseData['pmk_suspek'] += (int) $row->kasus_suspek;
                        $diseaseData['pmk_sembuh'] += (int) $row->kasus_sembuh;
                        $diseaseData['pmk_mati'] += (int) $row->kasus_mati;
                        $diseaseData['pmk_aktif'] += $rowAktif;
                    } elseif ($kode === 'LSD') {
                        $diseaseData['lsd'] += (int) $row->kasus_positif;
                        $diseaseData['lsd_suspek'] += (int) $row->kasus_suspek;
                        $diseaseData['lsd_sembuh'] += (int) $row->kasus_sembuh;
                        $diseaseData['lsd_mati'] += (int) $row->kasus_mati;
                        $diseaseData['lsd_aktif'] += $rowAktif;
                    }
                }

                $diseaseData['total_kasus_aktif'] = $diseaseData['pmk_aktif'] + $diseaseData['lsd_aktif'];

                $thresholds = app(ZoningEngineService::class)->getThresholds();
                $totalAktif = $diseaseData['total_kasus_aktif'];
                $zona = 'Aman';
                if ($totalAktif >= $thresholds['ambang_merah_min']) {
                    $zona = 'Bahaya';
                } elseif ($totalAktif >= $thresholds['ambang_kuning_min']) {
                    $zona = 'Waspada';
                }

                $existing = array_merge($existing, $diseaseData, [
                    'zona' => $zona,
                ]);
            }

            $existing['has_record'] = $hasPopRecord || $hasDiseaseRecord;
            $existing['has_population_record'] = $canReadPop ? $hasPopRecord : null;
            $existing['has_disease_record'] = $canReadDisease ? $hasDiseaseRecord : null;
            $responseData['selected_desa'] = $selectedDesaPayload;
            $responseData['existing'] = $existing;
        }

        return response()->json([
            'status' => 'success',
            'data' => $responseData,
        ]);
    }

    /**
     * Store quarterly survey data for a kecamatan (or a specific desa) and synchronize to populasi_ternak and kasus_penyakit.
     */
    public function storeSurveyQuarterly(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nama' => 'required|string|max:150',
            'kode_kec' => 'nullable|string|max:50',
            'desa_id' => ['nullable', 'integer', 'exists:desa,id'],
            'tahun' => 'required|integer|between:2020,2035',
            'triwulan' => 'required|integer|between:1,4',
            'sapi_potong' => 'nullable|numeric|min:0|max:2147483647',
            'sapi_perah' => 'nullable|numeric|min:0|max:2147483647',
            'kambing' => 'nullable|numeric|min:0|max:2147483647',
            'kambing_perah' => 'nullable|numeric|min:0|max:2147483647',
            'domba' => 'nullable|numeric|min:0|max:2147483647',
            'ayam_broiler' => 'nullable|numeric|min:0|max:2147483647',
            'ayam_petelur' => 'nullable|numeric|min:0|max:2147483647',
            'luas_hmt_ha' => 'nullable|numeric|min:0',
            'pmk' => 'nullable|integer|min:0|max:2147483647',
            'pmk_suspek' => 'nullable|integer|min:0|max:2147483647',
            'pmk_sembuh' => 'nullable|integer|min:0|max:2147483647',
            'pmk_mati' => 'nullable|integer|min:0|max:2147483647',
            'lsd' => 'nullable|integer|min:0|max:2147483647',
            'lsd_suspek' => 'nullable|integer|min:0|max:2147483647',
            'lsd_sembuh' => 'nullable|integer|min:0|max:2147483647',
            'lsd_mati' => 'nullable|integer|min:0|max:2147483647',
        ]);

        $nama = trim($validated['nama']);
        $cleanNama = trim((string) preg_replace('/^kecamatan\s+/i', '', $nama));
        $tahun = (int) $validated['tahun'];
        $triwulan = (int) $validated['triwulan'];

        $escapedCleanNama = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $cleanNama);

        $kecamatan = null;
        if ($request->filled('kode_kec')) {
            $kecamatan = Kecamatan::where('kode_kecamatan', trim((string) $request->input('kode_kec')))->first();
        }

        if (! $kecamatan) {
            $kecamatan = Kecamatan::where(function ($q) use ($cleanNama, $nama, $escapedCleanNama) {
                $q->whereRaw('LOWER(nama_kecamatan) = ?', [strtolower($cleanNama)])
                    ->orWhereRaw('LOWER(nama_kecamatan) = ?', [strtolower($nama)]);

                if (strlen($cleanNama) >= 3) {
                    $q->orWhereRaw("nama_kecamatan LIKE ? ESCAPE '!'", ['%'.$escapedCleanNama.'%']);
                }
            })->first();
        }

        if (! $kecamatan) {
            return response()->json([
                'status' => 'error',
                'message' => "Wilayah/Kecamatan '{$request->nama}' tidak ditemukan dalam basis data.",
            ], 422);
        }

        $kecamatanDesaIds = DB::table('desa')
            ->where('kecamatan_id', $kecamatan->id)
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($kecamatanDesaIds === []) {
            return response()->json([
                'status' => 'error',
                'message' => "Desa pada kecamatan '{$kecamatan->nama_kecamatan}' belum terdaftar.",
            ], 422);
        }

        $isPerDesaMode = false;
        $targetDesaId = $kecamatanDesaIds[0];
        $targetDesaNama = null;

        if ($request->filled('desa_id')) {
            $selectedDesa = DB::table('desa')
                ->where('id', (int) $validated['desa_id'])
                ->where('kecamatan_id', $kecamatan->id)
                ->first(['id', 'nama_desa']);

            if (! $selectedDesa) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Desa yang dipilih tidak termasuk dalam wilayah Kecamatan {$kecamatan->nama_kecamatan}.",
                ], 422);
            }

            $isPerDesaMode = true;
            $targetDesaId = (int) $selectedDesa->id;
            $targetDesaNama = (string) $selectedDesa->nama_desa;
        } else {
            $primaryDesa = DB::table('desa')
                ->where('id', $targetDesaId)
                ->first(['nama_desa']);
            $targetDesaNama = $primaryDesa ? (string) $primaryDesa->nama_desa : null;
        }

        $rbacComparisonDesaIds = $isPerDesaMode ? [$targetDesaId] : $kecamatanDesaIds;
        $komoditasMap = Komoditas::pluck('id', 'kode')->all();
        $penyakitMap = Penyakit::pluck('id', 'kode')->all();

        $rawInput = $request->all();
        $populationFieldMap = [
            'SAPI_POTONG' => 'sapi_potong',
            'SAPI_PERAH' => 'sapi_perah',
            'KAMBING' => 'kambing',
            'KAMBING_PERAH' => 'kambing_perah',
            'DOMBA' => 'domba',
            'AYAM_POTONG' => 'ayam_broiler',
            'AYAM_TELUR' => 'ayam_petelur',
        ];

        $commodityCounts = [];
        foreach ($populationFieldMap as $code => $field) {
            if (array_key_exists($field, $rawInput) && array_key_exists($field, $validated) && $validated[$field] !== null) {
                $commodityCounts[$code] = (float) $validated[$field];
            }
        }
        $hasPopulationPayload = $commodityCounts !== [];
        $hasHmtPayload = ! $isPerDesaMode
            && array_key_exists('luas_hmt_ha', $rawInput)
            && array_key_exists('luas_hmt_ha', $validated)
            && $validated['luas_hmt_ha'] !== null;

        $diseaseInputs = [];
        foreach (['PMK' => 'pmk', 'LSD' => 'lsd'] as $kode => $prefix) {
            $pos = (array_key_exists($prefix, $rawInput) && array_key_exists($prefix, $validated) && $validated[$prefix] !== null)
                ? (int) $validated[$prefix]
                : null;
            $sus = (array_key_exists($prefix.'_suspek', $rawInput) && array_key_exists($prefix.'_suspek', $validated) && $validated[$prefix.'_suspek'] !== null)
                ? (int) $validated[$prefix.'_suspek']
                : null;
            $sem = (array_key_exists($prefix.'_sembuh', $rawInput) && array_key_exists($prefix.'_sembuh', $validated) && $validated[$prefix.'_sembuh'] !== null)
                ? (int) $validated[$prefix.'_sembuh']
                : null;
            $mat = (array_key_exists($prefix.'_mati', $rawInput) && array_key_exists($prefix.'_mati', $validated) && $validated[$prefix.'_mati'] !== null)
                ? (int) $validated[$prefix.'_mati']
                : null;

            if ($pos !== null || $sus !== null || $sem !== null || $mat !== null) {
                $diseaseInputs[$kode] = [
                    'pos' => $pos,
                    'sus' => $sus,
                    'sem' => $sem,
                    'mat' => $mat,
                ];
            }
        }
        $hasDiseasePayload = $diseaseInputs !== [];

        $user = $this->resolveAuthenticatedUser($request);
        $permissionService = app(PermissionService::class);
        $canCreatePop = $user !== null && $permissionService->hasPermission($user, 'population.create');
        $canUpdatePop = $user !== null && $permissionService->hasPermission($user, 'population.update');
        $canCreateDisease = $user !== null && $permissionService->hasPermission($user, 'disease.create');
        $canUpdateDisease = $user !== null && $permissionService->hasPermission($user, 'disease.update');
        $canWritePopulation = $canCreatePop || $canUpdatePop;
        $canWriteDisease = $canCreateDisease || $canUpdateDisease;
        $canUpdateHmt = $canUpdatePop || ($user !== null && $permissionService->hasPermission($user, 'webgis.manage_layers'));

        $defaultKomoditasId = (int) ($komoditasMap['SAPI_POTONG'] ?? ($komoditasMap['SAPI_PERAH'] ?? 1));

        // 1. Enforce disease.* permission against scoped aggregates BEFORE any DB writes
        if (! $canWriteDisease && $hasDiseasePayload) {
            $diseaseMutated = ! $hasPopulationPayload;

            if (! $diseaseMutated) {
                foreach ($diseaseInputs as $kode => $incoming) {
                    if (! isset($penyakitMap[$kode])) {
                        continue;
                    }
                    $agg = KasusPenyakit::whereIn('desa_id', $rbacComparisonDesaIds)
                        ->where('penyakit_id', (int) $penyakitMap[$kode])
                        ->where('tahun', $tahun)
                        ->where('triwulan', $triwulan)
                        ->selectRaw('COALESCE(SUM(kasus_positif), 0) as total_positif, COALESCE(SUM(kasus_suspek), 0) as total_suspek, COALESCE(SUM(kasus_sembuh), 0) as total_sembuh, COALESCE(SUM(kasus_mati), 0) as total_mati')
                        ->first();

                    $currentPositif = (int) ($agg->total_positif ?? 0);
                    $currentSuspek = (int) ($agg->total_suspek ?? 0);
                    $currentSembuh = (int) ($agg->total_sembuh ?? 0);
                    $currentMati = (int) ($agg->total_mati ?? 0);

                    if (
                        ($incoming['pos'] !== null && $incoming['pos'] !== $currentPositif)
                        || ($incoming['sus'] !== null && $incoming['sus'] !== $currentSuspek)
                        || ($incoming['sem'] !== null && $incoming['sem'] !== $currentSembuh)
                        || ($incoming['mat'] !== null && $incoming['mat'] !== $currentMati)
                    ) {
                        $diseaseMutated = true;
                        break;
                    }
                }
            }

            if ($diseaseMutated) {
                abort(Response::HTTP_FORBIDDEN, 'Anda tidak memiliki izin untuk mengubah data kasus penyakit.');
            }
        }

        // 2a. Enforce population.update or webgis.manage_layers for kecamatan.luas_hmt_ha mutations
        if ($hasHmtPayload) {
            $currentHmt = (float) ($kecamatan->luas_hmt_ha ?? 0);
            if (abs((float) $validated['luas_hmt_ha'] - $currentHmt) > 0.0001 && ! $canUpdateHmt) {
                abort(Response::HTTP_FORBIDDEN, 'Anda tidak memiliki izin untuk memperbarui luas HMT kecamatan.');
            }
        }

        // 2b. Enforce population.* permission against scoped aggregates BEFORE any DB writes
        if (! $canWritePopulation && ($hasPopulationPayload || ($hasHmtPayload && ! $canUpdateHmt))) {
            $populationMutated = ! $hasDiseasePayload;

            if (! $populationMutated) {
                foreach ($commodityCounts as $code => $count) {
                    if (! isset($komoditasMap[$code])) {
                        continue;
                    }
                    $currentTotal = (int) (PopulasiTernak::whereIn('desa_id', $rbacComparisonDesaIds)
                        ->where('komoditas_id', (int) $komoditasMap[$code])
                        ->where('tahun', $tahun)
                        ->where('triwulan', $triwulan)
                        ->selectRaw('COALESCE(SUM(jumlah_jantan + jumlah_betina), 0) as total_pop')
                        ->value('total_pop') ?? 0);

                    $expectedTotal = (int) ceil($count * 0.4) + (int) floor($count * 0.6);
                    if ($expectedTotal !== $currentTotal) {
                        $populationMutated = true;
                        break;
                    }
                }
            }

            if ($populationMutated) {
                abort(Response::HTTP_FORBIDDEN, 'Anda tidak memiliki izin untuk mengubah data populasi ternak.');
            }
        }

        if ($hasPopulationPayload && ! $isPerDesaMode) {
            throw ValidationException::withMessages(['desa_id' => 'Pilih desa untuk setiap laporan populasi.']);
        }

        // 3. Pre-check granular create vs update permissions for every planned write BEFORE opening DB::transaction
        $populationWrites = [];
        if ($canWritePopulation && $hasPopulationPayload) {
            foreach ($commodityCounts as $code => $count) {
                if ($count < 0 || ! isset($komoditasMap[$code])) {
                    continue;
                }
                $komId = (int) $komoditasMap[$code];
                $existingPop = PopulasiTernak::where([
                    'desa_id' => $targetDesaId,
                    'komoditas_id' => $komId,
                    'tahun' => $tahun,
                    'triwulan' => $triwulan,
                ])->first();

                if ($existingPop !== null) {
                    if (! $canUpdatePop) {
                        abort(Response::HTTP_FORBIDDEN, 'Anda tidak memiliki izin untuk memperbarui data populasi ternak.');
                    }
                } elseif (! $canCreatePop) {
                    abort(Response::HTTP_FORBIDDEN, 'Anda tidak memiliki izin untuk menambahkan data populasi ternak.');
                }

                $populationWrites[] = [
                    'komoditas_id' => $komId,
                    'jumlah_jantan' => (int) ceil($count * 0.4),
                    'jumlah_betina' => (int) floor($count * 0.6),
                ];
            }
        }

        $diseaseWrites = [];
        if ($canWriteDisease && $hasDiseasePayload) {
            foreach ($diseaseInputs as $kode => $incoming) {
                if (! isset($penyakitMap[$kode])) {
                    continue;
                }
                $penyakitId = (int) $penyakitMap[$kode];
                $existingDiseaseRows = KasusPenyakit::where([
                    'desa_id' => $targetDesaId,
                    'penyakit_id' => $penyakitId,
                    'tahun' => $tahun,
                    'triwulan' => $triwulan,
                ])
                    ->orderByRaw('CASE WHEN komoditas_id = ? THEN 0 ELSE 1 END', [$defaultKomoditasId])
                    ->orderBy('id')
                    ->get();

                $primaryDiseaseRow = $existingDiseaseRows->first();

                if ($primaryDiseaseRow !== null) {
                    if (! $canUpdateDisease) {
                        abort(Response::HTTP_FORBIDDEN, 'Anda tidak memiliki izin untuk memperbarui data kasus penyakit.');
                    }
                } elseif (! $canCreateDisease) {
                    abort(Response::HTTP_FORBIDDEN, 'Anda tidak memiliki izin untuk menambahkan data kasus penyakit.');
                }

                $extraDiseaseRowIds = $existingDiseaseRows
                    ->slice(1)
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->values()
                    ->all();

                $diseaseWrites[] = [
                    'penyakit_id' => $penyakitId,
                    'primary_row_id' => $primaryDiseaseRow ? (int) $primaryDiseaseRow->id : null,
                    'extra_row_ids' => $extraDiseaseRowIds,
                    'kasus_positif' => $incoming['pos'] ?? (int) $existingDiseaseRows->sum('kasus_positif'),
                    'kasus_suspek' => $incoming['sus'] ?? (int) $existingDiseaseRows->sum('kasus_suspek'),
                    'kasus_sembuh' => $incoming['sem'] ?? (int) $existingDiseaseRows->sum('kasus_sembuh'),
                    'kasus_mati' => $incoming['mat'] ?? (int) $existingDiseaseRows->sum('kasus_mati'),
                    'potong_bersyarat' => (int) $existingDiseaseRows->sum('potong_bersyarat'),
                ];
            }
        }

        $month = str_pad((string) ($triwulan * 3), 2, '0', STR_PAD_LEFT);
        $tanggalLaporan = "{$tahun}-{$month}-15";

        $oldValues = [
            'kecamatan_id' => (int) $kecamatan->id,
            'desa_id' => $targetDesaId,
            'nama_desa' => $targetDesaNama,
            'is_per_desa' => $isPerDesaMode,
            'tahun' => $tahun,
            'triwulan' => $triwulan,
            'luas_hmt_ha' => $kecamatan->luas_hmt_ha !== null ? (float) $kecamatan->luas_hmt_ha : null,
            'populasi' => PopulasiTernak::where('desa_id', $targetDesaId)
                ->where('tahun', $tahun)
                ->where('triwulan', $triwulan)
                ->get(['id', 'komoditas_id', 'jumlah_jantan', 'jumlah_betina'])
                ->toArray(),
            'kasus_penyakit' => KasusPenyakit::where('desa_id', $targetDesaId)
                ->where('tahun', $tahun)
                ->where('triwulan', $triwulan)
                ->get(['id', 'penyakit_id', 'komoditas_id', 'kasus_positif', 'kasus_suspek', 'kasus_sembuh', 'kasus_mati', 'potong_bersyarat'])
                ->toArray(),
        ];

        // 4. Execute all validated mutations atomically
        DB::transaction(function () use (
            $kecamatan,
            $hasHmtPayload,
            $canUpdateHmt,
            $validated,
            $populationWrites,
            $diseaseWrites,
            $targetDesaId,
            $defaultKomoditasId,
            $tahun,
            $triwulan,
            $tanggalLaporan
        ): void {
            if ($hasHmtPayload && $canUpdateHmt) {
                $kecamatan->update([
                    'luas_hmt_ha' => (float) $validated['luas_hmt_ha'],
                ]);
            }

            foreach ($populationWrites as $popWrite) {
                $record = PopulasiTernak::updateOrCreate(
                    [
                        'desa_id' => $targetDesaId,
                        'komoditas_id' => $popWrite['komoditas_id'],
                        'tahun' => $tahun,
                        'triwulan' => $triwulan,
                    ],
                    [
                        'jumlah_jantan' => $popWrite['jumlah_jantan'],
                        'jumlah_betina' => $popWrite['jumlah_betina'],
                    ]
                );
                $row = DB::table('populasi_ternak')->find($record->id);
                AuditLog::catat('UPDATE', 'population_reviews', $record->id, null, [
                    'status' => 'desa', 'signature' => PopulationSnapshot::signature($row),
                    'alasan' => 'Laporan langsung per desa',
                ]);
            }

            foreach ($diseaseWrites as $disWrite) {
                $diseaseAttributes = [
                    'tanggal_laporan' => $tanggalLaporan,
                    'kasus_positif' => $disWrite['kasus_positif'],
                    'kasus_suspek' => $disWrite['kasus_suspek'],
                    'kasus_sembuh' => $disWrite['kasus_sembuh'],
                    'kasus_mati' => $disWrite['kasus_mati'],
                    'potong_bersyarat' => $disWrite['potong_bersyarat'],
                    'catatan_lapangan' => 'Laporan surveilans lapangan Dinas Pertanian Kabupaten Banyumas',
                ];

                if ($disWrite['primary_row_id'] !== null) {
                    KasusPenyakit::whereKey($disWrite['primary_row_id'])->update($diseaseAttributes);
                } else {
                    KasusPenyakit::create(array_merge([
                        'desa_id' => $targetDesaId,
                        'penyakit_id' => $disWrite['penyakit_id'],
                        'komoditas_id' => $defaultKomoditasId,
                        'tahun' => $tahun,
                        'triwulan' => $triwulan,
                    ], $diseaseAttributes));
                }

                if ($disWrite['extra_row_ids'] !== []) {
                    KasusPenyakit::whereIn('id', $disWrite['extra_row_ids'])->update([
                        'kasus_positif' => 0,
                        'kasus_suspek' => 0,
                        'kasus_sembuh' => 0,
                        'kasus_mati' => 0,
                        'potong_bersyarat' => 0,
                    ]);
                }
            }
        });

        if ($diseaseWrites !== []) {
            try {
                app(ZoningEngineService::class)->recalculateZoning($tahun, $triwulan);
            } catch (\Throwable $e) {
                Log::warning('MasterDataManagementController::storeSurveyQuarterly zoning recalculation failed: '.$e->getMessage(), [
                    'tahun' => $tahun,
                    'triwulan' => $triwulan,
                    'kecamatan_id' => $kecamatan->id,
                    'desa_id' => $targetDesaId,
                ]);
            }
        }

        $this->invalidateSurveyAnalyticsCaches($tahun, array_keys($komoditasMap));
        $auditPayload = array_merge($validated, [
            'kecamatan_id' => (int) $kecamatan->id,
            'desa_id' => $targetDesaId,
            'nama_desa' => $targetDesaNama,
            'is_per_desa' => $isPerDesaMode,
        ]);
        AuditLog::catat('UPDATE', 'populasi_ternak', (int) $kecamatan->id, $oldValues, $auditPayload);

        return response()->json([
            'status' => 'success',
            'message' => 'Data triwulan berhasil disimpan dan disinkronisasi ke basis data.',
            'data' => [
                'kecamatan_id' => (int) $kecamatan->id,
                'desa_id' => $targetDesaId,
                'nama_desa' => $targetDesaNama,
                'is_per_desa' => $isPerDesaMode,
            ],
        ]);
    }

    /**
     * Reset quarterly survey data (population and/or disease) for a kecamatan (or a specific desa) based on delete permissions.
     */
    public function resetSurveyQuarterly(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'kecamatan_id' => [
                'nullable',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value !== null && (! is_scalar($value) || mb_strlen((string) $value) > 150)) {
                        $fail('Format kecamatan_id tidak valid.');
                    }
                },
            ],
            'kode_kec' => ['nullable', 'string', 'max:50'],
            'nama' => ['nullable', 'string', 'max:150'],
            'desa_id' => ['nullable', 'integer', 'exists:desa,id'],
            'tahun' => ['nullable', 'integer', 'between:2020,2035'],
            'triwulan' => ['nullable', 'integer', 'between:1,4'],
        ]);

        $tahun = isset($validated['tahun']) ? (int) $validated['tahun'] : (int) now()->year;
        $triwulan = isset($validated['triwulan']) ? (int) $validated['triwulan'] : (int) ceil((int) now()->month / 3);

        $rawKec = trim((string) ($validated['kecamatan_id'] ?? ''));
        $rawKode = trim((string) ($validated['kode_kec'] ?? ''));
        $rawNama = trim((string) ($validated['nama'] ?? ''));
        $kecamatan = null;

        if ($rawKec !== '' && ctype_digit($rawKec)) {
            $kecamatan = Kecamatan::find((int) $rawKec);
        }

        if (! $kecamatan && $rawKode !== '') {
            $kecamatan = Kecamatan::where('kode_kecamatan', $rawKode)->first();
        }

        if (! $kecamatan && $rawKec !== '') {
            $kecamatan = Kecamatan::where('kode_kecamatan', $rawKec)->first();
        }

        if (! $kecamatan) {
            $nameCandidates = array_values(array_filter(array_unique([
                $rawNama,
                $rawKec,
                $rawKec !== '' ? str_replace(['_', '-'], ' ', $rawKec) : '',
            ]), fn (string $v) => $v !== ''));

            foreach ($nameCandidates as $candidate) {
                $cleanNama = trim((string) preg_replace('/^kecamatan\s+/i', '', $candidate));
                $escapedCleanNama = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $cleanNama);
                $kecamatan = Kecamatan::where(function ($q) use ($cleanNama, $candidate, $escapedCleanNama) {
                    $q->whereRaw('LOWER(nama_kecamatan) = ?', [strtolower($cleanNama)])
                        ->orWhereRaw('LOWER(nama_kecamatan) = ?', [strtolower($candidate)]);

                    if (strlen($cleanNama) >= 3) {
                        $q->orWhereRaw("nama_kecamatan LIKE ? ESCAPE '!'", ['%'.$escapedCleanNama.'%']);
                    }
                })->first();

                if ($kecamatan) {
                    break;
                }
            }
        }

        if (! $kecamatan) {
            $label = $rawNama !== '' ? $rawNama : ($rawKode !== '' ? $rawKode : $rawKec);

            return response()->json([
                'status' => 'error',
                'message' => "Wilayah/Kecamatan '{$label}' tidak ditemukan dalam basis data.",
            ], 422);
        }

        $user = $this->resolveAuthenticatedUser($request);
        $permissionService = app(PermissionService::class);
        $canDeletePop = $user !== null && $permissionService->hasPermission($user, 'population.delete');
        $canDeleteDisease = $user !== null && $permissionService->hasPermission($user, 'disease.delete');

        if (! $canDeletePop && ! $canDeleteDisease) {
            abort(Response::HTTP_FORBIDDEN, 'Anda tidak memiliki izin untuk mereset data survei triwulan.');
        }

        $kecamatanDesaIds = DB::table('desa')
            ->where('kecamatan_id', $kecamatan->id)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $isPerDesaMode = false;
        $targetDesaId = null;
        $targetDesaNama = null;
        $targetDesaIds = $kecamatanDesaIds;

        if ($request->filled('desa_id')) {
            $selectedDesa = DB::table('desa')
                ->where('id', (int) $validated['desa_id'])
                ->where('kecamatan_id', $kecamatan->id)
                ->first(['id', 'nama_desa']);

            if (! $selectedDesa) {
                return response()->json([
                    'status' => 'error',
                    'message' => "Desa yang dipilih tidak termasuk dalam wilayah Kecamatan {$kecamatan->nama_kecamatan}.",
                ], 422);
            }

            $isPerDesaMode = true;
            $targetDesaId = (int) $selectedDesa->id;
            $targetDesaNama = (string) $selectedDesa->nama_desa;
            $targetDesaIds = [$targetDesaId];
        }

        $oldValues = [
            'kecamatan_id' => (int) $kecamatan->id,
            'desa_id' => $targetDesaId,
            'nama_desa' => $targetDesaNama,
            'is_per_desa' => $isPerDesaMode,
            'tahun' => $tahun,
            'triwulan' => $triwulan,
            'luas_hmt_ha' => $kecamatan->luas_hmt_ha !== null ? (float) $kecamatan->luas_hmt_ha : null,
            'populasi' => ($canDeletePop && $targetDesaIds !== [])
                ? PopulasiTernak::whereIn('desa_id', $targetDesaIds)
                    ->where('tahun', $tahun)
                    ->where('triwulan', $triwulan)
                    ->get(['id', 'desa_id', 'komoditas_id', 'jumlah_jantan', 'jumlah_betina'])
                    ->toArray()
                : [],
            'kasus_penyakit' => ($canDeleteDisease && $targetDesaIds !== [])
                ? KasusPenyakit::whereIn('desa_id', $targetDesaIds)
                    ->where('tahun', $tahun)
                    ->where('triwulan', $triwulan)
                    ->get(['id', 'desa_id', 'penyakit_id', 'komoditas_id', 'kasus_positif', 'kasus_suspek', 'kasus_sembuh', 'kasus_mati', 'potong_bersyarat'])
                    ->toArray()
                : [],
        ];

        $resetDomains = [];

        DB::transaction(function () use ($targetDesaIds, $tahun, $triwulan, $canDeletePop, $canDeleteDisease, &$resetDomains): void {
            if ($canDeletePop) {
                if ($targetDesaIds !== []) {
                    PopulasiTernak::whereIn('desa_id', $targetDesaIds)
                        ->where('tahun', $tahun)
                        ->where('triwulan', $triwulan)
                        ->update([
                            'jumlah_jantan' => 0,
                            'jumlah_betina' => 0,
                        ]);
                }
                $resetDomains[] = 'population';
            }

            if ($canDeleteDisease) {
                if ($targetDesaIds !== []) {
                    KasusPenyakit::whereIn('desa_id', $targetDesaIds)
                        ->where('tahun', $tahun)
                        ->where('triwulan', $triwulan)
                        ->update([
                            'kasus_positif' => 0,
                            'kasus_suspek' => 0,
                            'kasus_sembuh' => 0,
                            'kasus_mati' => 0,
                            'potong_bersyarat' => 0,
                        ]);
                }
                $resetDomains[] = 'disease';
            }
        });

        if ($canDeleteDisease) {
            try {
                app(ZoningEngineService::class)->recalculateZoning($tahun, $triwulan);
            } catch (\Throwable $e) {
                Log::warning('MasterDataManagementController::resetSurveyQuarterly zoning recalculation failed: '.$e->getMessage(), [
                    'tahun' => $tahun,
                    'triwulan' => $triwulan,
                    'kecamatan_id' => $kecamatan->id,
                    'desa_id' => $targetDesaId,
                ]);
            }
        }

        $this->invalidateSurveyAnalyticsCaches($tahun, Komoditas::pluck('kode')->all());
        AuditLog::catat('DELETE', 'populasi_ternak', (int) $kecamatan->id, $oldValues, [
            'action' => 'reset_survey_quarterly',
            'tahun' => $tahun,
            'triwulan' => $triwulan,
            'desa_id' => $targetDesaId,
            'nama_desa' => $targetDesaNama,
            'is_per_desa' => $isPerDesaMode,
            'reset_domains' => $resetDomains,
        ]);

        return response()->json([
            'status' => 'success',
            'success' => true,
            'message' => 'Data survei triwulan berhasil direset.',
            'reset_domains' => $resetDomains,
            'data' => [
                'kecamatan_id' => (int) $kecamatan->id,
                'desa_id' => $targetDesaId,
                'nama_desa' => $targetDesaNama,
                'is_per_desa' => $isPerDesaMode,
            ],
        ]);
    }

    /**
     * Invalidate targeted Dinas analytics, WebGIS map, and carrying capacity caches without wiping unrelated app caches.
     *
     * @param  list<string>  $komoditasCodes
     */
    protected function invalidateSurveyAnalyticsCaches(int $tahun, array $komoditasCodes): void
    {
        DinasAnalyticsService::invalidateDashboardCaches($tahun, $komoditasCodes);

        if (Cache::getStore() instanceof TaggableStore) {
            try {
                Cache::tags(['dinas_analytics', 'webgis_map', 'master_data'])->flush();
            } catch (\Throwable $e) {
                Log::warning('MasterDataManagementController::invalidateSurveyAnalyticsCaches tag flush skipped: '.$e->getMessage());
            }
        }
    }

    /**
     * Extract [lng, lat] coordinates safely from GeoJSON array/string, WKT POINT, or WKB/EWKB hex string.
     *
     * @return array{0: ?float, 1: ?float}
     */
    protected function extractPointCoordinates(mixed $geom): array
    {
        if (is_array($geom)) {
            if (isset($geom['coordinates']) && is_array($geom['coordinates']) && count($geom['coordinates']) >= 2) {
                return [
                    is_numeric($geom['coordinates'][0]) ? (float) $geom['coordinates'][0] : null,
                    is_numeric($geom['coordinates'][1]) ? (float) $geom['coordinates'][1] : null,
                ];
            }

            if (isset($geom['hex']) && is_string($geom['hex'])) {
                return $this->decodeWkbHexPoint($geom['hex']);
            }

            return [null, null];
        }

        if (is_string($geom)) {
            $trimmed = trim($geom);
            if ($trimmed === '') {
                return [null, null];
            }

            $decoded = json_decode($trimmed, true);
            if (is_array($decoded) && isset($decoded['coordinates']) && is_array($decoded['coordinates']) && count($decoded['coordinates']) >= 2) {
                return [
                    is_numeric($decoded['coordinates'][0]) ? (float) $decoded['coordinates'][0] : null,
                    is_numeric($decoded['coordinates'][1]) ? (float) $decoded['coordinates'][1] : null,
                ];
            }

            if (preg_match('/POINT\s*(?:Z|M|ZM)?\s*\(\s*([-\d.]+)\s+([-\d.]+)/i', $trimmed, $matches)) {
                return [(float) $matches[1], (float) $matches[2]];
            }

            return $this->decodeWkbHexPoint($trimmed);
        }

        return [null, null];
    }

    /**
     * Decode standard WKB or PostGIS EWKB hex string representing a Point geometry into [lng, lat].
     *
     * @return array{0: ?float, 1: ?float}
     */
    protected function decodeWkbHexPoint(string $hex): array
    {
        $clean = (string) preg_replace('/^(?:\\\\x|0x)/i', '', trim($hex));
        if (strlen($clean) < 42 || strlen($clean) % 2 !== 0 || ! ctype_xdigit($clean)) {
            return [null, null];
        }

        $bin = @hex2bin($clean);
        if ($bin === false || strlen($bin) < 21) {
            return [null, null];
        }

        $byteOrder = ord($bin[0]);
        if ($byteOrder !== 0 && $byteOrder !== 1) {
            return [null, null];
        }

        $uintFormat = $byteOrder === 1 ? 'V' : 'N';
        $doubleFormat = $byteOrder === 1 ? 'e' : 'E';

        $typeUnpacked = unpack($uintFormat, substr($bin, 1, 4));
        $rawType = (int) ($typeUnpacked[1] ?? 0);
        $hasSrid = ($rawType & 0x20000000) !== 0;
        $baseType = ($rawType & 0x0FFFFFFF) % 1000;

        if ($baseType !== 1) {
            return [null, null];
        }

        $offset = $hasSrid ? 9 : 5;
        if (strlen($bin) < $offset + 16) {
            return [null, null];
        }

        $coords = unpack("{$doubleFormat}lng/{$doubleFormat}lat", substr($bin, $offset, 16));
        if (! is_array($coords) || ! isset($coords['lng'], $coords['lat'])) {
            return [null, null];
        }

        $lng = (float) $coords['lng'];
        $lat = (float) $coords['lat'];
        if (! is_finite($lng) || ! is_finite($lat)) {
            return [null, null];
        }

        return [$lng, $lat];
    }

    /**
     * Check whether PostgreSQL has PostGIS enabled and the target column is a native geometry type (not jsonb).
     */
    protected function hasPostgisGeometryColumn(string $table, string $column): bool
    {
        if (DB::getDriverName() !== 'pgsql') {
            return false;
        }

        try {
            $hasPostgis = ! empty(DB::select("SELECT 1 FROM pg_extension WHERE extname = 'postgis'"));
            if (! $hasPostgis) {
                return false;
            }

            $col = DB::selectOne(
                'SELECT udt_name FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ? AND column_name = ?',
                [$table, $column]
            );

            return $col !== null && ($col->udt_name ?? null) === 'geometry';
        } catch (\Throwable) {
            return false;
        }
    }
}
