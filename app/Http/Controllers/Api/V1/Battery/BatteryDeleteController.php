<?php

namespace App\Http\Controllers\Api\V1\Battery;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Battery\BatteryManagementService;
use App\Services\Battery\ScopedBatteryService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BatteryDeleteController extends Controller
{
    // [BAT-06] Soft-delete a battery pack.
    public function __invoke(
        Request $request,
        string $battery,
        ScopedBatteryService $scopedBattery,
        BatteryManagementService $service
    ): Response {
        /** @var User $actor */
        $actor = $request->user();

        $target = $scopedBattery->find($actor, $battery);

        $service->delete(
            battery: $target,
            actor: $actor,
            ip: $request->ip(),
            agent: $request->userAgent(),
            requestId: $request->attributes->get('request_id')
        );

        return response()->noContent();
    }
}
