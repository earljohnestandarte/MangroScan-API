<?php

namespace App\Http\Controllers\Api\V1\Site;

use App\Http\Controllers\Controller;
use App\Http\Resources\SiteBoundaryResource;
use App\Models\User;
use App\Services\Site\ScopedSiteBoundaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SiteBoundaryShowController extends Controller
{
    // [BOUND-04] Get site boundary details
    public function __invoke(
        Request $request,
        string $boundary,
        ScopedSiteBoundaryService $scopedBoundaries
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $target = $scopedBoundaries->find($actor, $boundary);

        return response()->json([
            'data' => (new SiteBoundaryResource($target))->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
