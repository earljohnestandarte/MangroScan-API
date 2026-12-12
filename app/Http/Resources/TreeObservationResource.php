<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TreeObservationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $payload = [
            'tree_observation_id' => $this->tree_observation_id,
            'tree_entity_id' => $this->tree_entity_id,
            'mission_id' => $this->mission_id,
            'flight_session_id' => $this->flight_session_id,
            'model_run_id' => $this->model_run_id,
            'source_media_id' => $this->source_media_id,
            'tree_code' => $this->tree_code,
            'tree_location' => $this->geometry($this->tree_location_geojson ?? $this->tree_location),
            'crown_polygon' => $this->geometry($this->crown_polygon_geojson ?? $this->crown_polygon),
            'bounding_box' => $this->bounding_box,
            'detection_confidence' => $this->detection_confidence,
            'final_species_id' => $this->final_species_id,
            'final_height_meters' => $this->final_height_meters,
            'final_estimated_age_years' => $this->final_estimated_age_years,
            'validation_status' => $this->validation_status,
            'created_at' => $this->created_at?->utc()->toIso8601String(),
            'updated_at' => $this->updated_at?->utc()->toIso8601String(),
        ];

        if ($this->source_dataset_id !== null) {
            $payload['source_dataset_id'] = $this->source_dataset_id;
        }

        if ($this->relationLoaded('speciesPredictions')) {
            $payload['species_predictions'] = SpeciesClassificationResultResource::collection($this->speciesPredictions)->resolve($request);
        }

        if ($this->relationLoaded('heightEstimations')) {
            $payload['height_estimations'] = CanopyHeightEstimationResource::collection($this->heightEstimations)->resolve($request);
        }

        if ($this->relationLoaded('ageEstimations')) {
            $payload['age_estimations'] = AgeEstimationResource::collection($this->ageEstimations)->resolve($request);
        }

        if ($this->relationLoaded('sourceMedia') && $this->sourceMedia) {
            $payload['source_media'] = (new MediaAssetResource($this->sourceMedia))->resolve($request);
        }

        if ($this->relationLoaded('modelRun') && $this->modelRun) {
            $payload['processing_job_id'] = $this->modelRun->processing_job_id;
        }

        if ($this->relationLoaded('verifier')
            || $this->relationLoaded('finalSpecies')
            || $this->relationLoaded('sourceMedia')
            || $request->boolean('include_audit')) {
            $verified = in_array($this->validation_status, ['validated', 'corrected'], true);
            $rejected = $this->validation_status === 'rejected';
            $payload['ai_category'] = $this->ai_category;
            $payload['ai_confidence'] = $this->ai_confidence;
            $payload['requires_manual_verification'] = (bool) $this->requires_manual_verification;
            $payload['verification_label'] = $rejected
                ? 'Rejected'
                : ($verified ? 'Manually verified' : 'AI-generated - Unverified');
            $payload['verified_by'] = $this->verified_by;
            $payload['verified_by_name'] = $this->relationLoaded('verifier') && $this->verifier
                ? trim($this->verifier->first_name.' '.$this->verifier->last_name)
                : null;
            $payload['verified_at'] = $this->verified_at?->utc()->toIso8601String();
            $payload['rejection_reason'] = $this->rejection_reason;
            $payload['final_species_name'] = $this->relationLoaded('finalSpecies') && $this->finalSpecies
                ? $this->finalSpecies->scientific_name
                : null;
            $payload['source_image_filename'] = $this->relationLoaded('sourceMedia') && $this->sourceMedia
                ? $this->sourceMedia->file_name
                : null;
            $payload['region_coordinates'] = $this->bounding_box;
        }

        return $payload;
    }

    /** @return array<string, mixed>|null */
    private function geometry(mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }
        if (is_string($value)) {
            $value = json_decode($value, true, flags: JSON_THROW_ON_ERROR);
        }

        return is_array($value) ? $value : null;
    }
}
