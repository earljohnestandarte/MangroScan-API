<?php

namespace App\Http\Controllers\Api\V1\Ai;

use App\Http\Controllers\Controller;
use App\Models\AiModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AiModelDestroyController extends Controller
{
    // [MODEL-05] Soft-delete one global AI model and its version references.
    public function __invoke(Request $request, string $model): JsonResponse
    {
        /** @var AiModel $registryModel */
        $registryModel = AiModel::query()->findOrFail($model);

        DB::transaction(function () use ($registryModel): void {
            if (Schema::hasColumn('ai_models', 'is_deleted')) {
                $registryModel->is_deleted = true;
            }
            $registryModel->versions()->delete();
            $registryModel->delete();
        });

        return response()->json([
            'data' => [
                'deleted' => true,
                'model_id' => $model,
            ],
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
