<?php

namespace App\Http\Controllers\Api\V1\Media;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Media\MediaAssetDeleteService;
use App\Services\Media\ScopedMediaAssetService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MediaDeleteController extends Controller
{
    // [MEDIA-07] Soft-delete a media asset
    public function __invoke(
        Request $request,
        string $media,
        ScopedMediaAssetService $scopedMedia,
        MediaAssetDeleteService $deleteService
    ): Response {
        /** @var User $actor */
        $actor = $request->user();

        $target = $scopedMedia->find($actor, $media);

        $deleteService->delete(
            media: $target,
            actor: $actor,
            ip: $request->ip(),
            agent: $request->userAgent(),
            requestId: $request->attributes->get('request_id')
        );

        return response()->noContent();
    }
}
