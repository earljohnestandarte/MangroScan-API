<?php

namespace App\Http\Controllers\Api\V1\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\Site\SiteReplaceRequest;
use App\Http\Resources\SurveySiteResource;
use App\Models\User;
use App\Services\Site\ScopedSurveySiteService;
use App\Services\Site\SurveySiteUpdateService;
use Illuminate\Http\JsonResponse;

class SiteReplaceController extends Controller
{
    // [SITE-06] Full replacement of a survey site
    public function __invoke(
        SiteReplaceRequest $request,
        string $site,
        ScopedSurveySiteService $scopedSites,
        SurveySiteUpdateService $siteUpdate
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $target = $scopedSites->find($actor, $site);

        $target = $siteUpdate->update(
            $actor,
            $target,
            $request->validated(),
            $request->ip(),
            $request->userAgent(),
            $request->attributes->get('request_id')
        );

        return response()->json([
            'data' => (new SurveySiteResource($target))->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
