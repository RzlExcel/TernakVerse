<?php

namespace App\Http\Controllers;

use App\Models\Desa;
use App\Models\FasilitasRph;
use App\Models\KasusPenyakit;
use App\Models\KategoriProduksi;
use App\Models\Kecamatan;
use App\Models\Komoditas;
use App\Models\Penyakit;
use App\Models\PopulasiTernak;
use App\Models\ProduksiTernak;
use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class AdminPanelController extends Controller
{
    /**
     * Halaman Utama Admin Data Geospasial & Mutasi (Inertia v2 + Vue 3).
     * Menyajikan Handshake Props tabel terpaginasi, kamus relasi biologis, dan master options.
     */
    public function index(Request $request): Response
    {
        $principal = $this->resolvePermissionPrincipal($request);
        $permissionService = app(PermissionService::class);

        $canPop = $principal !== null && $permissionService->hasPermission($principal, 'population.view');
        $canProd = $principal !== null && $permissionService->hasPermission($principal, 'production.view');
        $canDisease = $principal !== null && $permissionService->hasPermission($principal, 'disease.view');
        $canWebgis = $principal !== null && $permissionService->hasPermission($principal, 'webgis.view');

        // 1. DATA RESOURCE TERPAGINASI (SLIM SELECT TANPA POLIGON GEOM + GATE RBAC PER DOMAIN)
        $tables = [
            'populasi' => $canPop
                ? PopulasiTernak::with([
                    'desa:id,kecamatan_id,nama_desa',
                    'desa.kecamatan:id,kode_kecamatan,nama_kecamatan',
                    'komoditas:id,kode,nama,kelompok',
                ])
                    ->orderByDesc('tahun')
                    ->orderByDesc('triwulan')
                    ->paginate(15, ['*'], 'populasi_page')
                    ->withQueryString()
                : $this->emptyPaginator($request, 'populasi_page'),

            'produksi' => $canProd
                ? ProduksiTernak::with([
                    'desa:id,kecamatan_id,nama_desa',
                    'desa.kecamatan:id,kode_kecamatan,nama_kecamatan',
                    'komoditas:id,kode,nama',
                    'kategoriProduksi:id,nama,satuan',
                ])
                    ->orderByDesc('tahun')
                    ->orderByDesc('triwulan')
                    ->paginate(15, ['*'], 'produksi_page')
                    ->withQueryString()
                : $this->emptyPaginator($request, 'produksi_page'),

            'kasus_penyakit' => $canDisease
                ? KasusPenyakit::with([
                    'desa:id,kecamatan_id,nama_desa',
                    'desa.kecamatan:id,kode_kecamatan,nama_kecamatan',
                    'penyakit:id,kode,nama,tingkat_bahaya',
                    'komoditas:id,kode,nama',
                ])
                    ->orderByDesc('tanggal_laporan')
                    ->paginate(15, ['*'], 'kasus_page')
                    ->withQueryString()
                : $this->emptyPaginator($request, 'kasus_page'),

            'fasilitas_rph' => $canWebgis
                ? FasilitasRph::with('kecamatan:id,kode_kecamatan,nama_kecamatan')
                    ->orderBy('nama_rph')
                    ->paginate(15, ['*'], 'rph_page')
                    ->withQueryString()
                : $this->emptyPaginator($request, 'rph_page'),
        ];

        // 2. KAMUS ATURAN BIOLOGIS (ALLOWED RELATIONS UNTUK DROPDOWN MODAL DINAMIS)
        $allowedRelations = [
            'susu' => ['SAPI_PERAH', 'KAMBING', 'KAMBING_PERAH', 'DOMBA'],
            'telur' => ['AYAM_TELUR'],
            'daging' => ['SAPI_POTONG', 'SAPI_PERAH', 'KAMBING', 'KAMBING_PERAH', 'DOMBA', 'AYAM_POTONG', 'AYAM_TELUR'],
            'pmk' => ['SAPI_POTONG', 'SAPI_PERAH', 'KAMBING', 'KAMBING_PERAH', 'DOMBA'],
            'lsd' => ['SAPI_POTONG', 'SAPI_PERAH'],
        ];

        // 3. MASTER OPTIONS UNTUK FORM FILTER & INPUT
        $masterOptions = [
            'kecamatan' => Kecamatan::select('id', 'nama_kecamatan', 'kode_kecamatan')
                ->orderBy('nama_kecamatan')
                ->get(),

            'desa' => Desa::select('id', 'nama_desa', 'kecamatan_id')
                ->orderBy('nama_desa')
                ->get(),

            'komoditas' => Komoditas::select('id', 'nama', 'kode', 'kelompok')
                ->get(),

            'kategori_produksi' => KategoriProduksi::select('id', 'nama', 'satuan')
                ->get(),

            'penyakit' => Penyakit::select('id', 'nama', 'kode', 'tingkat_bahaya')
                ->get(),

            'status_zonasi' => ['HIJAU', 'KUNING', 'MERAH'],
        ];

        return Inertia::render('Admin/Panel', [
            'tables' => $tables,
            'allowedRelations' => $allowedRelations,
            'masterOptions' => $masterOptions,
        ]);
    }

    /**
     * Menghasilkan paginator kosong untuk domain yang izin bacanya dicabut.
     */
    protected function emptyPaginator(Request $request, string $pageName): LengthAwarePaginator
    {
        return new LengthAwarePaginator(
            [],
            0,
            15,
            1,
            [
                'path' => $request->url(),
                'pageName' => $pageName,
            ]
        );
    }

    /**
     * Memecahkan identitas pengguna / peran aktif untuk pemeriksaan RBAC dinamis.
     */
    protected function resolvePermissionPrincipal(Request $request): ?User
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

        if ($user instanceof User && (bool) $user->aktif === true) {
            return $user;
        }

        return null;
    }
}
