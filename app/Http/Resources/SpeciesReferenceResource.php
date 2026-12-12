<?php

namespace App\Http\Resources;

use App\Models\SpeciesGrowthModel;
use App\Services\Species\ModelSpeciesLabels;
use App\Services\Species\SpeciesPhotos;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class SpeciesReferenceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $photos = app(SpeciesPhotos::class);
        $gallery = $photos->gallery($this->species_id);
        $cover = $gallery['cover_photo_id'] === null ? null : ($gallery['photos'][$gallery['cover_photo_id']] ?? null);
        $name = Str::lower($this->scientific_name);
        $genus = Str::before($name, ' spp.');
        $modelTaxonomy = match (true) {
            in_array($genus, ModelSpeciesLabels::GENERA, true) => ['level' => 'genus', 'label' => Str::ucfirst($genus)],
            in_array($name, ModelSpeciesLabels::SPECIES, true) => ['level' => 'species', 'label' => $this->scientific_name],
            default => null,
        };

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
            'cover_photo' => $cover === null ? null : $photos->present($this->species_id, $cover),
            'model_taxonomy' => $modelTaxonomy,
            'growth_models' => $this->whenLoaded('growthModels', fn () => $this->growthModels
                ->map(fn (SpeciesGrowthModel $model) => $model->only([
                    'growth_model_id', 'model_name', 'formula_type', 'formula_expression',
                    'min_height_meters', 'max_height_meters', 'source_reference', 'confidence_notes', 'is_active',
                ]))->all()),
        ];
    }
}
