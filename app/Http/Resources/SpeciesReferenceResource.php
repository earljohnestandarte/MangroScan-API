<?php

namespace App\Http\Resources;

use App\Models\SpeciesGrowthModel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SpeciesReferenceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'species_id' => $this->species_id,
            'scientific_name' => $this->scientific_name,
            'common_name' => $this->common_name,
            'local_name' => $this->local_name,
            'description' => $this->description,
            'typical_growth_rate_cm_per_year' => $this->typical_growth_rate_cm_per_year,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->utc()->toIso8601String(),
            'updated_at' => $this->updated_at?->utc()->toIso8601String(),
            'growth_models' => $this->whenLoaded('growthModels', fn () => $this->growthModels
                ->map(fn (SpeciesGrowthModel $model) => $model->only([
                    'growth_model_id', 'model_name', 'formula_type', 'formula_expression',
                    'min_height_meters', 'max_height_meters', 'source_reference', 'confidence_notes', 'is_active',
                ]))->all()),
        ];
    }
}
