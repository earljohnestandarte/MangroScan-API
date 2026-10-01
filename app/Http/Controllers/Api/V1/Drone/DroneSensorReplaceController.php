<?php

namespace App\Http\Controllers\Api\V1\Drone;

use App\Http\Controllers\Controller;
use App\Http\Requests\Drone\DroneSensorReplaceRequest;
use App\Http\Resources\DroneSensorResource;
use App\Models\User;
use App\Services\Drone\DroneSensorUpdateService;
use App\Services\Drone\ScopedDroneSensorService;
use Illuminate\Http\JsonResponse;

class DroneSensorReplaceController extends Controller
{
    // [SENSOR-05] Replace a sensor configuration
    public function __invoke(
        DroneSensorReplaceRequest $request,
        string $sensor,
        ScopedDroneSensorService $scopedSensors,
        DroneSensorUpdateService $updateService
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $sensorModel = $scopedSensors->find($actor, $sensor);

        $updated = $updateService->update(
            $actor,
            $sensorModel,
            $request->validated(),
            $request->ip(),
            $request->userAgent(),
            $request->attributes->get('request_id')
        );

        return response()->json([
            'data' => (new DroneSensorResource($updated))->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
