<?php

namespace App\Http\Controllers\Api\V1\Ai;

use App\Http\Controllers\Controller;
use App\Models\AiModel;
use App\Models\AiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AiServiceDestroyController extends Controller
{
    // [AISVC-05] Soft-delete or deregister one AI service node.
    public function __invoke(Request $request, string $service): JsonResponse
    {
        /** @var AiService $registryService */
        $registryService = AiService::query()->findOrFail($service);

        DB::transaction(function () use ($registryService): void {
            if (Schema::hasColumn('ai_services', 'is_deleted')) {
                $registryService->is_deleted = true;
            }
            AiModel::query()->where('ai_service_id', $registryService->ai_service_id)->delete();
            $registryService->delete();
        });

        return response()->json([
            'data' => [
                'deleted' => true,
                'service_id' => $service,
            ],
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
