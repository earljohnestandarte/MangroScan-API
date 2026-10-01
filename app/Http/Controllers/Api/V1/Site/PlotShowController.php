<?php

namespace App\Http\Controllers\Api\V1\Site;

use App\Http\Controllers\Controller;
use App\Http\Resources\MonitoringPlotResource;
use App\Models\User;
use App\Services\Site\ScopedMonitoringPlotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlotShowController extends Controller
{
    // [PLOT-04] Get monitoring plot details
    public function __invoke(
        Request $request,
        string $plot,
        ScopedMonitoringPlotService $scopedPlots
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $target = $scopedPlots->find($actor, $plot);

        return response()->json([
            'data' => (new MonitoringPlotResource($target))->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
