<?php

namespace App\Http\Controllers\Api\V1\Site;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Site\ScopedSurveySiteService;
use App\Services\Site\SurveySiteDeleteService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SiteDeleteController extends Controller
{
    // [SITE-05] Soft-delete a survey site
    public function __invoke(
        Request $request,
        string $site,
        ScopedSurveySiteService $scopedSites,
        SurveySiteDeleteService $siteDelete
    ): Response {
        /** @var User $actor */
        $actor = $request->user();

        $target = $scopedSites->find($actor, $site);

        $siteDelete->delete(
            $target,
            $actor,
            $request->ip(),
            $request->userAgent(),
            $request->attributes->get('request_id')
        );

        return response()->noContent();
    }
}
