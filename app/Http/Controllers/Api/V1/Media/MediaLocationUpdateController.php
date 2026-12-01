<?php

namespace App\Http\Controllers\Api\V1\Media;

use App\Http\Controllers\Controller;
use App\Http\Requests\Media\MediaLocationUpdateRequest;
use App\Http\Resources\MediaAssetResource;
use App\Models\User;
use App\Services\Media\MediaLocationUpdateService;
use Illuminate\Http\JsonResponse;

class MediaLocationUpdateController extends Controller
{
    // Update the manual or corrected capture coordinates for tenant-visible media.
    public function __invoke(
        MediaLocationUpdateRequest $request,
        string $media,
        MediaLocationUpdateService $locationUpdater,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $asset = $locationUpdater->update(
            $actor,
            $media,
            $request->validated(),
            $request->ip(),
            $request->userAgent(),
            $request->attributes->get('request_id'),
        );

        return response()->json([
            'data' => (new MediaAssetResource($asset))->resolve($request),
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }
}
