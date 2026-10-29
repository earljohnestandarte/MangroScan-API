<?php

namespace App\Http\Controllers\Api\V1\Ai;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\AiModelUpdateRequest;
use App\Http\Resources\AiModelResource;
use App\Models\AiModel;
use Illuminate\Http\JsonResponse;

class AiModelUpdateController extends Controller
{
    // [MODEL-04] Update one global AI model.
    public function __invoke(AiModelUpdateRequest $request, string $model): JsonResponse
    {
        /** @var AiModel $registryModel */
        $registryModel = AiModel::query()->findOrFail($model);
        $registryModel->fill($request->validated());
        $registryModel->save();

        return response()->json([
            'data' => (new AiModelResource($registryModel))->resolve($request),
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }
}
