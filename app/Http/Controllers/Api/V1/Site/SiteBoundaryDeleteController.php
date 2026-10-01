<?php

namespace App\Http\Controllers\Api\V1\Site;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Site\ScopedSiteBoundaryService;
use App\Services\Site\SiteBoundaryDeleteService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SiteBoundaryDeleteController extends Controller
{
    // [BOUND-06] Soft-delete a site boundary
    public function __invoke(
        Request $request,
        string $boundary,
        ScopedSiteBoundaryService $scopedBoundaries,
        SiteBoundaryDeleteService $deleteService
    ): Response {
        /** @var User $actor */
        $actor = $request->user();

        $target = $scopedBoundaries->find($actor, $boundary);

        $deleteService->delete(
            boundary: $target,
            actor: $actor,
            ip: $request->ip(),
            agent: $request->userAgent(),
            requestId: $request->attributes->get('request_id')
        );

        return response()->noContent();
    }
}
