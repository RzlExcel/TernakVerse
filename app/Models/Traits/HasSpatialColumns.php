<?php

namespace App\Models\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

trait HasSpatialColumns
{
    /**
     * Scope query untuk mengonversi kolom geometri PostGIS ke GeoJSON string saat SELECT.
     * Menggunakan ST_AsGeoJSON(kolom) AS kolom sehingga data langsung siap dikonsumsi Leaflet/MapLibre.
     */
    public function scopeWithGeoJson(Builder $query, array|string $columns = ['geom']): Builder
    {
        $columns = (array) $columns;
        $table = $this->getTable();

        // Ambil semua kolom non-geometri terlebih dahulu jika belum ada select spesifik
        if (empty($query->getQuery()->columns)) {
            $query->select("{$table}.*");
        }

        static $hasPostgis = null;
        if ($hasPostgis === null) {
            if (DB::getDriverName() !== 'pgsql') {
                $hasPostgis = false;
            } else {
                try {
                    $hasPostgis = ! empty(DB::select("SELECT 1 FROM pg_extension WHERE extname = 'postgis'"));
                } catch (\Throwable $e) {
                    $hasPostgis = false;
                }
            }
        }

        foreach ($columns as $column) {
            if ($hasPostgis) {
                $query->selectRaw("ST_AsGeoJSON({$table}.{$column}) AS {$column}");
            } else {
                $query->selectRaw("{$table}.{$column} AS {$column}");
            }
        }

        return $query;
    }

    /**
     * Scope query untuk memfilter fitur spasial di dalam Bounding Box (BBOX).
     * Sangat efisien menggunakan operator GiST index PostGIS (&&).
     *
     * @param  float  $minX  Longitude minimum (Barat)
     * @param  float  $minY  Latitude minimum (Selatan)
     * @param  float  $maxX  Longitude maksimum (Timur)
     * @param  float  $maxY  Latitude maksimum (Utara)
     */
    public function scopeWithinBBox(Builder $query, string $column, float $minX, float $minY, float $maxX, float $maxY): Builder
    {
        $table = $this->getTable();

        if (DB::getDriverName() === 'pgsql') {
            return $query->whereRaw(
                "{$table}.{$column} && ST_MakeEnvelope(?, ?, ?, ?, 4326)",
                [$minX, $minY, $maxX, $maxY]
            );
        }

        // SQLite / non-PostgreSQL fallback:
        // Use JSON coordinate extraction if geometry is stored as GeoJSON
        return $query->where(function (Builder $q) use ($table, $column, $minX, $minY, $maxX, $maxY) {
            $q->whereNotNull("{$table}.{$column}")
                ->whereRaw("CAST(json_extract({$table}.{$column}, '$.coordinates[0]') AS NUMERIC) BETWEEN ? AND ?", [$minX, $maxX])
                ->whereRaw("CAST(json_extract({$table}.{$column}, '$.coordinates[1]') AS NUMERIC) BETWEEN ? AND ?", [$minY, $maxY]);
        });
    }

    /**
     * Scope query untuk memfilter fitur yang berpotongan (intersect) dengan GeoJSON poligon/titik lain.
     */
    public function scopeIntersectsWith(Builder $query, string $column, array|string $geoJson): Builder
    {
        $table = $this->getTable();
        $jsonString = is_array($geoJson) ? json_encode($geoJson) : $geoJson;

        if (DB::getDriverName() === 'pgsql') {
            return $query->whereRaw(
                "ST_Intersects({$table}.{$column}, ST_SetSRID(ST_GeomFromGeoJSON(?), 4326))",
                [$jsonString]
            );
        }

        // SQLite / non-PostgreSQL fallback:
        return $query->whereNotNull("{$table}.{$column}");
    }

    /**
     * Scope query untuk mencari fitur dalam radius jarak tertentu (dalam meter).
     * Menggunakan kalkulasi PostGIS Geography pada ellipsoid WGS84.
     */
    public function scopeDistanceWithinSphere(
        Builder $query,
        string $column,
        float $longitude,
        float $latitude,
        float $maxDistanceMeters
    ): Builder {
        $table = $this->getTable();

        if (DB::getDriverName() === 'pgsql') {
            return $query->whereRaw(
                "ST_DWithin({$table}.{$column}::geography, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?)",
                [$longitude, $latitude, $maxDistanceMeters]
            );
        }

        // SQLite / non-PostgreSQL fallback:
        $deltaLat = $maxDistanceMeters / 111320.0;
        $cosLat = cos(deg2rad($latitude));
        $deltaLng = $maxDistanceMeters / (111320.0 * ($cosLat != 0 ? abs($cosLat) : 1.0));

        $minX = $longitude - $deltaLng;
        $maxX = $longitude + $deltaLng;
        $minY = $latitude - $deltaLat;
        $maxY = $latitude + $deltaLat;

        return $query->where(function (Builder $q) use ($table, $column, $minX, $minY, $maxX, $maxY) {
            $q->whereNotNull("{$table}.{$column}")
                ->whereRaw("CAST(json_extract({$table}.{$column}, '$.coordinates[0]') AS NUMERIC) BETWEEN ? AND ?", [$minX, $maxX])
                ->whereRaw("CAST(json_extract({$table}.{$column}, '$.coordinates[1]') AS NUMERIC) BETWEEN ? AND ?", [$minY, $maxY]);
        });
    }

    /**
     * Scope query untuk memfilter apakah geometri memuat titik tertentu (ST_Contains).
     */
    public function scopeContains(Builder $query, string $column, float $longitude, float $latitude): Builder
    {
        $table = $this->getTable();

        if (DB::getDriverName() === 'pgsql') {
            return $query->whereRaw(
                "ST_Contains({$table}.{$column}, ST_SetSRID(ST_MakePoint(?, ?), 4326))",
                [$longitude, $latitude]
            );
        }

        return $query->whereNotNull("{$table}.{$column}");
    }

    /**
     * Mengonversi model ini menjadi format GeoJSON Feature terstandarisasi (RFC 7946).
     */
    public function toGeoJsonFeature(array $customProperties = [], string $geometryColumn = 'geom'): array
    {
        $geometry = $this->{$geometryColumn};

        // Jika geometry berupa string JSON (misal hasil ST_AsGeoJSON)
        if (is_string($geometry)) {
            $geometry = json_decode($geometry, true);
        }

        $attributes = $this->attributesToArray();
        unset($attributes[$geometryColumn]);

        $properties = ! empty($customProperties) ? $customProperties : $attributes;

        return [
            'type' => 'Feature',
            'id' => $this->getKey(),
            'geometry' => $geometry,
            'properties' => $properties,
        ];
    }
}
