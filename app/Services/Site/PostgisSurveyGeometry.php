<?php

namespace App\Services\Site;

use App\Models\SiteBoundary;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PostgisSurveyGeometry
{
    /** @return array{square_meters: float, center: array{type: string, coordinates: array{float, float}}} */
    public static function measure(string $geometryJson, string $field): array
    {
        $measurement = DB::selectOne(<<<'SQL'
            WITH polygon AS (SELECT ST_SetSRID(ST_GeomFromGeoJSON(?), 4326) AS geom),
                 checked AS (SELECT geom, ST_IsValidReason(geom) AS reason FROM polygon)
            SELECT reason,
                   CASE WHEN reason = 'Valid Geometry' THEN ST_Area(geom::geography) END AS square_meters,
                   CASE WHEN reason = 'Valid Geometry' THEN ST_AsGeoJSON(ST_PointOnSurface(geom), 15) END AS center
            FROM checked
            SQL, [$geometryJson]);

        if ($measurement->reason !== 'Valid Geometry') {
            throw ValidationException::withMessages([$field => ['Review the polygon vertices. '.$measurement->reason.'.']]);
        }
        $area = (float) $measurement->square_meters;
        if (! is_finite($area) || $area <= 0) {
            throw ValidationException::withMessages([$field => ['Draw a polygon that encloses a measurable area.']]);
        }

        return ['square_meters' => $area, 'center' => json_decode($measurement->center, true, flags: JSON_THROW_ON_ERROR)];
    }

    public static function assertPlotInsideSurvey(string $geometryJson, string $siteId, ?string $boundaryId): void
    {
        $survey = SiteBoundary::query()->where('site_id', $siteId)->where('boundary_type', 'survey_area');
        if ($boundaryId !== null) {
            $survey->whereKey($boundaryId);
            if (! $survey->exists()) {
                throw ValidationException::withMessages(['site_boundary_id' => ['Select a survey boundary belonging to this site.']]);
            }
        }
        if (DB::getDriverName() !== 'pgsql' || ($boundaryId === null && ! $survey->exists())) {
            return;
        }

        if (! $survey->whereRaw('ST_CoveredBy(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326), boundary_geom)', [$geometryJson])->exists()) {
            throw ValidationException::withMessages(['plot_geom' => ['Draw the entire monitoring plot inside a survey boundary for this site.']]);
        }
    }

    public static function plotArea(float $squareMeters): float
    {
        $rounded = round($squareMeters, 2);
        if ($rounded <= 0 || $rounded > 9999999999.99) {
            throw ValidationException::withMessages(['plot_geom' => ['Draw a plot whose area fits the supported precision.']]);
        }

        return $rounded;
    }
}
