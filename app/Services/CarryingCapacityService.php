<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Throwable;

class CarryingCapacityService
{
    public const DEFAULT_ST_SAPI = 1.0;

    public const DEFAULT_ST_KAMBING = 0.14;

    public const DEFAULT_ST_UNGGAS = 0.01;

    public const DEFAULT_HMT_MULTIPLIER = 6.0;

    public function __construct(
        protected ?SystemGovernanceService $governanceService = null
    ) {}

    /**
     * Resolve SystemGovernanceService safely for dynamic policy lookups.
     */
    protected function resolveGovernanceService(): ?SystemGovernanceService
    {
        if ($this->governanceService !== null) {
            return $this->governanceService;
        }

        try {
            if (function_exists('app') && app()->bound(SystemGovernanceService::class)) {
                return app(SystemGovernanceService::class);
            }

            if (function_exists('app')) {
                return app()->make(SystemGovernanceService::class);
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    /**
     * Read positive float setting across canonical & alias keys with safe constant fallback.
     *
     * @param  list<string>  $keys
     */
    protected function readPolicyFloat(array $keys, float $fallback): float
    {
        $service = $this->resolveGovernanceService();
        if (! $service) {
            return $fallback;
        }

        try {
            foreach ($keys as $key) {
                $value = $service->get($key, null);
                if (is_numeric($value) && (float) $value > 0.0) {
                    return (float) $value;
                }
            }
        } catch (Throwable) {
            return $fallback;
        }

        return $fallback;
    }

    /**
     * Ambil pengali kapasitas tampung Hijauan Makanan Ternak (ST/Ha) dari kebijakan sistem.
     */
    public function getHmtMultiplier(): float
    {
        return $this->readPolicyFloat(
            ['policy.hmt_multiplier', 'policy.hmt_ton_per_ha'],
            self::DEFAULT_HMT_MULTIPLIER
        );
    }

    /**
     * Ambil seluruh faktor konversi Satuan Ternak (ST) dan pengali HMT dari kebijakan sistem.
     *
     * @return array{sapi: float, kambing_domba: float, unggas: float, hmt_multiplier: float}
     */
    public function getPolicyFactors(): array
    {
        return [
            'sapi' => $this->readPolicyFloat(['policy.conversion_st_sapi', 'policy.st_sapi', 'policy.st_sapi_potong'], self::DEFAULT_ST_SAPI),
            'kambing_domba' => $this->readPolicyFloat(['policy.conversion_st_kambing', 'policy.st_kambing'], self::DEFAULT_ST_KAMBING),
            'unggas' => $this->readPolicyFloat(['policy.conversion_st_unggas', 'policy.st_unggas'], self::DEFAULT_ST_UNGGAS),
            'hmt_multiplier' => $this->getHmtMultiplier(),
        ];
    }

    /**
     * Konversi populasi ternak ke Satuan Ternak (ST) sesuai kebijakan dinamis Super Admin & standar Kementan/BPS.
     * - Sapi Potong / Sapi Perah / Kerbau = default 1.0 ST
     * - Kambing / Domba / Kambing Perah = default 0.14 ST
     * - Unggas (Ayam Potong / Ayam Petelur / Kampung / Itik) = default 0.01 ST
     */
    public function getConversionFactor(string $kode): float
    {
        $kodeUpper = strtoupper(trim($kode));

        return match ($kodeUpper) {
            'SAPI_POTONG' => $this->readPolicyFloat(['policy.st_sapi_potong', 'policy.conversion_st_sapi'], self::DEFAULT_ST_SAPI),
            'SAPI_PERAH' => $this->readPolicyFloat(['policy.st_sapi_perah', 'policy.conversion_st_sapi'], self::DEFAULT_ST_SAPI),
            'KERBAU' => $this->readPolicyFloat(['policy.st_kerbau', 'policy.conversion_st_sapi'], self::DEFAULT_ST_SAPI),
            'KAMBING', 'KAMBING_PERAH' => $this->readPolicyFloat(['policy.st_kambing', 'policy.conversion_st_kambing'], self::DEFAULT_ST_KAMBING),
            'DOMBA' => $this->readPolicyFloat(['policy.st_domba', 'policy.conversion_st_kambing'], self::DEFAULT_ST_KAMBING),
            'AYAM_POTONG', 'AYAM_TELUR', 'AYAM_KAMPUNG', 'ITIK' => $this->readPolicyFloat(['policy.st_unggas', 'policy.conversion_st_unggas'], self::DEFAULT_ST_UNGGAS),
            default => match (true) {
                str_contains($kodeUpper, 'KERBAU') => $this->readPolicyFloat(['policy.st_kerbau', 'policy.conversion_st_sapi'], self::DEFAULT_ST_SAPI),
                str_contains($kodeUpper, 'SAPI') || str_contains($kodeUpper, 'KUDA') => $this->readPolicyFloat(['policy.conversion_st_sapi', 'policy.st_sapi_potong'], self::DEFAULT_ST_SAPI),
                str_contains($kodeUpper, 'DOMBA') => $this->readPolicyFloat(['policy.st_domba', 'policy.conversion_st_kambing'], self::DEFAULT_ST_KAMBING),
                str_contains($kodeUpper, 'KAMBING') => $this->readPolicyFloat(['policy.st_kambing', 'policy.conversion_st_kambing'], self::DEFAULT_ST_KAMBING),
                str_contains($kodeUpper, 'AYAM') || str_contains($kodeUpper, 'UNGGAS') || str_contains($kodeUpper, 'ITIK') => $this->readPolicyFloat(['policy.st_unggas', 'policy.conversion_st_unggas'], self::DEFAULT_ST_UNGGAS),
                default => $this->readPolicyFloat(['policy.conversion_st_kambing', 'policy.st_kambing'], self::DEFAULT_ST_KAMBING),
            },
        };
    }

    /**
     * Menghitung daya dukung pakan dan Satuan Ternak (ST) untuk satu kecamatan.
     *
     * @return array{
     *     kecamatan_id: int,
     *     nama_kecamatan: string,
     *     total_st: float,
     *     luas_hmt_ha: float,
     *     kapasitas_tampung_st: float,
     *     indeks: float,
     *     status: 'SURPLUS'|'WASPADA'|'DEFISIT',
     *     status_label: string
     * }
     */
    public function calculateKecamatan(int $kecamatanId, int $tahun = 2026, ?int $triwulan = 3): array
    {
        $kecamatan = DB::table('kecamatan')->where('id', $kecamatanId)->first();
        $namaKecamatan = $kecamatan ? (string) $kecamatan->nama_kecamatan : "Kecamatan #{$kecamatanId}";
        $luasHmtHa = ($kecamatan !== null && $kecamatan->luas_hmt_ha !== null)
            ? round((float) $kecamatan->luas_hmt_ha, 2)
            : 100.0;

        $populasiRows = DB::table('populasi_ternak as p')
            ->join('desa as d', 'd.id', '=', 'p.desa_id')
            ->join('komoditas as k', 'k.id', '=', 'p.komoditas_id')
            ->where('d.kecamatan_id', $kecamatanId)
            ->where('p.tahun', $tahun)
            ->when($triwulan !== null, fn ($q) => $q->where('p.triwulan', $triwulan))
            ->select('k.kode', DB::raw('SUM(p.jumlah_total) as total_ekor'))
            ->groupBy('k.kode')
            ->get();

        $totalSt = 0.0;
        foreach ($populasiRows as $row) {
            $factor = $this->getConversionFactor((string) $row->kode);
            $totalSt += ((float) $row->total_ekor) * $factor;
        }
        $totalSt = round($totalSt, 2);

        // Kapasitas Tampung Hijauan = Luas HMT * hmt_multiplier (default 6.0 ST/ha standar Kementan)
        $hmtMultiplier = $this->getHmtMultiplier();
        $kapasitasTampungSt = round($luasHmtHa * $hmtMultiplier, 2);

        // Indeks Daya Dukung = Kapasitas Tampung / (Total ST > 0 ? Total ST : 1)
        $denominator = $totalSt > 0.0 ? $totalSt : 1.0;
        $indeks = round($kapasitasTampungSt / $denominator, 2);

        [$status, $statusLabel] = $this->resolveStatus($indeks);

        return [
            'kecamatan_id' => $kecamatanId,
            'nama_kecamatan' => $namaKecamatan,
            'total_st' => $totalSt,
            'luas_hmt_ha' => $luasHmtHa,
            'kapasitas_tampung_st' => $kapasitasTampungSt,
            'indeks' => $indeks,
            'status' => $status,
            'status_label' => $statusLabel,
        ];
    }

    /**
     * Mengagregasikan metrik daya dukung pakan seluruh Kabupaten Banyumas (27 Kecamatan).
     *
     * @return array{
     *     total_st: float,
     *     luas_hmt_ha: float,
     *     kapasitas_tampung_st: float,
     *     indeks: float,
     *     status: 'SURPLUS'|'WASPADA'|'DEFISIT',
     *     status_label: string,
     *     by_kecamatan: list<array<string, mixed>>
     * }
     */
    public function calculateKabupaten(int $tahun = 2026, ?int $triwulan = 3): array
    {
        $kecamatans = DB::table('kecamatan')->orderBy('id')->get();

        $hmtMultiplier = $this->getHmtMultiplier();

        if ($kecamatans->isEmpty()) {
            $fallbackKapasitas = round(2700.0 * $hmtMultiplier, 2);

            return [
                'total_st' => 0.0,
                'luas_hmt_ha' => 2700.0,
                'kapasitas_tampung_st' => $fallbackKapasitas,
                'indeks' => $fallbackKapasitas,
                'status' => 'SURPLUS',
                'status_label' => 'Surplus Pakan Hijauan',
                'by_kecamatan' => [],
            ];
        }

        // Ambil data populasi ternak per kecamatan & komoditas dalam 1 query optimal
        $populasiRows = DB::table('populasi_ternak as p')
            ->join('desa as d', 'd.id', '=', 'p.desa_id')
            ->join('komoditas as k', 'k.id', '=', 'p.komoditas_id')
            ->where('p.tahun', $tahun)
            ->when($triwulan !== null, fn ($q) => $q->where('p.triwulan', $triwulan))
            ->select('d.kecamatan_id', 'k.kode', DB::raw('SUM(p.jumlah_total) as total_ekor'))
            ->groupBy('d.kecamatan_id', 'k.kode')
            ->get()
            ->groupBy('kecamatan_id');

        $totalStKabupaten = 0.0;
        $totalLuasHmtKabupaten = 0.0;
        $totalKapasitasKabupaten = 0.0;
        $byKecamatan = [];

        foreach ($kecamatans as $kecamatan) {
            $kecId = (int) $kecamatan->id;
            $namaKec = (string) $kecamatan->nama_kecamatan;
            $kecHmt = $kecamatan->luas_hmt_ha !== null
                ? round((float) $kecamatan->luas_hmt_ha, 2)
                : 100.0;

            $rows = $populasiRows->get($kecId, collect());
            $kecSt = 0.0;
            foreach ($rows as $r) {
                $factor = $this->getConversionFactor((string) $r->kode);
                $kecSt += ((float) $r->total_ekor) * $factor;
            }
            $kecSt = round($kecSt, 2);

            $kecKapasitas = round($kecHmt * $hmtMultiplier, 2);
            $kecIndeks = round($kecKapasitas / ($kecSt > 0.0 ? $kecSt : 1.0), 2);
            [$kecStatus, $kecStatusLabel] = $this->resolveStatus($kecIndeks);

            $totalStKabupaten += $kecSt;
            $totalLuasHmtKabupaten += $kecHmt;
            $totalKapasitasKabupaten += $kecKapasitas;

            $byKecamatan[] = [
                'kecamatan_id' => $kecId,
                'nama_kecamatan' => $namaKec,
                'kode_kecamatan' => (string) ($kecamatan->kode_kecamatan ?? ''),
                'total_st' => $kecSt,
                'luas_hmt_ha' => $kecHmt,
                'kapasitas_tampung_st' => $kecKapasitas,
                'indeks' => $kecIndeks,
                'status' => $kecStatus,
                'status_label' => $kecStatusLabel,
            ];
        }

        $totalStKabupaten = round($totalStKabupaten, 2);
        $totalLuasHmtKabupaten = round($totalLuasHmtKabupaten, 2);
        $totalKapasitasKabupaten = round($totalKapasitasKabupaten, 2);

        $indeksKabupaten = round($totalKapasitasKabupaten / ($totalStKabupaten > 0.0 ? $totalStKabupaten : 1.0), 2);
        [$statusKab, $statusLabelKab] = $this->resolveStatus($indeksKabupaten);

        return [
            'total_st' => $totalStKabupaten,
            'luas_hmt_ha' => $totalLuasHmtKabupaten,
            'kapasitas_tampung_st' => $totalKapasitasKabupaten,
            'indeks' => $indeksKabupaten,
            'status' => $statusKab,
            'status_label' => $statusLabelKab,
            'by_kecamatan' => $byKecamatan,
        ];
    }

    /**
     * Evaluasi status daya dukung pakan berdasarkan rasio indeks.
     *
     * @return array{0: 'SURPLUS'|'WASPADA'|'DEFISIT', 1: string}
     */
    protected function resolveStatus(float $indeks): array
    {
        if ($indeks >= 1.0) {
            return ['SURPLUS', 'Surplus Pakan Hijauan'];
        }

        if ($indeks >= 0.7) {
            return ['WASPADA', 'Waspada / Daya Tampung Pas-pasan'];
        }

        return ['DEFISIT', 'Defisit Pakan Hijauan'];
    }
}
