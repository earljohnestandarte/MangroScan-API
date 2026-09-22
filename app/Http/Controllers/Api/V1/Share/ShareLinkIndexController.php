<?php

namespace App\Http\Controllers\Api\V1\Share;

use App\Http\Controllers\Controller;
use App\Http\Resources\ShareLinkResource;
use App\Models\ShareLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShareLinkIndexController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $query = ShareLink::with(['mission', 'creator']);

        if ($request->has('mission_id')) {
            $query->where('mission_id', $request->input('mission_id'));
        }

        $links = $query->orderByDesc('created_at')->get();

        return response()->json([
            'data' => ShareLinkResource::collection($links)->resolve($request),
            'meta' => [
                'total' => $links->count(),
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
