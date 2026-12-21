<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Menambahkan kolom pop_kambingperah (KAMBING_PERAH) ke view KUGI v_kugi_administrasi_ar_peternakan (7 Komoditas).
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS v_kugi_administrasi_ar_peternakan CASCADE;');

        DB::statement('
            CREATE OR REPLACE VIEW v_kugi_administrasi_ar_peternakan AS
            SELECT
                k.id AS objectid,
                k.nama_kecamatan AS wadmkc,
                REPLACE(k.kode_kecamatan, \'.\', \'\')::INTEGER AS kdcpum,
                COALESCE(SUM(p.jumlah_total) FILTER (WHERE kom.kode = \'SAPI_POTONG\'), 0) AS pop_sapipotong,
                COALESCE(SUM(p.jumlah_total) FILTER (WHERE kom.kode = \'SAPI_PERAH\'), 0) AS pop_sapiperah,
                COALESCE(SUM(p.jumlah_total) FILTER (WHERE kom.kode = \'KAMBING\'), 0) AS pop_kambing,
                COALESCE(SUM(p.jumlah_total) FILTER (WHERE kom.kode = \'KAMBING_PERAH\'), 0) AS pop_kambingperah,
                COALESCE(SUM(p.jumlah_total) FILTER (WHERE kom.kode = \'DOMBA\'), 0) AS pop_domba,
                COALESCE(SUM(p.jumlah_total) FILTER (WHERE kom.kode = \'AYAM_POTONG\'), 0) AS pop_ayampotong,
                COALESCE(SUM(p.jumlah_total) FILTER (WHERE kom.kode = \'AYAM_TELUR\'), 0) AS pop_ayamtelur,
                COALESCE(SUM(p.jumlah_total), 0) AS pop_total,
                k.fcode AS fcode,
                k.metadata_id AS metadata,
                \'Polygon\' AS shape,
                k.srs_id AS srs_id,
                k.remark AS remark,
                k.geom AS geom
            FROM kecamatan k
            LEFT JOIN desa d ON d.kecamatan_id = k.id
            LEFT JOIN populasi_ternak p ON p.desa_id = d.id AND p.tahun = EXTRACT(YEAR FROM CURRENT_DATE)::SMALLINT
            LEFT JOIN komoditas kom ON kom.id = p.komoditas_id
            GROUP BY k.id, k.nama_kecamatan, k.kode_kecamatan, k.fcode, k.metadata_id, k.srs_id, k.remark, k.geom;
        ');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP VIEW IF EXISTS v_kugi_administrasi_ar_peternakan CASCADE;');

        DB::statement('
            CREATE OR REPLACE VIEW v_kugi_administrasi_ar_peternakan AS
            SELECT
                k.id AS objectid,
                k.nama_kecamatan AS wadmkc,
                REPLACE(k.kode_kecamatan, \'.\', \'\')::INTEGER AS kdcpum,
                COALESCE(SUM(p.jumlah_total) FILTER (WHERE kom.kode = \'SAPI_POTONG\'), 0) AS pop_sapipotong,
                COALESCE(SUM(p.jumlah_total) FILTER (WHERE kom.kode = \'SAPI_PERAH\'), 0) AS pop_sapiperah,
                COALESCE(SUM(p.jumlah_total) FILTER (WHERE kom.kode = \'KAMBING\'), 0) AS pop_kambing,
                COALESCE(SUM(p.jumlah_total) FILTER (WHERE kom.kode = \'DOMBA\'), 0) AS pop_domba,
                COALESCE(SUM(p.jumlah_total) FILTER (WHERE kom.kode = \'AYAM_POTONG\'), 0) AS pop_ayampotong,
                COALESCE(SUM(p.jumlah_total) FILTER (WHERE kom.kode = \'AYAM_TELUR\'), 0) AS pop_ayamtelur,
                COALESCE(SUM(p.jumlah_total), 0) AS pop_total,
                k.fcode AS fcode,
                k.metadata_id AS metadata,
                \'Polygon\' AS shape,
                k.srs_id AS srs_id,
                k.remark AS remark,
                k.geom AS geom
            FROM kecamatan k
            LEFT JOIN desa d ON d.kecamatan_id = k.id
            LEFT JOIN populasi_ternak p ON p.desa_id = d.id AND p.tahun = EXTRACT(YEAR FROM CURRENT_DATE)::SMALLINT
            LEFT JOIN komoditas kom ON kom.id = p.komoditas_id
            GROUP BY k.id, k.nama_kecamatan, k.kode_kecamatan, k.fcode, k.metadata_id, k.srs_id, k.remark, k.geom;
        ');
    }
};
