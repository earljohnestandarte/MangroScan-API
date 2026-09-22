<?php

namespace App\Http\Controllers\Api\V1\Drone;

use App\Http\Controllers\Controller;
use App\Http\Resources\SensorCalibrationResource;
use App\Models\SensorCalibration;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SensorCalibrationIndexController extends Controller
{
    public function __invoke(Request $request, ?string $sensor = null): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $query = SensorCalibration::query()
            ->whereHas('sensor.drone', function ($q) use ($actor): void {
                $q->where('organization_id', $actor->organization_id);
            })
            ->with(['sensor']);

        if ($sensor) {
            $query->where('sensor_id', $sensor);
        }

        $perPage = (int) $request->input('per_page', 25);
        $calibrations = $query->orderByDesc('calibration_date')->paginate($perPage);

        return response()->json([
            'data' => SensorCalibrationResource::collection(collect($calibrations->items()))->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
                'page' => $calibrations->currentPage(),
                'per_page' => $calibrations->perPage(),
                'total' => $calibrations->total(),
            ],
        ]);
    }
}
