<?php

namespace App\Http\Controllers\Api\V1\Drone;

use App\Http\Controllers\Controller;
use App\Http\Resources\DroneSensorResource;
use App\Models\User;
use App\Services\Drone\ScopedDroneSensorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DroneSensorShowController extends Controller
{
    // [SENSOR-04] Get sensor details
    public function __invoke(
        Request $request,
        string $sensor,
        ScopedDroneSensorService $scopedSensors
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $sensorModel = $scopedSensors->find($actor, $sensor);

        return response()->json([
            'data' => (new DroneSensorResource($sensorModel))->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
