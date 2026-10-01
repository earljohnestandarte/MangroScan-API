<?php

namespace App\Http\Controllers\Api\V1\Site;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Site\MonitoringPlotDeleteService;
use App\Services\Site\ScopedMonitoringPlotService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PlotDeleteController extends Controller
{
    // [PLOT-06] Soft-delete a monitoring plot
    public function __invoke(
        Request $request,
        string $plot,
        ScopedMonitoringPlotService $scopedPlots,
        MonitoringPlotDeleteService $deleteService
    ): Response {
        /** @var User $actor */
        $actor = $request->user();

        $target = $scopedPlots->find($actor, $plot);

        $deleteService->delete(
            plot: $target,
            actor: $actor,
            ip: $request->ip(),
            agent: $request->userAgent(),
            requestId: $request->attributes->get('request_id')
        );

        return response()->noContent();
    }
}
