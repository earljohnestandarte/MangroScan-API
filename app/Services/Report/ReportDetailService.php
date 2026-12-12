<?php

namespace App\Services\Report;

use App\Models\Report;
use App\Models\ReportJob;
use App\Models\User;
use App\Services\Setting\RuntimeConfigService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ReportDetailService
{
    public function __construct(
        private readonly ScopedReportService $reports,
        private readonly RuntimeConfigService $runtimeConfig,
    ) {}

    /** @return array{report: Report, source_summary: array<string, mixed>} */
    public function get(User $actor, string $id): array
    {
        $report = $this->reports->find($actor, $id);
        $source = DB::table('v_report_source_summary')
            ->where('organization_id', $actor->organization_id)
            ->where('mission_id', $report->mission_id)
            ->where('site_id', $report->site_id)
            ->firstOrFail();

        $source->species_count = DB::table('tree_observations')->where('mission_id', $report->mission_id)
            ->whereNull('deleted_at')->where('validation_status', '<>', 'rejected')
            ->whereNotNull('final_species_id')->distinct()->count('final_species_id');

        return ['report' => $report, 'source_summary' => $this->summary($source)];
    }

    /**
     * Build complete RP-001..RP-004 report preview evidence without altering the strict RPT-03 contract.
     *
     * @return array<string, mixed>
     */
    public function preview(User $actor, string $id): array
    {
        $base = $this->get($actor, $id);
        /** @var Report $report */
        $report = $base['report'];

        $mission = DB::table('survey_missions')
            ->where('mission_id', $report->mission_id)
            ->first();
        $site = DB::table('survey_sites')
            ->where('site_id', $report->site_id)
            ->first();

        $treeQuery = DB::table('tree_observations as tree')
            ->leftJoin('mangrove_species as sp', 'sp.species_id', '=', 'tree.final_species_id')
            ->leftJoin('media_assets as media', 'media.media_asset_id', '=', 'tree.source_media_id')
            ->leftJoin('users as verifier', 'verifier.user_id', '=', 'tree.verified_by')
            ->where('tree.mission_id', $report->mission_id)
            ->whereNull('tree.deleted_at')
            ->select([
                'tree.tree_observation_id',
                'tree.tree_code',
                'tree.detection_confidence',
                'tree.ai_category',
                'tree.ai_confidence',
                'tree.requires_manual_verification',
                'tree.final_species_id',
                'tree.final_height_meters',
                'tree.final_estimated_age_years',
                'tree.validation_status',
                'tree.verified_by',
                'tree.verified_at',
                'tree.rejection_reason',
                'verifier.first_name as verifier_first_name',
                'verifier.last_name as verifier_last_name',
                'sp.scientific_name as species_name',
                'media.file_name as source_file_name',
            ]);

        if (DB::getDriverName() === 'pgsql') {
            $treeQuery->selectRaw('ST_X(tree.tree_location) AS longitude, ST_Y(tree.tree_location) AS latitude');
        } else {
            $treeQuery->addSelect('tree.tree_location');
        }

        $treeRows = $treeQuery->orderBy('tree.tree_code')->orderBy('tree.tree_observation_id')->get();
        $confThreshold = $this->runtimeConfig->confidenceThreshold();

        $matchNotes = DB::table('validation_matches as m')
            ->join('validation_sessions as s', 's.validation_session_id', '=', 'm.validation_session_id')
            ->where('s.mission_id', $report->mission_id)
            ->whereNotNull('m.notes')
            ->select(['m.tree_observation_id', 'm.notes', 'm.validated_at'])
            ->orderBy('m.validated_at')
            ->get()
            ->groupBy('tree_observation_id');

        $sessionNotes = DB::table('validation_sessions')
            ->where('mission_id', $report->mission_id)
            ->whereNotNull('notes')
            ->pluck('notes')
            ->filter(fn ($n): bool => is_string($n) && trim($n) !== '')
            ->values()
            ->all();

        $groundNotes = DB::table('ground_truth_tree_records as gt')
            ->join('validation_sessions as s', 's.validation_session_id', '=', 'gt.validation_session_id')
            ->where('s.mission_id', $report->mission_id)
            ->whereNotNull('gt.remarks')
            ->pluck('gt.remarks')
            ->filter(fn ($n): bool => is_string($n) && trim($n) !== '')
            ->values()
            ->all();

        $detections = [];
        $rejectedDetections = [];
        $speciesCounts = [];
        $allFieldNotes = array_values(array_unique(array_merge($sessionNotes, $groundNotes)));
        $mapFeatures = [];
        $verifiedCount = 0;
        $aiOnlyCount = 0;

        foreach ($treeRows as $row) {
            $lat = null;
            $lng = null;
            if (isset($row->latitude, $row->longitude) && is_numeric($row->latitude) && is_numeric($row->longitude)) {
                $lat = (float) $row->latitude;
                $lng = (float) $row->longitude;
            } elseif (isset($row->tree_location) && is_string($row->tree_location)) {
                $decoded = json_decode($row->tree_location, true);
                if (is_array($decoded) && isset($decoded['coordinates'][0], $decoded['coordinates'][1])) {
                    $lng = (float) $decoded['coordinates'][0];
                    $lat = (float) $decoded['coordinates'][1];
                }
            }

            if ($lat !== null && $lng !== null && abs($lat) < 0.0001 && abs($lng) < 0.0001) {
                $lat = null;
                $lng = null;
            }

            $category = is_string($row->species_name) && trim($row->species_name) !== ''
                ? $row->species_name
                : 'Unclassified';
            $conf = $row->detection_confidence !== null ? round((float) $row->detection_confidence, 4) : null;
            $aiCategory = $row->ai_category ?: $category;
            $aiConfidence = $row->ai_confidence !== null ? round((float) $row->ai_confidence, 4) : $conf;
            $requiresManual = (bool) ($row->requires_manual_verification ?? false)
                || ($conf !== null && $conf < $confThreshold);

            $isRejected = $row->validation_status === 'rejected';
            $isVerified = in_array($row->validation_status, ['validated', 'corrected'], true);
            $verifierName = trim((string) ($row->verifier_first_name ?? '').' '.(string) ($row->verifier_last_name ?? ''));

            // Flagged or manually flagged unverified records render "AI-generated - Unverified" everywhere (IP-005b).
            $verificationLabel = $isRejected
                ? 'Rejected'
                : ($isVerified
                    ? 'Manually verified'
                    : ($requiresManual ? 'AI-generated - Unverified' : 'AI-generated'));

            $treeNotesList = collect($matchNotes->get($row->tree_observation_id, []))
                ->pluck('notes')
                ->filter(fn ($n): bool => is_string($n) && trim($n) !== '')
                ->values()
                ->all();
            foreach ($treeNotesList as $tn) {
                if (! in_array($tn, $allFieldNotes, true)) {
                    $allFieldNotes[] = $tn;
                }
            }
            $joinedNotes = $treeNotesList ? implode(' | ', $treeNotesList) : null;

            $age = $row->final_estimated_age_years !== null ? round((float) $row->final_estimated_age_years, 2) : null;
            $height = $row->final_height_meters !== null ? round((float) $row->final_height_meters, 2) : null;

            $item = [
                'tree_observation_id' => $row->tree_observation_id,
                'tree_code' => $row->tree_code,
                'mission_code' => $mission->mission_code ?? $base['source_summary']['mission']['mission_code'],
                'image_name' => $row->source_file_name ?: null,
                'category' => $category,
                'confidence' => $conf,
                'ai_category' => $aiCategory,
                'ai_confidence' => $aiConfidence,
                'verified_category' => $isVerified ? $category : null,
                'verified_by' => $row->verified_by,
                'verified_by_name' => $verifierName !== '' ? $verifierName : null,
                'verified_at' => $row->verified_at ? (string) $row->verified_at : null,
                'rejection_reason' => $row->rejection_reason,
                'requires_manual_verification' => $requiresManual && ! $isVerified && ! $isRejected,
                'verification_status' => $verificationLabel,
                'verification_status_detailed' => $isRejected ? 'Rejected' : ($isVerified ? 'Manually verified' : 'AI-generated - Unverified'),
                'validation_status_raw' => $row->validation_status,
                'latitude' => $lat,
                'longitude' => $lng,
                'height_meters' => $height,
                'age_estimate_years' => $age,
                'notes' => $joinedNotes,
            ];

            if ($isRejected) {
                $rejectedDetections[] = $item;
                continue;
            }

            $speciesCounts[$category] = ($speciesCounts[$category] ?? 0) + 1;
            if ($isVerified) {
                $verifiedCount++;
            } else {
                $aiOnlyCount++;
            }

            $detections[] = $item;

            if ($lat !== null && $lng !== null) {
                $mapFeatures[] = [
                    'type' => 'Feature',
                    'id' => $row->tree_observation_id,
                    'geometry' => ['type' => 'Point', 'coordinates' => [$lng, $lat]],
                    'properties' => [
                        'tree_observation_id' => $row->tree_observation_id,
                        'tree_code' => $row->tree_code,
                        'mission_id' => $report->mission_id,
                        'mission_code' => $mission->mission_code ?? null,
                        'species_name' => $category,
                        'detection_confidence' => $conf,
                        'final_height_meters' => $height,
                        'final_estimated_age_years' => $age,
                        'validation_status' => $row->validation_status,
                    ],
                ];
            }
        }

        $speciesBreakdown = [];
        foreach ($speciesCounts as $speciesName => $count) {
            $speciesBreakdown[] = ['species' => $speciesName, 'count' => $count];
        }

        $locationParts = array_filter([
            $site->city_municipality ?? null,
            $site->province ?? null,
        ], fn ($p): bool => is_string($p) && trim($p) !== '');
        $locationLabel = implode(', ', $locationParts) ?: ($site->site_name ?? 'Not available');
        $surveyDate = $mission?->actual_start_at ?? $mission?->planned_start_at ?? null;

        $latestPdfJob = ReportJob::query()
            ->ofKind(ReportJob::KIND_PDF_REPORT)
            ->where('report_id', $report->report_id)
            ->where('job_status', 'completed')
            ->orderByDesc('completed_at')
            ->first();
        $disk = (string) config('mangroscan.media.disk', 'local');
        $hasGeneratedPdf = $latestPdfJob !== null
            && is_string($latestPdfJob->storage_key)
            && Storage::disk($disk)->exists($latestPdfJob->storage_key);

        $defaultLimitations = sprintf(
            'AI detections below the %.0f%% confidence threshold (< %.2f) are labeled AI-generated - Unverified and require manual verification; detections >= %.2f pass without low-confidence flags. Rejected false positives are excluded from active totals while retained in audit history. Missing GPS, source imagery, or age records are reported as Not available.',
            $confThreshold * 100,
            $confThreshold,
            $confThreshold,
        );

        return [
            'report_id' => $report->report_id,
            'report_title' => $report->report_title,
            'report_status' => $report->report_status,
            'generated_at' => CarbonImmutable::now('UTC')->toIso8601String(),
            'has_generated_pdf' => $hasGeneratedPdf,
            'pdf_file_name' => $latestPdfJob?->file_name,
            'conf_threshold' => $confThreshold,
            'mission' => [
                'mission_id' => $report->mission_id,
                'mission_code' => $mission->mission_code ?? $base['source_summary']['mission']['mission_code'],
                'mission_title' => $mission->mission_title ?? $base['source_summary']['mission']['mission_title'],
                'mission_status' => $mission->mission_status ?? $base['source_summary']['mission']['mission_status'],
                'survey_date' => $surveyDate,
                'site_name' => $site->site_name ?? $base['source_summary']['site']['site_name'],
                'site_code' => $site->site_code ?? $base['source_summary']['site']['site_code'],
                'location' => $locationLabel,
            ],
            'totals' => [
                'total_detections' => count($detections),
                'manually_verified' => $verifiedCount,
                'ai_generated' => $aiOnlyCount,
                'rejected_count' => count($rejectedDetections),
                'georeferenced_count' => count($mapFeatures),
                'species_breakdown' => $speciesBreakdown,
            ],
            'field_notes' => $allFieldNotes,
            'detections' => $detections,
            'rejected_detections' => $rejectedDetections,
            'map_geojson' => [
                'type' => 'FeatureCollection',
                'features' => $mapFeatures,
            ],
            'limitations' => (is_string($report->limitations) && trim($report->limitations) !== '')
                ? trim($report->limitations)
                : $defaultLimitations,
        ];
    }

    /** @return array<string, mixed> */
    private function summary(object $row): array
    {
        return [
            'mission' => [
                'mission_id' => $row->mission_id,
                'mission_code' => $row->mission_code,
                'mission_title' => $row->mission_title,
                'mission_status' => $row->mission_status,
            ],
            'site' => [
                'site_id' => $row->site_id,
                'site_code' => $row->site_code,
                'site_name' => $row->site_name,
            ],
            'trees' => [
                'total' => (int) $row->tree_count,
                'distinct_species' => (int) $row->species_count,
                'validated' => (int) $row->validated_tree_count,
                'unvalidated' => (int) $row->unvalidated_tree_count,
                'rejected' => (int) $row->rejected_tree_count,
            ],
            'validation' => [
                'sessions' => (int) $row->validation_session_count,
                'open_sessions' => (int) $row->open_validation_session_count,
                'completed_sessions' => (int) $row->completed_validation_session_count,
                'ground_truth_records' => (int) $row->ground_truth_count,
            ],
            'accuracy' => $this->accuracy($row),
        ];
    }

    /** @return array<string, string|null> */
    private function accuracy(object $row): array
    {
        $result = [];
        foreach (['species_accuracy', 'count_precision', 'count_recall', 'count_f1', 'height_rmse', 'age_mae'] as $type) {
            $result[$type] = $row->{$type} === null ? null : number_format((float) $row->{$type}, 6, '.', '');
        }

        return $result;
    }
}
