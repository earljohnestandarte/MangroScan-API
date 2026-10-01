<?php

namespace App\Http\Controllers\Api\V1\Drone;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Drone\DroneSensorDeleteService;
use App\Services\Drone\ScopedDroneSensorService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DroneSensorDeleteController extends Controller
{
    // [SENSOR-06] Soft-delete a drone sensor
    public function __invoke(
        Request $request,
        string $sensor,
        ScopedDroneSensorService $scopedSensors,
        DroneSensorDeleteService $deleteService
    ): Response {
        /** @var User $actor */
        $actor = $request->user();

        $sensorModel = $scopedSensors->find($actor, $sensor);

        $deleteService->delete(
            sensor: $sensorModel,
            actor: $actor,
            ip: $request->ip(),
            agent: $request->userAgent(),
            requestId: $request->attributes->get('request_id')
        );

        return response()->noContent();
    }
}
