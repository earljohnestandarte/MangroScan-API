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
        $treeCount = $mission
            ? DB::table('v_tree_count_summaries')
                ->where('mission_id', $mission->mission_id)
                ->selectRaw('SUM(total_detected_trees) as total_detected_trees, SUM(validated_tree_count) as validated_tree_count')
                ->first()
            : null;
        if ($treeCount !== null && $treeCount->total_detected_trees === null) {
            $treeCount = null;
        }
        $obsStats = $mission
            ? DB::table('tree_observations')
                ->where('mission_id', $mission->mission_id)
                ->whereNull('deleted_at')
                ->where('validation_status', '!=', 'rejected')
                ->selectRaw("
                    COUNT(*) as total_count,
                    SUM(CASE WHEN validation_status IN ('validated', 'corrected') THEN 1 ELSE 0 END) as validated_count,
                    SUM(CASE WHEN validation_status = 'unvalidated' THEN 1 ELSE 0 END) as unvalidated_count,
                    AVG(detection_confidence) as avg_confidence,
                    AVG(final_height_meters) as avg_height_m
                ")
                ->first()
            : null;
        $speciesBreakdown = $mission
            ? DB::table('tree_observations as obs')
                ->leftJoin('mangrove_species as sp', 'obs.final_species_id', '=', 'sp.species_id')
                ->where('obs.mission_id', $mission->mission_id)
                ->whereNull('obs.deleted_at')
                ->where('obs.validation_status', '!=', 'rejected')
                ->selectRaw("
                    COALESCE(sp.scientific_name, obs.ai_category, 'Unclassified') as species_name,
                    sp.common_name,
                    COUNT(*) as detection_count,
                    SUM(CASE WHEN obs.validation_status = 'unvalidated' THEN 1 ELSE 0 END) as unvalidated_count
                ")
                ->groupBy('sp.scientific_name', 'obs.ai_category', 'sp.common_name')
                ->orderByDesc('detection_count')
                ->limit(8)
                ->get()
                ->map(fn (object $row): array => [
                    'species_name' => (string) $row->species_name,
                    'common_name' => $row->common_name !== null ? (string) $row->common_name : null,
                    'count' => (int) $row->detection_count,
                    'unvalidated_count' => (int) $row->unvalidated_count,
                ])
                ->all()
            : [];

        $hasSummary = $treeCount !== null || ($obsStats !== null && (int) $obsStats->total_count > 0);
        $locationName = $mission?->site
            ? implode(', ', array_filter([
                $mission->site->city_municipality,
                $mission->site->province,
            ]))
            : '';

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
                    'mission_objective' => $mission->mission_objective,
                    'status' => $mission->mission_status,
                    'planned_start_date' => $mission->planned_start_at?->toISOString(),
                    'site_name' => $mission->site?->site_name,
                    'site_area_hectares' => $mission->site?->area_hectares !== null ? (float) $mission->site->area_hectares : null,
                    'location_name' => $locationName !== '' ? $locationName : null,
                ] : null,
                'summary' => $hasSummary ? [
                    'total_trees' => (int) ($treeCount?->total_detected_trees ?? $obsStats?->total_count ?? 0),
                    'observed_records' => (int) ($obsStats?->total_count ?? 0),
                    'validated_count' => (int) ($obsStats?->validated_count ?? $treeCount?->validated_tree_count ?? 0),
                    'unvalidated_count' => (int) ($obsStats?->unvalidated_count ?? 0),
                    'estimated_density_per_hectare' => ($mission?->site?->area_hectares !== null && (float) $mission->site->area_hectares > 0 && ($treeCount?->total_detected_trees ?? $obsStats?->total_count ?? 0) > 0)
                        ? round((float) ($treeCount?->total_detected_trees ?? $obsStats?->total_count ?? 0) / (float) $mission->site->area_hectares, 2)
                        : null,
                    'average_height_m' => $obsStats?->avg_height_m !== null ? round((float) $obsStats->avg_height_m, 2) : null,
                    'average_confidence' => $obsStats?->avg_confidence !== null ? round((float) $obsStats->avg_confidence, 4) : 0.0,
                    'species_breakdown' => $speciesBreakdown,
                ] : null,
            ],
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
