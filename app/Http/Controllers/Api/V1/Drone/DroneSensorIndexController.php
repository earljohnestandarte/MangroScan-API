<?php

namespace App\Http\Controllers\Api\V1\Drone;

use App\Http\Controllers\Controller;
use App\Http\Resources\DroneSensorResource;
use App\Models\User;
use App\Services\Drone\ScopedDroneSensorService;
use App\Services\Drone\ScopedDroneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DroneSensorIndexController extends Controller
{
    // [SENSOR-03] List sensors attached to a drone
    public function __invoke(
        Request $request,
        string $drone,
        ScopedDroneService $scopedDrones,
        ScopedDroneSensorService $scopedSensors
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        // Ensure drone exists and is tenant-owned
        $scopedDrones->find($actor, $drone);

        $sensors = $scopedSensors->listForDrone($actor, $drone);

        return response()->json([
            'data' => DroneSensorResource::collection($sensors)->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
                'count' => $sensors->count(),
            ],
        ]);
    }
}
