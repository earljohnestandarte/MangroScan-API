<?php

namespace App\Http\Controllers\Api\V1\Share;

use App\Http\Controllers\Controller;
use App\Http\Requests\Share\ShareLinkStoreRequest;
use App\Http\Resources\ShareLinkResource;
use App\Models\ShareLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class ShareLinkStoreController extends Controller
{
    public function __invoke(ShareLinkStoreRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $shareLink = ShareLink::create([
            'mission_id' => $validated['mission_id'],
            'token' => Str::random(48),
            'title' => $validated['title'] ?? null,
            'description' => $validated['description'] ?? null,
            'expires_at' => $validated['expires_at'] ?? null,
            'is_active' => true,
            'created_by' => $request->user()?->user_id,
        ]);

        $shareLink->load(['mission', 'creator']);

        return response()->json([
            'data' => (new ShareLinkResource($shareLink))->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ], 201);
    }
}
