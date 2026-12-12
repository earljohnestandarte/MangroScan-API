<?php

namespace App\Http\Controllers\Api\V1\Species;

use App\Http\Controllers\Controller;
use App\Models\SpeciesGrowthModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GrowthModelIndexController extends Controller
{
    /** List active scientific mangrove growth models available for age estimation provenance. */
    public function __invoke(Request $request): JsonResponse
    {
        $models = SpeciesGrowthModel::query()
            ->with('species:species_id,scientific_name,common_name,local_name')
            ->where('is_active', true)
            ->orderBy('model_name')
            ->get()
            ->map(static fn (SpeciesGrowthModel $model): array => [
                'growth_model_id' => $model->growth_model_id,
                'species_id' => $model->species_id,
                'scientific_name' => $model->species?->scientific_name,
                'common_name' => $model->species?->common_name,
                'model_name' => $model->model_name,
                'formula_type' => $model->formula_type,
                'formula_expression' => $model->formula_expression,
                'min_height_meters' => $model->min_height_meters,
                'max_height_meters' => $model->max_height_meters,
                'source_reference' => $model->source_reference,
                'confidence_notes' => $model->confidence_notes,
                'is_active' => $model->is_active,
            ]);

        return response()->json([
            'data' => $models,
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }
}
