<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;

class PopulationSnapshot
{
    public const INTERVAL_COLORS = ['#34b68f', '#5180ed', '#e8b84c', '#ed9236', '#e34c50'];

    public const PROOF_TIME_TOLERANCE_SECONDS = 10;

    public const FIELDS = [
        'SAPI_POTONG' => 'sapi_potong', 'SAPI_PERAH' => 'sapi_perah',
        'KAMBING' => 'kambing', 'KAMBING_PERAH' => 'kambing_perah', 'DOMBA' => 'domba',
        'AYAM_POTONG' => 'ayam_broiler', 'AYAM_TELUR' => 'ayam_petelur',
    ];

    public static function intervals(array $values): array
    {
        sort($values, SORT_NUMERIC);
        $n = count($values);
        if (! $n) {
            return [];
        }
        $same = $values[0] === $values[$n - 1];
        $items = [];
        $lower = 0;
        for ($i = 1; $i <= 5; $i++) {
            $upper = $values[(int) ceil($i * $n / 5) - 1];
            if ($upper < $lower) {
                continue;
            }
            $items[] = [
                'tier' => $same ? 3 : $i, 'kategori' => 'populasi',
                'label' => $same ? 'Semua nilai sama' : DinasAnalyticsService::CHOROPLETH_PALETTE[$i]['label'],
                'min_value' => $same ? $upper : $lower, 'max_value' => $upper, 'color_hex' => self::INTERVAL_COLORS[$same ? 2 : $i - 1],
                'satuan' => 'ekor', 'calculation_mode' => 'quantile',
            ];
            $lower = $upper + 1;
        }
        if (! $same && $items !== []) {
            $items[array_key_last($items)]['max_value'] = null;
        }

        return $items;
    }

