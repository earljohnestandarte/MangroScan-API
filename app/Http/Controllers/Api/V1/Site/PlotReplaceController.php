<?php

namespace App\Http\Controllers\Api\V1\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\Site\PlotReplaceRequest;
use App\Http\Resources\MonitoringPlotResource;
use App\Models\User;
use App\Services\Site\MonitoringPlotUpdateService;
use App\Services\Site\ScopedMonitoringPlotService;
use Illuminate\Http\JsonResponse;

class PlotReplaceController extends Controller
{
    // [PLOT-05] Replace a monitoring plot
    public function __invoke(
        PlotReplaceRequest $request,
        string $plot,
        ScopedMonitoringPlotService $scopedPlots,
        MonitoringPlotUpdateService $updateService
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $target = $scopedPlots->find($actor, $plot);

        $updated = $updateService->update(
            $actor,
            $target,
            $request->validated(),
            $request->ip(),
            $request->userAgent(),
            $request->attributes->get('request_id')
        );

        return response()->json([
            'data' => (new MonitoringPlotResource($updated))->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
