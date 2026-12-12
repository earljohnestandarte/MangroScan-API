<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SurveyMissionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $payload = [
            'mission_id' => $this->mission_id,
            'site_id' => $this->site_id,
            'mission_code' => $this->mission_code,
            'mission_title' => $this->mission_title,
            'mission_objective' => $this->mission_objective,
            'planned_start_at' => $this->planned_start_at?->utc()->toIso8601String(),
            'planned_end_at' => $this->planned_end_at?->utc()->toIso8601String(),
            'actual_start_at' => $this->actual_start_at?->utc()->toIso8601String(),
            'actual_end_at' => $this->actual_end_at?->utc()->toIso8601String(),
            'status' => $this->mission_status,
            'coverage_target_hectares' => $this->coverage_target_hectares,
            'coverage_completed_hectares' => $this->coverage_completed_hectares,
            'created_by' => $this->created_by,
            'approved_by' => $this->approved_by,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];

        if ($this->planned_coverage !== null) {
            $payload['planned_coverage'] = $this->planned_coverage;
        }

        if ($this->relationLoaded('site')) {
            $payload['site'] = (new SurveySiteResource($this->site))->resolve($request);
            $payload['site_name'] = $this->site?->site_name;
        }

        if ($this->flights_count !== null) {
            $payload['flights_count'] = (int) $this->flights_count;
        }

        return $payload;
    }
}
