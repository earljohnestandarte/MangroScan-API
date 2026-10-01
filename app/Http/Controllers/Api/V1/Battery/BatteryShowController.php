<?php

namespace App\Http\Controllers\Api\V1\Battery;

use App\Http\Controllers\Controller;
use App\Http\Resources\BatteryResource;
use App\Models\User;
use App\Services\Battery\ScopedBatteryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BatteryShowController extends Controller
{
    // [BAT-04] Get battery pack details.
    public function __invoke(
        Request $request,
        string $battery,
        ScopedBatteryService $scopedBattery
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $target = $scopedBattery->find($actor, $battery);

        return response()->json([
            'data' => (new BatteryResource($target))->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