    public function build(?int $year, ?int $quarter): array
    {
        $year ??= (int) DB::table('populasi_ternak')->max('tahun');
        $rows = DB::table('populasi_ternak as p')
            ->join('desa as d', 'd.id', '=', 'p.desa_id')
            ->join('komoditas as k', 'k.id', '=', 'p.komoditas_id')
            ->where('p.tahun', $year)
            ->when($quarter, fn ($q) => $q->where('p.triwulan', $quarter))
            ->orderByDesc('p.triwulan')->get(['p.*', 'd.kecamatan_id', 'd.nama_desa', 'k.kode']);
        $evidence = [];
        $reviews = [];
        foreach (AuditLog::whereIn('table_name', ['populasi_ternak', 'population_reviews'])->orderBy('id')->cursor() as $log) {
            $v = $log->new_values ?? [];
            if ($log->table_name === 'population_reviews') {
                $reviews[$log->record_id] = $v;

                continue;
            }
            if ((int) ($v['tahun'] ?? 0) !== $year || ! isset($v['desa_id'], $v['triwulan'], $v['is_per_desa'])) {
                continue;
            }
            foreach (self::FIELDS as $code => $field) {
                if (isset($v[$field]) && is_numeric($v[$field])) {
                    $evidence[$v['desa_id']][$v['triwulan']][$code] = [
                        'desa' => $v['is_per_desa'] === true, 'value' => (int) $v[$field],
                        'kecamatan' => $log->record_id, 'time' => $log->created_at?->timestamp,
                    ];
                }
            }
        }
        $ids = $values = $pending = $findings = $sources = $source_quarters = $selected = $villageValues = $villagePending = [];
        foreach ($rows as $r) {
            $key = $r->desa_id.'-'.$r->komoditas_id;
            $proof = $evidence[$r->desa_id][$r->triwulan][$r->kode] ?? null;
            $review = $reviews[$r->id] ?? [];
            $signature = self::signature($r);
            $status = ($review['signature'] ?? '') === $signature ? $review['status'] : null;
            if ($status === 'rekap') {
                continue;
            }
            $updatedAt = $r->updated_at ? strtotime($r->updated_at) : false;
            $valid = $status === 'desa' || ($proof && $proof['desa'] && $proof['value'] === (int) $r->jumlah_total
                && (int) $proof['kecamatan'] === (int) $r->kecamatan_id
                && $proof['time'] !== null && $updatedAt !== false
                && abs($proof['time'] - $updatedAt) <= self::PROOF_TIME_TOLERANCE_SECONDS);
            $metric = strtolower($r->kode);
            $group = match ($metric) {
                'sapi_potong', 'sapi_perah' => 'besar',
                'ayam_potong', 'ayam_telur' => 'unggas',
                'domba', 'kambing', 'kambing_perah' => 'kecil', default => null,
            };
            $alias = match ($metric) {
                'ayam_telur' => 'ayam_petelur',
                'ayam_potong' => 'ayam_broiler',
                default => null,
            };
            $metrics = array_filter(['populasi_total', $metric, $group, $alias]);
            if (! $valid) {
                $findings[] = ['id' => $r->id, 'desa' => $r->nama_desa, 'kecamatan_id' => $r->kecamatan_id, 'komoditas' => $r->kode,
                    'tahun' => $year, 'triwulan' => $r->triwulan, 'jumlah' => $r->jumlah_total, 'signature' => $signature,
                    'alasan' => $proof && ! $proof['desa'] ? 'Laporan kecamatan perlu diperiksa' : 'Bukti laporan desa belum lengkap'];
                if (! isset($selected[$key])) {
                    $villagePending[$r->desa_id] = true;
                    foreach ($metrics as $m) {
                        $pending[$r->kecamatan_id][$m] = true;
                    }
                }

                continue;
            }
            if (isset($selected[$key])) {
                continue;
            }
            $selected[$key] = true;
            $ids[] = (int) $r->id;
            $quarterNum = (int) $r->triwulan;
            $sources[$r->desa_id][$metric] = $quarterNum;
            $villageValues[$r->desa_id] = ($villageValues[$r->desa_id] ?? 0) + $r->jumlah_total;
            foreach ($metrics as $m) {
                $values[$r->kecamatan_id][$m] = ($values[$r->kecamatan_id][$m] ?? 0) + $r->jumlah_total;
                $source_quarters[$r->kecamatan_id][$m][$quarterNum] = $quarterNum;
            }
        }
        $villageValues = array_diff_key($villageValues, $villagePending);
        $multi_quarter = [];
        foreach ($source_quarters as $district => $metricQuarters) {
            foreach ($metricQuarters as $m => $quarters) {
                $sorted = array_values($quarters);
                sort($sorted, SORT_NUMERIC);
                $source_quarters[$district][$m] = $sorted;
                $multi_quarter[$district][$m] = count($sorted) > 1;
            }
        }
        $distribution = $intervals = $classes = [];
        foreach ($values as $district => $metrics) {
            foreach ($metrics as $metric => $value) {
                if (empty($pending[$district][$metric])) {
                    $distribution[$metric][$district] = $value;
                }
            }
        }
        foreach ($distribution as $metric => $data) {
            $intervals[$metric] = self::intervals(array_values($data));
            foreach ($data as $district => $value) {
                foreach ($intervals[$metric] as $item) {
                    if ($item['max_value'] === null || $value <= $item['max_value']) {
                        $classes[$district][$metric] = $item;
                        break;
                    }
                }
            }
        }

        return compact(
            'ids',
            'values',
            'pending',
            'findings',
            'sources',
            'source_quarters',
            'multi_quarter',
            'intervals',
            'classes',
            'villageValues',
            'villagePending',
        );
    }

    public static function signature(object $row): string
    {
        return hash('sha256', implode('|', [$row->id, $row->desa_id, $row->komoditas_id, $row->tahun, $row->triwulan,
            $row->jumlah_jantan, $row->jumlah_betina, $row->updated_at]));
    }
}
