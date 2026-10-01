<?php

namespace App\Http\Controllers\Api\V1\Battery;

use App\Http\Controllers\Controller;
use App\Http\Requests\Battery\BatteryUpdateRequest;
use App\Http\Resources\BatteryResource;
use App\Models\User;
use App\Services\Battery\BatteryManagementService;
use App\Services\Battery\ScopedBatteryService;
use Illuminate\Http\JsonResponse;

class BatteryUpdateController extends Controller
{
    // [BAT-05] Update or replace battery pack details.
    public function __invoke(
        BatteryUpdateRequest $request,
        string $battery,
        ScopedBatteryService $scopedBattery,
        BatteryManagementService $service
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $target = $scopedBattery->find($actor, $battery);

        $updated = $service->update(
            actor: $actor,
            battery: $target,
            data: $request->validated(),
            ip: $request->ip(),
            agent: $request->userAgent(),
            requestId: $request->attributes->get('request_id')
        );

        return response()->json([
            'data' => (new BatteryResource($updated))->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
