<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ThematicInterval;
use App\Models\User;
use App\Services\DinasAnalyticsService;
use App\Services\PopulationSnapshot;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PopulationSnapshotTest extends TestCase
{
    use DatabaseTransactions;

    public function test_latest_reports_zero_and_disputed_totals(): void
    {
        $district = DB::table('desa')->groupBy('kecamatan_id')->havingRaw('COUNT(*) >= 3')->value('kecamatan_id');
        $villages = DB::table('desa')->where('kecamatan_id', $district)->limit(3)->pluck('id');
        $commodity = DB::table('komoditas')->where('kode', 'SAPI_POTONG')->value('id');
        $year = 2034;
        $insert = function ($village, $quarter, $value, $verified = true) use ($commodity, $year) {
            $id = DB::table('populasi_ternak')->insertGetId([
                'desa_id' => $village, 'komoditas_id' => $commodity, 'tahun' => $year, 'triwulan' => $quarter,
                'jumlah_jantan' => $value, 'jumlah_betina' => 0, 'updated_at' => now(),
            ]);
            if ($verified) {
                $this->verifyVillage($id);
            }

            return $id;
        };
        $insert($villages[0], 3, 100);
        $insert($villages[1], 3, 200);
        $insert($villages[2], 3, 150);
        $insert($villages[0], 4, 120);
        $service = new PopulationSnapshot;
        $all = $service->build($year, null);
        $this->assertEquals(470, $all['values'][$district]['sapi_potong']);
        $this->assertEquals(120, $service->build($year, 4)['values'][$district]['sapi_potong']);
        $insert($villages[1], 4, 0);
        $this->assertEquals(270, $service->build($year, null)['values'][$district]['sapi_potong']);
        $id = $insert($villages[2], 4, 1000, false);
        $all = $service->build($year, null);
        $this->assertTrue($all['pending'][$district]['sapi_potong']);
        $this->assertEquals(3, $all['sources'][$villages[2]]['sapi_potong']);
        $this->assertArrayNotHasKey('sapi_potong', $all['classes'][$district] ?? []);
        $this->assertSame($all, $service->build($year, null));
        $this->verifyVillage($id);
        $all = $service->build($year, null);
        $this->assertEquals(1120, $all['values'][$district]['sapi_potong']);
        $this->assertArrayHasKey('sapi_potong', $all['classes'][$district]);
        $this->assertDatabaseHas('populasi_ternak', ['id' => $id, 'jumlah_jantan' => 1000]);
    }

    private function verifyVillage(int $id): void
    {
        AuditLog::catat('UPDATE', 'population_reviews', $id, null, [
            'status' => 'desa', 'signature' => PopulationSnapshot::signature(DB::table('populasi_ternak')->find($id)),
        ]);
    }

    public function test_nearest_rank_and_ties(): void
    {
        $this->assertSame([6, 11, 17, 22, null], array_column(PopulationSnapshot::intervals(range(1, 27)), 'max_value'));
        $this->assertSame([0, null], array_column(PopulationSnapshot::intervals([0, 0, 0, 5, 5]), 'max_value'));
        $this->assertSame('Semua nilai sama', PopulationSnapshot::intervals([0, 0])[0]['label']);
        $this->assertSame([], PopulationSnapshot::intervals([]));
    }

    public function test_ayam_broiler_alias_matches_ayam_potong_in_snapshot(): void
    {
        $year = 2034;
        DB::table('populasi_ternak')->where('tahun', $year)->delete();

        $districts = DB::table('desa')
            ->select('kecamatan_id', 'id')
            ->orderBy('kecamatan_id')
            ->orderBy('id')
            ->get()
            ->groupBy('kecamatan_id')
            ->values();
        $ayamPotongId = (int) DB::table('komoditas')->where('kode', 'AYAM_POTONG')->value('id');

        $insert = function (int $villageId, int $quarter, int $value, bool $verified = true) use ($ayamPotongId, $year): int {
            $id = DB::table('populasi_ternak')->insertGetId([
                'desa_id' => $villageId,
                'komoditas_id' => $ayamPotongId,
                'tahun' => $year,
                'triwulan' => $quarter,
                'jumlah_jantan' => $value,
                'jumlah_betina' => 0,
                'updated_at' => now(),
            ]);
            if ($verified) {
                $this->verifyVillage($id);
            }

            return $id;
        };

        $d0 = (int) $districts[0][0]->kecamatan_id;
        $d1 = (int) $districts[1][0]->kecamatan_id;
        $insert((int) $districts[0][0]->id, 4, 1500);
        $insert((int) $districts[1][0]->id, 4, 3000);

        $snapshot = (new PopulationSnapshot)->build($year, null);

        $this->assertSame($snapshot['values'][$d0]['ayam_potong'], $snapshot['values'][$d0]['ayam_broiler']);
        $this->assertSame($snapshot['values'][$d1]['ayam_potong'], $snapshot['values'][$d1]['ayam_broiler']);
        $this->assertSame($snapshot['source_quarters'][$d0]['ayam_potong'], $snapshot['source_quarters'][$d0]['ayam_broiler']);
        $this->assertSame($snapshot['multi_quarter'][$d0]['ayam_potong'], $snapshot['multi_quarter'][$d0]['ayam_broiler']);
        $this->assertSame($snapshot['intervals']['ayam_potong'], $snapshot['intervals']['ayam_broiler']);
        $this->assertSame($snapshot['classes'][$d0]['ayam_potong'], $snapshot['classes'][$d0]['ayam_broiler']);
        $this->assertSame($snapshot['classes'][$d1]['ayam_potong'], $snapshot['classes'][$d1]['ayam_broiler']);

        // Unverified latest report on another village in d0 marks both ayam_potong and ayam_broiler as pending
        $secondVillageInD0 = DB::table('desa')
            ->where('kecamatan_id', $d0)
            ->where('id', '!=', (int) $districts[0][0]->id)
            ->value('id');
        $this->assertNotNull($secondVillageInD0);
        $insert((int) $secondVillageInD0, 4, 9999, false);

        $snapshotWithPending = (new PopulationSnapshot)->build($year, null);
        $this->assertTrue($snapshotWithPending['pending'][$d0]['ayam_potong']);
        $this->assertTrue($snapshotWithPending['pending'][$d0]['ayam_broiler']);
        $this->assertArrayNotHasKey('ayam_broiler', $snapshotWithPending['classes'][$d0] ?? []);
    }

    public function test_source_quarters_and_multi_quarter_per_kecamatan(): void
    {
        $year = 2034;
        DB::table('populasi_ternak')->where('tahun', $year)->delete();

        $districts = DB::table('desa')
            ->select('kecamatan_id', 'id')
            ->orderBy('kecamatan_id')
            ->orderBy('id')
            ->get()
            ->groupBy('kecamatan_id')
            ->filter(fn ($group) => $group->count() >= 2)
            ->values();

        $dMulti = (int) $districts[0][0]->kecamatan_id;
        $dSingle = (int) $districts[1][0]->kecamatan_id;
        $commodityId = (int) DB::table('komoditas')->where('kode', 'SAPI_POTONG')->value('id');

        $insertVerified = function (int $villageId, int $quarter, int $value) use ($commodityId, $year): void {
            $id = DB::table('populasi_ternak')->insertGetId([
                'desa_id' => $villageId,
                'komoditas_id' => $commodityId,
                'tahun' => $year,
                'triwulan' => $quarter,
                'jumlah_jantan' => $value,
                'jumlah_betina' => 0,
                'updated_at' => now(),
            ]);
            $this->verifyVillage($id);
        };

        $insertVerified((int) $districts[0][0]->id, 3, 100);
        $insertVerified((int) $districts[0][1]->id, 4, 200);
        $insertVerified((int) $districts[1][0]->id, 4, 150);
        $insertVerified((int) $districts[1][1]->id, 4, 250);

        $all = (new PopulationSnapshot)->build($year, null);

        $this->assertSame([3, 4], $all['source_quarters'][$dMulti]['sapi_potong']);
        $this->assertTrue($all['multi_quarter'][$dMulti]['sapi_potong']);
        $this->assertSame([3, 4], $all['source_quarters'][$dMulti]['populasi_total']);
        $this->assertTrue($all['multi_quarter'][$dMulti]['populasi_total']);

        $this->assertSame([4], $all['source_quarters'][$dSingle]['sapi_potong']);
        $this->assertFalse($all['multi_quarter'][$dSingle]['sapi_potong']);

        $q4Only = (new PopulationSnapshot)->build($year, 4);
        $this->assertSame([4], $q4Only['source_quarters'][$dMulti]['sapi_potong']);
        $this->assertFalse($q4Only['multi_quarter'][$dMulti]['sapi_potong']);
    }

    public function test_village_pending_excludes_pending_villages_from_village_values(): void
    {
        $year = 2034;
        DB::table('populasi_ternak')->where('tahun', $year)->delete();

        $district = DB::table('desa')->groupBy('kecamatan_id')->havingRaw('COUNT(*) >= 3')->value('kecamatan_id');
        $villages = DB::table('desa')->where('kecamatan_id', $district)->orderBy('id')->limit(3)->pluck('id');
        $commodityId = (int) DB::table('komoditas')->where('kode', 'SAPI_POTONG')->value('id');

        $vVerified = (int) $villages[0];
        $vMixed = (int) $villages[1];
        $vUnverified = (int) $villages[2];

        $insert = function (int $villageId, int $quarter, int $value, bool $verified) use ($commodityId, $year): void {
            $id = DB::table('populasi_ternak')->insertGetId([
                'desa_id' => $villageId,
                'komoditas_id' => $commodityId,
                'tahun' => $year,
                'triwulan' => $quarter,
                'jumlah_jantan' => $value,
                'jumlah_betina' => 0,
                'updated_at' => now(),
            ]);
            if ($verified) {
                $this->verifyVillage($id);
            }
        };

        $insert($vVerified, 3, 100, true);
        $insert($vVerified, 4, 120, true);
        $insert($vMixed, 3, 200, true);
        $insert($vMixed, 4, 500, false);
        $insert($vUnverified, 4, 300, false);

        $snapshot = (new PopulationSnapshot)->build($year, null);

        $this->assertSame(120, $snapshot['villageValues'][$vVerified]);
        $this->assertArrayNotHasKey($vVerified, $snapshot['villagePending']);

        $this->assertTrue($snapshot['villagePending'][$vMixed]);
        $this->assertArrayNotHasKey($vMixed, $snapshot['villageValues']);

        $this->assertTrue($snapshot['villagePending'][$vUnverified]);
        $this->assertArrayNotHasKey($vUnverified, $snapshot['villageValues']);
    }

    public function test_admin_data_controller_populasi_crud_records_verification_proof_and_invalidates_caches(): void
    {
        $year = 2035;
        DB::table('populasi_ternak')->where('tahun', $year)->delete();

        $superadmin = $this->createSuperadmin();
        $desa = DB::table('desa')->orderBy('id')->first();
        $komoditas = DB::table('komoditas')->where('kode', 'SAPI_POTONG')->first();

        $seedCaches = function () use ($year): void {
            Cache::put(DinasAnalyticsService::CACHE_KEY_PUBLIC_MAP, ['stale' => true], 300);
            Cache::put('gis_summary', ['stale' => true], 300);
            Cache::put(DinasAnalyticsService::CACHE_KEY_PUBLIC_MAP."_{$year}_all_all", ['stale' => true], 300);
        };

        // 1. storePopulasi records verification proof and invalidates caches
        $seedCaches();
        $storeResponse = $this->actingAs($superadmin)->postJson('/api/v1/internal/admin/populasi', [
            'desa_id' => (int) $desa->id,
            'komoditas_id' => (int) $komoditas->id,
            'tahun' => $year,
            'triwulan' => 4,
            'jumlah_jantan' => 40,
            'jumlah_betina' => 60,
        ]);

        $storeResponse->assertCreated()->assertJsonPath('status', 'success');
        $recordId = (int) $storeResponse->json('data.id');
        $rowAfterStore = DB::table('populasi_ternak')->find($recordId);

        $storeReview = AuditLog::where('table_name', 'population_reviews')
            ->where('record_id', $recordId)
            ->orderByDesc('id')
            ->first();
        $this->assertNotNull($storeReview);
        $this->assertSame('desa', $storeReview->new_values['status'] ?? null);
        $this->assertSame(PopulationSnapshot::signature($rowAfterStore), $storeReview->new_values['signature'] ?? null);
        $this->assertFalse(Cache::has(DinasAnalyticsService::CACHE_KEY_PUBLIC_MAP));
        $this->assertFalse(Cache::has('gis_summary'));
        $this->assertFalse(Cache::has(DinasAnalyticsService::CACHE_KEY_PUBLIC_MAP."_{$year}_all_all"));

        $snapAfterStore = (new PopulationSnapshot)->build($year, 4);
        $this->assertSame(100, $snapAfterStore['values'][(int) $desa->kecamatan_id]['sapi_potong']);
        $this->assertEmpty($snapAfterStore['pending'][(int) $desa->kecamatan_id]['sapi_potong'] ?? null);
        $this->assertSame([], $snapAfterStore['findings']);

        // 2. updatePopulasi refreshes verification proof and invalidates caches
        $seedCaches();
        $updateResponse = $this->actingAs($superadmin)->putJson("/api/v1/internal/admin/populasi/{$recordId}", [
            'desa_id' => (int) $desa->id,
            'komoditas_id' => (int) $komoditas->id,
            'tahun' => $year,
            'triwulan' => 4,
            'jumlah_jantan' => 75,
            'jumlah_betina' => 125,
        ]);

        $updateResponse->assertOk()->assertJsonPath('status', 'success');
        $rowAfterUpdate = DB::table('populasi_ternak')->find($recordId);

        $updateReview = AuditLog::where('table_name', 'population_reviews')
            ->where('record_id', $recordId)
            ->orderByDesc('id')
            ->first();
        $this->assertNotNull($updateReview);
        $this->assertSame('desa', $updateReview->new_values['status'] ?? null);
        $this->assertSame(PopulationSnapshot::signature($rowAfterUpdate), $updateReview->new_values['signature'] ?? null);
        $this->assertFalse(Cache::has(DinasAnalyticsService::CACHE_KEY_PUBLIC_MAP));
        $this->assertFalse(Cache::has('gis_summary'));

        $snapAfterUpdate = (new PopulationSnapshot)->build($year, 4);
        $this->assertSame(200, $snapAfterUpdate['values'][(int) $desa->kecamatan_id]['sapi_potong']);
        $this->assertEmpty($snapAfterUpdate['pending'][(int) $desa->kecamatan_id]['sapi_potong'] ?? null);

        // 3. destroyPopulasi deletes record and invalidates caches
        $seedCaches();
        $destroyResponse = $this->actingAs($superadmin)->deleteJson("/api/v1/internal/admin/populasi/{$recordId}");
        $destroyResponse->assertOk()->assertJsonPath('status', 'success');
        $this->assertDatabaseMissing('populasi_ternak', ['id' => $recordId]);
        $this->assertFalse(Cache::has(DinasAnalyticsService::CACHE_KEY_PUBLIC_MAP));
        $this->assertFalse(Cache::has('gis_summary'));
        $this->assertFalse(Cache::has(DinasAnalyticsService::CACHE_KEY_PUBLIC_MAP."_{$year}_all_all"));

        // 4. updateKecamatanHmt updates HMT and invalidates caches
        $seedCaches();
        $hmtResponse = $this->actingAs($superadmin)->putJson("/admin/api/kecamatan/{$desa->kecamatan_id}/hmt", [
            'luas_hmt_ha' => 321.5,
        ]);
        $hmtResponse->assertOk()->assertJsonPath('status', 'success');
        $this->assertEquals(321.5, (float) DB::table('kecamatan')->where('id', $desa->kecamatan_id)->value('luas_hmt_ha'));
        $this->assertFalse(Cache::has(DinasAnalyticsService::CACHE_KEY_PUBLIC_MAP));
        $this->assertFalse(Cache::has('gis_summary'));
    }

    public function test_population_review_controller_index_returns_enriched_metadata_and_findings(): void
    {
        $year = 2034;
        DB::table('populasi_ternak')->where('tahun', $year)->delete();

        $superadmin = $this->createSuperadmin();
        $districts = DB::table('desa')
            ->join('kecamatan', 'kecamatan.id', '=', 'desa.kecamatan_id')
            ->select('desa.id', 'desa.nama_desa', 'desa.kecamatan_id', 'kecamatan.nama_kecamatan')
            ->orderBy('desa.kecamatan_id')
            ->orderBy('desa.id')
            ->get()
            ->groupBy('kecamatan_id')
            ->values();
        $totalKecamatan = DB::table('kecamatan')->count();
        $commodityId = (int) DB::table('komoditas')->where('kode', 'SAPI_POTONG')->value('id');

        $insert = function (object $village, int $value) use ($commodityId, $year): int {
            return DB::table('populasi_ternak')->insertGetId([
                'desa_id' => (int) $village->id,
                'komoditas_id' => $commodityId,
                'tahun' => $year,
                'triwulan' => 4,
                'jumlah_jantan' => $value,
                'jumlah_betina' => 0,
                'updated_at' => now(),
            ]);
        };

        // District 0 & 1: verified with distinct values
        $this->verifyVillage($insert($districts[0][0], 100));
        $this->verifyVillage($insert($districts[1][0], 250));

        // District 2: unverified, no prior review -> belum_terverifikasi
        $vNoReview = $districts[2][0];
        $idNoReview = $insert($vNoReview, 300);

        // District 3: unverified, stale audit_log review -> audit_log
        $vReviewed = $districts[3][0];
        $idReviewed = $insert($vReviewed, 400);
        AuditLog::create([
            'user_id' => $superadmin->id,
            'action' => 'UPDATE',
            'table_name' => 'population_reviews',
            'record_id' => $idReviewed,
            'old_values' => null,
            'new_values' => [
                'status' => 'desa',
                'signature' => str_repeat('0', 64),
                'alasan' => 'Review lama sebelum perubahan',
            ],
        ]);

        // District 4: unverified, kecamatan-level proof (is_per_desa = false) -> duplikasi_rekap
        $vRekap = $districts[4][0];
        $idRekap = $insert($vRekap, 500);
        AuditLog::create([
            'user_id' => $superadmin->id,
            'action' => 'UPDATE',
            'table_name' => 'populasi_ternak',
            'record_id' => (int) $vRekap->kecamatan_id,
            'old_values' => null,
            'new_values' => [
                'desa_id' => (int) $vRekap->id,
                'tahun' => $year,
                'triwulan' => 4,
                'is_per_desa' => false,
                'sapi_potong' => 500,
            ],
        ]);

        $response = $this->actingAs($superadmin)
            ->getJson("/admin/api/governance/population-reviews?tahun={$year}&triwulan=4&metric=sapi_potong")
            ->assertOk();

        $response->assertJsonPath('method', 'equal_quantile')
            ->assertJsonPath('filters.tahun', $year)
            ->assertJsonPath('filters.triwulan', 4)
            ->assertJsonPath('filters.metric', 'sapi_potong')
            ->assertJsonPath('coverage.ranked_count', 2)
            ->assertJsonPath('coverage.pending_count', 3)
            ->assertJsonPath('coverage.no_data_count', $totalKecamatan - 5)
            ->assertJsonPath('coverage.total_kecamatan', $totalKecamatan)
            ->assertJsonPath('all_same', false);

        $classCounts = $response->json('class_counts');
        $this->assertSame(2, array_sum($classCounts));

        foreach ($response->json('intervals.sapi_potong') as $interval) {
            $this->assertArrayHasKey('count', $interval);
            $tierKey = (string) $interval['tier'];
            $this->assertSame($classCounts[$tierKey] ?? 0, $interval['count']);
        }

        $findingsById = collect($response->json('findings'))->keyBy('id');
        $this->assertCount(3, $findingsById);

        $this->assertSame($vNoReview->nama_kecamatan, $findingsById[$idNoReview]['kecamatan']);
        $this->assertSame($vNoReview->nama_desa, $findingsById[$idNoReview]['desa']);
        $this->assertSame($year, $findingsById[$idNoReview]['tahun']);
        $this->assertSame(4, $findingsById[$idNoReview]['triwulan']);
        $this->assertSame('belum_terverifikasi', $findingsById[$idNoReview]['sumber']);
        $this->assertSame(300, $findingsById[$idNoReview]['impact']);
        $this->assertNull($findingsById[$idNoReview]['reviewer']);
        $this->assertNull($findingsById[$idNoReview]['reviewed_at']);

        $this->assertSame('audit_log', $findingsById[$idReviewed]['sumber']);
        $this->assertSame($superadmin->nama, $findingsById[$idReviewed]['reviewer']);
        $this->assertNotNull($findingsById[$idReviewed]['reviewed_at']);
        $this->assertSame(400, $findingsById[$idReviewed]['impact']);

        $this->assertSame('duplikasi_rekap', $findingsById[$idRekap]['sumber']);
        $this->assertSame(500, $findingsById[$idRekap]['impact']);
    }

    public function test_population_review_controller_index_reports_all_same_when_values_tie(): void
    {
        $year = 2034;
        DB::table('populasi_ternak')->where('tahun', $year)->delete();

        $superadmin = $this->createSuperadmin();
        $districts = DB::table('desa')
            ->select('kecamatan_id', 'id')
            ->orderBy('kecamatan_id')
            ->orderBy('id')
            ->get()
            ->groupBy('kecamatan_id')
            ->values();
        $commodityId = (int) DB::table('komoditas')->where('kode', 'SAPI_POTONG')->value('id');

        foreach ([0, 1] as $idx) {
            $id = DB::table('populasi_ternak')->insertGetId([
                'desa_id' => (int) $districts[$idx][0]->id,
                'komoditas_id' => $commodityId,
                'tahun' => $year,
                'triwulan' => 4,
                'jumlah_jantan' => 150,
                'jumlah_betina' => 0,
                'updated_at' => now(),
            ]);
            $this->verifyVillage($id);
        }

        $response = $this->actingAs($superadmin)
            ->getJson("/admin/api/governance/population-reviews?tahun={$year}&triwulan=4&metric=sapi_potong")
            ->assertOk();

        $response->assertJsonPath('all_same', true)
            ->assertJsonPath('coverage.ranked_count', 2)
            ->assertJsonPath('intervals.sapi_potong.0.label', 'Semua nilai sama')
            ->assertJsonPath('intervals.sapi_potong.0.count', 2);

        $this->assertSame(['3' => 2], $response->json('class_counts'));
    }

    public function test_recalculate_thematic_intervals_returns_empty_result_when_category_has_no_data(): void
    {
        DB::table('populasi_ternak')->delete();
        ThematicInterval::where('kategori', 'populasi')->delete();

        $sentinel = ThematicInterval::create([
            'kategori' => 'populasi',
            'tier' => 1,
            'label' => 'Existing Populasi Tier',
            'min_value' => 25,
            'max_value' => 75,
            'color_hex' => '#10B981',
            'satuan' => 'ekor',
            'calculation_mode' => 'manual',
            'is_active' => true,
        ]);

        $superadmin = $this->createSuperadmin();
        $response = $this->actingAs($superadmin)->postJson('/admin/api/governance/thematic-intervals/recalculate', [
            'kategori' => 'populasi',
            'method' => 'quantile',
            'classes' => 5,
            'apply' => true,
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('message', 'Belum ada data aktual untuk menghitung interval tematik kategori ini.')
            ->assertJsonPath('data.tiers', [])
            ->assertJsonPath('data.breaks', [])
            ->assertJsonPath('data.sample_size', 0)
            ->assertJsonPath('data.tiers_count', 0)
            ->assertJsonPath('data.applied', false);

        $this->assertDatabaseHas('thematic_intervals', [
            'id' => $sentinel->id,
            'label' => 'Existing Populasi Tier',
        ]);
    }

    public function test_public_peta_kualitatif_komoditas_allowlist_and_pending_missing_semantics(): void
    {
        $year = 2034;
        DB::table('populasi_ternak')->where('tahun', $year)->delete();
        Cache::forget(DinasAnalyticsService::CACHE_KEY_PUBLIC_KOMODITAS);
        DinasAnalyticsService::invalidateDashboardCaches($year, ['AYAM_POTONG']);

        if (! ThematicInterval::where('kategori', 'populasi')->where('is_active', true)->exists()) {
            ThematicInterval::create([
                'kategori' => 'populasi',
                'tier' => 1,
                'label' => 'Sangat Rendah',
                'min_value' => 0,
                'max_value' => 100,
                'color_hex' => '#34b68f',
                'satuan' => 'ekor',
                'calculation_mode' => 'quantile',
                'is_active' => true,
            ]);
            Cache::forget('gis_thematic_intervals');
        }

        // 1. Invalid komoditas outside allowlist returns 422
        $this->getJson('/api/v1/public/peta-kualitatif?komoditas=junk_invalid_xyz')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['komoditas']);

        // 2. Valid alias komoditas=ayam_broiler returns 200 with no numeric bounds on populasi intervals
        $districts = DB::table('kecamatan')
            ->orderBy('id')
            ->limit(3)
            ->get();
        $this->assertCount(3, $districts);

        $vVerified = (int) DB::table('desa')->where('kecamatan_id', $districts[0]->id)->orderBy('id')->value('id');
        $vPending = (int) DB::table('desa')->where('kecamatan_id', $districts[1]->id)->orderBy('id')->value('id');
        $vMissing = (int) DB::table('desa')->where('kecamatan_id', $districts[2]->id)->orderBy('id')->value('id');
        $ayamPotongId = (int) DB::table('komoditas')->where('kode', 'AYAM_POTONG')->value('id');

        $verifiedId = DB::table('populasi_ternak')->insertGetId([
            'desa_id' => $vVerified,
            'komoditas_id' => $ayamPotongId,
            'tahun' => $year,
            'triwulan' => 4,
            'jumlah_jantan' => 1200,
            'jumlah_betina' => 0,
            'updated_at' => now(),
        ]);
        $this->verifyVillage($verifiedId);

        DB::table('populasi_ternak')->insertGetId([
            'desa_id' => $vPending,
            'komoditas_id' => $ayamPotongId,
            'tahun' => $year,
            'triwulan' => 4,
            'jumlah_jantan' => 500,
            'jumlah_betina' => 0,
            'updated_at' => now(),
        ]);

        DinasAnalyticsService::invalidateDashboardCaches($year, ['AYAM_POTONG']);

        $response = $this->getJson("/api/v1/public/peta-kualitatif?tahun={$year}&komoditas=ayam_broiler")
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('metadata.komoditas', 'ayam_broiler');

        $populasiIntervals = collect($response->json('thematic_intervals'))
            ->where('kategori', 'populasi')
            ->values();
        $this->assertNotEmpty($populasiIntervals);
        foreach ($populasiIntervals as $interval) {
            $this->assertArrayNotHasKey('min_value', $interval);
            $this->assertArrayNotHasKey('max_value', $interval);
        }

        $kecByCode = collect($response->json('kecamatan'))->keyBy('kode_kecamatan');
        $verifiedKec = $kecByCode[$districts[0]->kode_kecamatan];
        $pendingKec = $kecByCode[$districts[1]->kode_kecamatan];
        $missingKec = $kecByCode[$districts[2]->kode_kecamatan];

        $this->assertGreaterThan(0, $verifiedKec['qualitative_tiers']['populasi']);
        $this->assertArrayHasKey('ayam_broiler', $verifiedKec['population_classes']);

        $this->assertSame(0, $pendingKec['qualitative_tiers']['populasi']);
        $this->assertSame('Menunggu verifikasi', $pendingKec['category_tiers']['populasi']);
        $this->assertArrayNotHasKey('ayam_broiler', $pendingKec['population_classes']);

        $this->assertSame(0, $missingKec['qualitative_tiers']['populasi']);
        $this->assertSame('Belum ada data', $missingKec['category_tiers']['populasi']);
        $this->assertArrayNotHasKey('ayam_broiler', $missingKec['population_classes']);
        $this->assertFalse($missingKec['carrying_capacity_available']);

        $desaById = collect($response->json('desa'))->keyBy('id');
        $this->assertEquals(0.0, $desaById[$vPending]['heatmap_weight']);
        $this->assertEquals(0.0, $desaById[$vMissing]['heatmap_weight']);
    }

    private function createSuperadmin(): User
    {
        return User::create([
            'name' => 'Super Admin Snapshot Test',
            'nama' => 'Super Admin Snapshot Test',
            'email' => 'superadmin.popsnap.'.uniqid().'@banyumaskab.go.id',
            'role' => 'superadmin',
            'password' => bcrypt('SnapTestPass123!'),
            'aktif' => true,
        ]);
    }
}
