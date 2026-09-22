<?php

namespace App\Http\Controllers\Api\V1\Share;

use App\Http\Controllers\Controller;
use App\Models\ShareLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PublicShareShowController extends Controller
{
    public function __invoke(Request $request, string $token): JsonResponse
    {
        /** @var ShareLink|null $shareLink */
        $shareLink = ShareLink::with(['mission.site'])
            ->where('token', $token)
            ->where('is_active', true)
            ->first();

        if (! $shareLink) {
            return response()->json([
                'error' => [
                    'code' => 'NOT_FOUND',
                    'message' => 'The shared mission link was not found or has been revoked.',
                ],
            ], 404);
        }

        if ($shareLink->isExpired()) {
            return response()->json([
                'error' => [
                    'code' => 'LINK_EXPIRED',
                    'message' => 'This shared mission link has expired.',
                ],
            ], 410);
        }

        $shareLink->increment('access_count');
        $shareLink->update(['last_accessed_at' => now()]);

        $mission = $shareLink->mission;
        $treeCount = $mission ? DB::table('tree_count_summaries')->where('mission_id', $mission->mission_id)->first() : null;

        return response()->json([
            'data' => [
                'share_info' => [
                    'share_link_id' => $shareLink->share_link_id,
                    'title' => $shareLink->title,
                    'description' => $shareLink->description,
                    'expires_at' => $shareLink->expires_at?->toISOString(),
                    'created_at' => $shareLink->created_at?->toISOString(),
                ],
                'mission' => $mission ? [
                    'mission_id' => $mission->mission_id,
                    'mission_name' => $mission->mission_title,
                    'mission_code' => $mission->mission_code,
                    'status' => $mission->mission_status,
                    'planned_start_date' => $mission->planned_start_at?->toISOString(),
                    'site_name' => $mission->site?->site_name,
                    'site_area_hectares' => $mission->site?->area_hectares,
                    'location_name' => $mission->site ? trim("{$mission->site->city_municipality}, {$mission->site->province}") : null,
                ] : null,
                'summary' => $treeCount ? [
                    'total_trees' => $treeCount->total_trees,
                    'healthy_count' => $treeCount->healthy_count,
                    'degraded_count' => $treeCount->degraded_count,
                    'dead_count' => $treeCount->dead_count,
                    'average_height_m' => $treeCount->average_height_m,
                    'average_confidence' => $treeCount->average_confidence,
                ] : null,
            ],
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
