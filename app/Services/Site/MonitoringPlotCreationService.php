<?php

namespace App\Services\Site;

use App\Exceptions\WorkflowConflictException;
use App\Models\MonitoringPlot;
use App\Models\SurveySite;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MonitoringPlotCreationService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /** @param array<string, mixed> $data */
    public function create(User $actor, SurveySite $site, array $data, ?string $ipAddress, ?string $userAgent, ?string $requestId): MonitoringPlot
    {
        return DB::transaction(function () use ($actor, $site, $data, $ipAddress, $userAgent, $requestId): MonitoringPlot {
            if (MonitoringPlot::withTrashed()->where('site_id', $site->site_id)->where('plot_code', $data['plot_code'])->exists()) {
                throw new WorkflowConflictException('A plot with this code already exists in the site.', [
                    'plot_code' => $data['plot_code'],
                ]);
            }

            $plotId = (string) Str::uuid();
            $now = Carbon::now();
            $geometry = json_encode($data['plot_geom'], JSON_THROW_ON_ERROR);
            $boundaryId = $data['site_boundary_id'] ?? null;
            $area = $data['area_square_meters'] ?? null;
            if (DB::getDriverName() === 'pgsql') {
                $measurement = PostgisSurveyGeometry::measure($geometry, 'plot_geom');
                $area ??= PostgisSurveyGeometry::plotArea($measurement['square_meters']);
            }
            PostgisSurveyGeometry::assertPlotInsideSurvey($geometry, $site->site_id, $boundaryId);
            $attributes = [
                'plot_id' => $plotId,
                'site_id' => $site->site_id,
                'plot_code' => $data['plot_code'],
                'plot_name' => $data['plot_name'] ?? null,
                'area_square_meters' => $area,
                'description' => $data['description'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $this->insert($attributes, $geometry);
            $this->auditLogger->record(
                action: 'plot.create', tableName: 'monitoring_plots', recordId: $plotId,
                userId: $actor->user_id, oldValues: null,
                newValues: [...array_diff_key($attributes, array_flip(['created_at', 'updated_at'])), 'plot_geom' => $data['plot_geom'], 'site_boundary_id' => $boundaryId],
                ipAddress: $ipAddress, userAgent: $userAgent, requestId: $requestId,
            );

            return MonitoringPlot::query()->withPlotGeoJson()->findOrFail($plotId);
        });
    }

    /** @param array<string, mixed> $attributes */
    private function insert(array $attributes, string $geoJson): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            DB::table('monitoring_plots')->insert([...$attributes, 'plot_geom' => $geoJson]);

            return;
        }

        DB::insert(
            'INSERT INTO monitoring_plots (plot_id, site_id, plot_code, plot_name, plot_geom, area_square_meters, description, created_at, updated_at) VALUES (?, ?, ?, ?, ST_SetSRID(ST_GeomFromGeoJSON(?), 4326), ?, ?, ?, ?)',
            [$attributes['plot_id'], $attributes['site_id'], $attributes['plot_code'], $attributes['plot_name'], $geoJson, $attributes['area_square_meters'], $attributes['description'], $attributes['created_at'], $attributes['updated_at']],
        );
    }
}
