<?php

namespace App\Services\Mission;

use App\Models\SiteBoundary;
use App\Services\Site\PostgisSurveyGeometry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MissionCoverage
{
    public static function validate(string $siteId, array $coverage): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $json = json_encode($coverage, JSON_THROW_ON_ERROR);
        PostgisSurveyGeometry::measure($json, 'planned_coverage');
        $boundaries = SiteBoundary::query()->where('site_id', $siteId)->where('boundary_type', 'survey_area');
        if ($boundaries->exists()
            && ! $boundaries->whereRaw('ST_CoveredBy(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326), boundary_geom)', [$json])->exists()) {
            throw ValidationException::withMessages(['planned_coverage' => ['Draw the mission coverage inside one survey boundary for the selected site.']]);
        }
    }

    public static function validateRoute(string $siteId, ?array $coverage, array $waypoints): void
    {
        usort($waypoints, static fn (array $a, array $b): int => $a['sequence_no'] <=> $b['sequence_no']);
        $coordinates = array_map(static fn (array $waypoint): array => array_map('floatval', $waypoint['location']['coordinates']), $waypoints);
        if (count(array_unique(array_map(static fn (array $position): string => implode(',', $position), $coordinates))) < 2) {
            throw ValidationException::withMessages(['waypoints' => ['Add at least two distinct waypoints for an autonomous plan.']]);
        }

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        $route = json_encode(['type' => 'LineString', 'coordinates' => $coordinates], JSON_THROW_ON_ERROR);
        if ($coverage !== null && ! DB::scalar(
            'SELECT ST_CoveredBy(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326), ST_SetSRID(ST_GeomFromGeoJSON(?), 4326))',
            [$route, json_encode($coverage, JSON_THROW_ON_ERROR)],
        )) {
            throw ValidationException::withMessages(['waypoints' => ['Keep the entire route inside the mission coverage area, including the legs between waypoints.']]);
        }
        if (SiteBoundary::query()->where('site_id', $siteId)->where('boundary_type', 'no_fly_zone')
            ->whereRaw('ST_Intersects(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326), boundary_geom)', [$route])->exists()) {
            throw ValidationException::withMessages(['waypoints' => ['Move waypoints or adjust the route to avoid the site’s no-fly zones.']]);
        }
    }
}
