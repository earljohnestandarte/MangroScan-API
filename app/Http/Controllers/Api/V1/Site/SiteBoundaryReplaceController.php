<?php

namespace App\Http\Controllers\Api\V1\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\Site\SiteBoundaryReplaceRequest;
use App\Http\Resources\SiteBoundaryResource;
use App\Models\User;
use App\Services\Site\ScopedSiteBoundaryService;
use App\Services\Site\SiteBoundaryUpdateService;
use Illuminate\Http\JsonResponse;

class SiteBoundaryReplaceController extends Controller
{
    // [BOUND-05] Replace a site boundary
    public function __invoke(
        SiteBoundaryReplaceRequest $request,
        string $boundary,
        ScopedSiteBoundaryService $scopedBoundaries,
        SiteBoundaryUpdateService $updateService
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $target = $scopedBoundaries->find($actor, $boundary);

        $updated = $updateService->update(
            $actor,
            $target,
            $request->validated(),
            $request->ip(),
            $request->userAgent(),
            $request->attributes->get('request_id')
        );

        return response()->json([
            'data' => (new SiteBoundaryResource($updated))->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
