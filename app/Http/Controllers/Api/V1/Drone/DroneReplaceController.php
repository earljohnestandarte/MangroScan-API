<?php

namespace App\Http\Controllers\Api\V1\Drone;

use App\Http\Controllers\Controller;
use App\Http\Requests\Drone\DroneReplaceRequest;
use App\Http\Resources\DroneResource;
use App\Models\User;
use App\Services\Drone\DroneUpdateService;
use App\Services\Drone\ScopedDroneService;
use Illuminate\Http\JsonResponse;

class DroneReplaceController extends Controller
{
    // [DRONE-05] Replace a drone inventory record
    public function __invoke(
        DroneReplaceRequest $request,
        string $drone,
        ScopedDroneService $scopedDrones,
        DroneUpdateService $droneUpdate
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $target = $scopedDrones->find($actor, $drone);

        $target = $droneUpdate->update(
            $actor,
            $target,
            $request->validated(),
            $request->ip(),
            $request->userAgent(),
            $request->attributes->get('request_id')
        );

        return response()->json([
            'data' => (new DroneResource($target))->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
