<?php

namespace App\Http\Controllers\Api\V1\Battery;

use App\Http\Controllers\Controller;
use App\Http\Requests\Battery\BatteryStoreRequest;
use App\Http\Resources\BatteryResource;
use App\Models\User;
use App\Services\Battery\BatteryManagementService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class BatteryStoreController extends Controller
{
    // [BAT-02] Register a new battery pack.
    public function __invoke(
        BatteryStoreRequest $request,
        BatteryManagementService $service
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $battery = $service->create(
            actor: $actor,
            data: $request->validated(),
            ip: $request->ip(),
            agent: $request->userAgent(),
            requestId: $request->attributes->get('request_id')
        );

        return response()->json([
            'data' => (new BatteryResource($battery))->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ], Response::HTTP_CREATED);
    }
}
