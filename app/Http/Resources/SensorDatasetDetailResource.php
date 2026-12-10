<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SensorDatasetDetailResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $flight = $this->whenLoaded('flight');
        $mission = $flight?->relationLoaded('mission') ? $flight->mission : null;
        $site = $mission?->relationLoaded('site') ? $mission->site : null;
        $sensor = $this->whenLoaded('sensor');

        return [
            'sensor_dataset_id' => $this->sensor_dataset_id,
            'flight_session_id' => $this->flight_session_id,
            'flight_code' => $flight?->flight_code,
            'mission_id' => $mission?->mission_id,
            'mission_code' => $mission?->mission_code,
            'mission_title' => $mission?->mission_title,
            'site_id' => $site?->site_id,
            'site_name' => $site?->site_name,
            'organization_id' => $site?->organization_id,
            'sensor_id' => $this->sensor_id,
            'sensor_name' => $sensor?->sensor_name,
            'sensor_type' => $sensor?->sensor_type,
            'dataset_type' => $this->dataset_type,
            'file_name' => $this->file_name,
            'file_format' => $this->file_format,
            'checksum_sha256' => $this->checksum_sha256,
            'file_size_bytes' => $this->file_size_bytes,
            'spatial_reference' => $this->spatial_reference,
            'quality_status' => $this->quality_status,
            'processing_status' => $this->processing_status ?? 'uploaded',
            'processing_stage' => $this->processing_stage ?? ($this->processing_status ?? 'uploaded'),
            'progress_percent' => (int) ($this->progress_percent ?? 0),
            'processing_profile' => $this->processing_profile,
            'spatial_dataset_id' => $this->spatial_dataset_id,
            'active_processing_job_id' => $this->active_processing_job_id,
            'processing_error' => $this->processing_error,
            'processed_at' => $this->processed_at?->utc()->toIso8601String(),
            'recorded_start_at' => $this->recorded_start_at?->utc()->toIso8601String(),
            'recorded_end_at' => $this->recorded_end_at?->utc()->toIso8601String(),
            'metadata' => $this->metadata,
            'created_at' => $this->created_at?->utc()->toIso8601String(),
            'updated_at' => $this->updated_at?->utc()->toIso8601String(),
        ];
    }
}

