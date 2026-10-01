<?php

namespace App\Http\Controllers\Api\V1\Drone;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Drone\DroneDeleteService;
use App\Services\Drone\ScopedDroneService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DroneDeleteController extends Controller
{
    // [DRONE-06] Soft-delete a drone record
    public function __invoke(
        Request $request,
        string $drone,
        ScopedDroneService $scopedDrones,
        DroneDeleteService $droneDelete
    ): Response {
        /** @var User $actor */
        $actor = $request->user();

        $target = $scopedDrones->find($actor, $drone);

        $droneDelete->delete(
            drone: $target,
            actor: $actor,
            ip: $request->ip(),
            agent: $request->userAgent(),
            requestId: $request->attributes->get('request_id')
        );

        return response()->noContent();
    }
}
