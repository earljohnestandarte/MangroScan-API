<?php

namespace App\Services\Processing;

use App\Exceptions\DownstreamServiceException;
use App\Models\AiService;
use App\Models\MediaAsset;
use App\Models\ModelRun;
use App\Models\ProcessingJob;
use App\Services\Audit\AuditLogger;
use App\Services\Dashboard\DashboardReadModelRefresher;
use App\Services\Setting\RuntimeConfigService;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ProcessingJobExecutionService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly RuntimeConfigService $runtimeConfig,
        private readonly DashboardReadModelRefresher $readModelRefresher,
    ) {}

    public function execute(string $jobId): void
    {
        $job = DB::transaction(function () use ($jobId): ?ProcessingJob {
            $locked = ProcessingJob::query()->lockForUpdate()->find($jobId);
            if (! $locked instanceof ProcessingJob) {
                return null;
            }
            if ($locked->job_status === 'completed' || $locked->job_status === 'running') {
                return null;
            }

            $startedAt = now('UTC');
            $locked->update([
                'job_status' => 'running',
                'started_at' => $startedAt,
                'error_message' => null,
                'failed_at' => null,
            ]);

            DB::table('model_runs')
                ->where('processing_job_id', $jobId)
                ->where('run_status', 'queued')
                ->update([
                    'run_status' => 'running',
                    'started_at' => $startedAt,
                ]);

            $inputMediaIds = collect($locked->input_summary['media_ids'] ?? []);
            if ($inputMediaIds->isNotEmpty()) {
                DB::table('media_assets')
                    ->whereIn('media_asset_id', $inputMediaIds)
                    ->update([
                        'processing_status' => 'processing',
                        'updated_at' => $startedAt,
                    ]);
            }

            return $locked->refresh();
        });

        if (! $job instanceof ProcessingJob) {
            return;
        }

        $mediaIds = collect($job->input_summary['media_ids'] ?? []);
        $priorMediaStatuses = DB::table('media_assets')
            ->whereIn('media_asset_id', $mediaIds)
            ->pluck('processing_status', 'media_asset_id')
            ->all();

        $totalTrees = 0;
        $totalFrames = 0;
        $totalProcessingMs = 0.0;
        $flaggedCount = 0;
        $lastAnnotatedUrl = null;

        try {
            $aiService = $this->resolveAiService();
            if ($aiService instanceof AiService && $aiService->health_status === 'unavailable') {
                throw new DownstreamServiceException(
                    'Analysis failed. Please retry. Downstream AI service is currently unavailable.',
                    503,
                    'SERVICE_UNAVAILABLE',
                );
            }

            $apiKey = $this->resolveApiKey($aiService);
            $configuredBaseUrl = config('mangroscan.ai_services.base_url');
            $baseUrl = is_string($configuredBaseUrl) && trim($configuredBaseUrl) !== ''
                ? trim($configuredBaseUrl)
                : ($aiService?->base_url ?: 'http://127.0.0.1:8001');
            $confThreshold = $this->runtimeConfig->confidenceThreshold();

            $runs = ModelRun::query()
                ->where('processing_job_id', $jobId)
                ->get()
                ->groupBy('input_media_id');

            $staged = [];

            // Stage 1: Perform all downstream AI HTTP calls in memory before writing any detection rows (IP-004c atomicity).
            foreach ($mediaIds as $mediaId) {
                $asset = MediaAsset::query()->with('flight.mission.site')->find($mediaId);
                if (! $asset instanceof MediaAsset) {
                    throw new DownstreamServiceException(
                        "Analysis failed. Please retry. Referenced media asset [{$mediaId}] was not found.",
                        404,
                        'FILE_NOT_FOUND',
                    );
                }

                $filePath = Storage::disk($asset->storage_disk)->path($asset->storage_key);
                if (! file_exists($filePath)) {
                    throw new DownstreamServiceException(
                        "Analysis failed. Please retry. Input media asset file does not exist on disk: {$asset->storage_key}",
                        500,
                        'FILE_NOT_FOUND',
                    );
                }

                $isVideo = str_starts_with($asset->mime_type ?? '', 'video/')
                    || $asset->file_type === 'video'
                    || in_array(strtolower(pathinfo($asset->file_name, PATHINFO_EXTENSION)), ['mp4', 'mov', 'avi', 'mkv'], true);

                // Prefer combined YOLO26-Seg analysis endpoint so species, bboxes, and segmentation polygons arrive in one pass.
                $endpoint = $isVideo ? 'analyze/video' : 'analyze/image';
                $url = rtrim($baseUrl, '/').'/api/v1/'.$endpoint;

                Log::info("ProcessingJob {$jobId}: Sending {$asset->file_name} to AI Module at {$url}");

                $response = $this->dispatchMultipartFile($url, $apiKey, $filePath, $asset->file_name);

                if ($response->status() === 404) {
                    $fallback = rtrim($baseUrl, '/').'/api/v1/'.($isVideo ? 'detection/video' : 'detection/image');
                    $response = $this->dispatchMultipartFile($fallback, $apiKey, $filePath, $asset->file_name);
                }

                if ($response->status() === 422 || $response->status() === 415) {
                    $detailMsg = $this->extractAiErrorMessage($response->json());
                    $userMsg = str_contains($detailMsg, 'Analysis cannot be performed on this image.')
                        ? $detailMsg
                        : 'Analysis cannot be performed on this image. '.$detailMsg;
                    throw new DownstreamServiceException(trim($userMsg), $response->status(), 'UNSUITABLE_MEDIA');
                }

                if (! $response->successful()) {
                    throw new DownstreamServiceException(
                        'Analysis failed. Please retry. Downstream AI service returned status '.$response->status().': '.Str::limit($response->body(), 600),
                        502,
                        'DOWNSTREAM_ERROR',
                    );
                }

                $data = $response->json();
                if (! is_array($data)) {
                    throw new DownstreamServiceException(
                        'Analysis failed. Please retry. AI service returned an unreadable response payload.',
                        502,
                        'DOWNSTREAM_INVALID_RESPONSE',
                    );
                }

                $videoTracking = $isVideo ? $this->validateVideoTracking($data) : null;
                $assetTrees = $videoTracking !== null
                    ? $videoTracking['unique_tree_count']
                    : (int) ($data['tree_count'] ?? count($data['detections'] ?? []));
                $assetFrames = $isVideo ? (int) ($data['frames_processed'] ?? 1) : 1;
                $assetDuration = (float) ($data['processing_time_ms'] ?? 0.0);

                $annotatedRel = $isVideo ? ($data['annotated_video'] ?? null) : ($data['annotated_image'] ?? null);
                $annotatedUrl = $this->copyAnnotatedArtifact(is_string($annotatedRel) ? $annotatedRel : null, $baseUrl, $apiKey);
                if ($annotatedUrl) {
                    $lastAnnotatedUrl = $annotatedUrl;
                }

                $frameWidth = isset($data['frame_width']) ? (int) $data['frame_width'] : (isset($data['video_width']) ? (int) $data['video_width'] : null);
                $frameHeight = isset($data['frame_height']) ? (int) $data['frame_height'] : (isset($data['video_height']) ? (int) $data['video_height'] : null);
                if (! $isVideo && ($frameWidth === null || $frameHeight === null)) {
                    $dims = @getimagesize($filePath);
                    if (is_array($dims) && isset($dims[0], $dims[1])) {
                        $frameWidth = (int) $dims[0];
                        $frameHeight = (int) $dims[1];
                    }
                }

                $detections = $this->extractNormalizedDetections($data, $isVideo, $frameWidth, $frameHeight);
                $mediaRun = $runs->get($mediaId)?->first();
                if ($videoTracking !== null) {
                    $identityContext = [
                        $asset->checksum_sha256 ?: $asset->media_asset_id,
                        $mediaRun?->model_version_id,
                        $videoTracking['tracking']['algorithm'],
                        $videoTracking['tracking']['version'],
                        $videoTracking['tracking']['configuration'] ?? [],
                        $data['frame_interval'] ?? null,
                    ];
                    foreach ($detections as &$detection) {
                        $detection['video_tracking']['identity_key'] = hash('sha256', json_encode([
                            $identityContext, $detection['video_tracking']['track_id'], $detection['frame_number'],
                            $detection['bbox'], $detection['video_tracking']['member_track_ids'],
                        ], JSON_THROW_ON_ERROR));
                    }
                    unset($detection);
                }

                $totalTrees += $assetTrees;
                $totalFrames += $assetFrames;
                $totalProcessingMs += $assetDuration;

                $staged[] = [
                    'asset' => $asset,
                    'runId' => $mediaRun?->model_run_id,
                    'videoTracking' => $videoTracking,
                    'treeCount' => $assetTrees,
                    'framesProcessed' => $assetFrames,
                    'processingMs' => $assetDuration,
                    'annotatedUrl' => $annotatedUrl,
                    'detections' => $detections,
                ];
            }

            // Stage 2: Single atomic transaction persists observations, species, confidence flags, and job status (IP-004c).
            $completedAt = now('UTC');
            DB::transaction(function () use ($job, $jobId, $staged, $confThreshold, $completedAt, &$totalTrees, $totalFrames, $totalProcessingMs, $lastAnnotatedUrl, &$flaggedCount): void {
                // Serialize observation sets and tree codes from concurrent jobs for this mission.
                DB::table('survey_missions')->where('mission_id', $job->mission_id)->lockForUpdate()->first();
                $videos = [];
                foreach ($staged as $entry) {
                    $video = $entry['videoTracking'];
                    $persistence = $video === null ? null : $this->prepareVideoObservationSet(
                        $job, $entry['asset'], $entry['detections'], $completedAt,
                    );
                    $assetFlags = $persistence !== null && $persistence !== 'replaced' ? null : $this->persistAssetObservations(
                        job: $job,
                        asset: $entry['asset'],
                        runId: $entry['runId'],
                        detections: $entry['detections'],
                        confThreshold: $confThreshold,
                        now: $completedAt,
                        trackedVideo: $video !== null,
                    );
                    if ($persistence === 'duplicate_source' || ($video === null && $assetFlags === null)) {
                        $totalTrees -= $entry['treeCount'];
                    }
                    if ($assetFlags !== null) {
                        $flaggedCount += $assetFlags;
                    }
                    if ($video !== null) {
                        $videos[] = $video + [
                            'media_asset_id' => $entry['asset']->media_asset_id,
                            'model_run_id' => $entry['runId'],
                            'observation_persistence' => $persistence,
                            'annotated_artifact' => $entry['annotatedUrl'],
                        ];
                    }

                    DB::table('model_runs')
                        ->where('processing_job_id', $jobId)
                        ->where('input_media_id', $entry['asset']->media_asset_id)
                        ->update([
                            'run_status' => 'completed',
                            'completed_at' => $completedAt,
                        ]);

                    DB::table('media_assets')
                        ->where('media_asset_id', $entry['asset']->media_asset_id)
                        ->update([
                            'processing_status' => 'completed',
                            'updated_at' => $completedAt,
                        ]);
                }

                $outputSummary = [
                    'status' => 'success',
                    'architecture' => 'YOLO26 Instance Segmentation',
                    'conf_threshold' => $confThreshold,
                    'trees_detected' => $totalTrees,
                    'detections_flagged' => $flaggedCount,
                    'frames_processed' => $totalFrames,
                    'processing_time_ms' => round($totalProcessingMs, 2),
                    'annotated_artifact' => $lastAnnotatedUrl,
                    'media_count' => count($staged),
                    'attempt_number' => (int) ($job->attempt_number ?? 1),
                    'completed_at' => $completedAt->toIso8601String(),
                ];
                if ($videos !== []) {
                    $outputSummary['tree_count_semantics'] = count($videos) === count($staged)
                        ? 'estimated_unique_video_local_trees'
                        : 'mixed_image_detections_and_video_tracks';
                    $outputSummary['video_tracking'] = $videos;
                }

                DB::table('processing_jobs')
                    ->where('processing_job_id', $jobId)
                    ->update([
                        'job_status' => 'completed',
                        'output_summary' => json_encode($outputSummary, JSON_THROW_ON_ERROR),
                        'completed_at' => $completedAt,
                        'failed_at' => null,
                        'error_message' => null,
                        'updated_at' => $completedAt,
                    ]);

                $this->auditLogger->record(
                    action: 'processing.complete',
                    tableName: 'processing_jobs',
                    recordId: $jobId,
                    userId: $job->created_by,
                    oldValues: ['job_status' => 'running'],
                    newValues: [
                        'job_status' => 'completed',
                        'trees_detected' => $totalTrees,
                        'detections_flagged' => $flaggedCount,
                        'frames_processed' => $totalFrames,
                        'completed_at' => $completedAt->toIso8601String(),
                    ],
                    ipAddress: null,
                    userAgent: 'worker:processing-execution',
                    requestId: null,
                );
            });

            $this->readModelRefresher->refresh(false, true);

            Log::info("ProcessingJob {$jobId} successfully completed. Detections: {$totalTrees}, Flagged: {$flaggedCount}, Frames: {$totalFrames}");
        } catch (Throwable $exception) {
            Log::error("ProcessingJob {$jobId} failed: ".$exception->getMessage());

            $failedAt = now('UTC');
            $rawError = trim($exception->getMessage()) ?: 'Unexpected inference processing failure.';
            $failureMessage = str_contains($rawError, 'Analysis cannot be performed on this image.')
                || str_starts_with($rawError, 'Analysis failed. Please retry.')
                ? $rawError
                : 'Analysis failed. Please retry. '.$rawError;

            $failureSummary = [
                'status' => 'failed',
                'user_message' => str_contains($rawError, 'Analysis cannot be performed on this image.')
                    ? 'Analysis cannot be performed on this image.'
                    : 'Analysis failed. Please retry.',
                'failure_reason' => Str::limit($rawError, 1000, ''),
                'failed_at' => $failedAt->toIso8601String(),
                'attempt_number' => (int) ($job->attempt_number ?? 1),
                'retry_of_job_id' => $job->retry_of_job_id,
            ];

            DB::table('processing_jobs')
                ->where('processing_job_id', $jobId)
                ->update([
                    'job_status' => 'failed',
                    'error_message' => Str::limit($failureMessage, 5000, ''),
                    'output_summary' => json_encode($failureSummary, JSON_THROW_ON_ERROR),
                    'completed_at' => $failedAt,
                    'failed_at' => $failedAt,
                    'updated_at' => $failedAt,
                ]);

            DB::table('model_runs')
                ->where('processing_job_id', $jobId)
                ->where('run_status', '!=', 'completed')
                ->update([
                    'run_status' => 'failed',
                    'completed_at' => $failedAt,
                ]);

            if ($mediaIds->isNotEmpty()) {
                // Keep uploaded media assets intact (IP-006); restore prior completed assets or mark pending/queued/failed as failed.
                foreach ($mediaIds as $mId) {
                    $wasCompleted = ($priorMediaStatuses[$mId] ?? null) === 'completed';
                    DB::table('media_assets')
                        ->where('media_asset_id', $mId)
                        ->update([
                            'processing_status' => $wasCompleted ? 'completed' : 'failed',
                            'updated_at' => $failedAt,
                        ]);
                }
            }

            $this->auditLogger->record(
                action: 'processing.fail',
                tableName: 'processing_jobs',
                recordId: $jobId,
                userId: $job->created_by,
                oldValues: ['job_status' => 'running'],
                newValues: [
                    'job_status' => 'failed',
                    'failed_at' => $failedAt->toIso8601String(),
                    'error_message' => Str::limit($failureMessage, 500, ''),
                ],
                ipAddress: null,
                userAgent: 'worker:processing-execution',
                requestId: null,
            );

            $this->readModelRefresher->refresh(false, true);

            throw $exception;
        }
    }

    private function dispatchMultipartFile(string $url, string $apiKey, string $filePath, string $fileName): Response
    {
        $stream = fopen($filePath, 'r');
        if ($stream === false) {
            throw new DownstreamServiceException(
                "Analysis failed. Please retry. Could not read media file at {$filePath}",
                500,
                'FILE_READ_ERROR',
            );
        }

        try {
            return Http::withHeaders(['X-API-Key' => $apiKey])
                ->timeout(600)
                ->attach('file', $stream, $fileName)
                ->post($url);
        } catch (Throwable $transportException) {
            throw new DownstreamServiceException(
                'Analysis failed. Please retry. AI service could not be reached: '.$transportException->getMessage(),
                503,
                'SERVICE_UNAVAILABLE',
                $transportException,
            );
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    private function extractAiErrorMessage(mixed $payload): string
    {
        if (is_array($payload)) {
            $nested = $payload['error']['message'] ?? $payload['detail'] ?? $payload['message'] ?? null;
            if (is_string($nested) && trim($nested) !== '') {
                return trim($nested);
            }
        }

        return 'The uploaded image failed pre-inference quality checks.';
    }

    /** @return array<string, mixed> */
    private function validateVideoTracking(array $data): array
    {
        $tracking = $data['tracking'] ?? null;
        $trees = $data['trees'] ?? null;
        $count = $data['unique_tree_count'] ?? null;
        $sourceFrames = $data['source_frames'] ?? null;
        $width = $data['frame_width'] ?? null;
        $height = $data['frame_height'] ?? null;
        $invalid = static fn (string $reason) => new DownstreamServiceException(
            'Analysis failed. Please retry. AI video tracking response: '.$reason,
            502,
            'DOWNSTREAM_INVALID_RESPONSE',
        );
        if (! is_array($tracking) || ($tracking['schema_version'] ?? null) !== 1
            || ($tracking['count_semantics'] ?? null) !== 'estimated_unique_video_local_trees'
            || ! is_string($tracking['algorithm'] ?? null) || ! is_string($tracking['version'] ?? null)
            || ! is_array($trees) || ! array_is_list($trees)
            || $count !== count($trees) || ($data['trees_detected'] ?? null) !== $count
            || ! is_int($sourceFrames) || $sourceFrames < 1 || ! is_int($width) || $width < 1 || ! is_int($height) || $height < 1) {
            throw $invalid('a consistent track-based result with video dimensions is required.');
        }

        $seen = [];
        foreach ($trees as $tree) {
            $id = $tree['track_id'] ?? null;
            $members = $tree['member_track_ids'] ?? null;
            $frame = $tree['frame_number'] ?? null;
            $seconds = $tree['timestamp_seconds'] ?? null;
            $bbox = $tree['bbox'] ?? null;
            $x1 = $bbox['x1'] ?? null;
            $y1 = $bbox['y1'] ?? null;
            $x2 = $bbox['x2'] ?? null;
            $y2 = $bbox['y2'] ?? null;
            $species = $tree['species'] ?? null;
            if (! is_int($id) || $id < 1 || ! is_array($members) || ! array_is_list($members) || ! in_array($id, $members, true)
                || ! is_int($frame) || $frame < 1 || $frame > $sourceFrames || ! is_numeric($seconds) || ! is_finite((float) $seconds) || $seconds < 0
                || ! is_int($x1) || ! is_int($y1) || ! is_int($x2) || ! is_int($y2)
                || $x1 < 0 || $y1 < 0 || $x2 <= $x1 || $y2 <= $y1 || $x2 > $width || $y2 > $height
                || ($tree['is_non_mangrove'] ?? false) !== false
                || ! is_string($species['name'] ?? null) || ! is_numeric($species['confidence'] ?? null)) {
                throw $invalid('each canonical track requires valid members, coordinates, time, and species evidence.');
            }

            foreach ($members as $member) {
                if (! is_int($member) || $member < 1 || isset($seen[$member])) {
                    throw $invalid('a tracker identity may belong to only one tree.');
                }
                $seen[$member] = true;
            }
        }

        return array_intersect_key($data, array_flip([
            'unique_tree_count', 'raw_prediction_count', 'post_nms_detection_count', 'total_track_identities',
            'confirmed_track_count', 'merged_track_count', 'rejected_track_count', 'tracking', 'species_summary',
            'source_frames', 'frames_processed', 'frame_interval', 'processing_time_ms',
        ]));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function extractNormalizedDetections(array $data, bool $isVideo, ?int $frameWidth, ?int $frameHeight): array
    {
        $detections = [];
        $push = static function (array $det, ?int $frameNum, ?float $ts, ?int $sourceFrames) use (&$detections, $frameWidth, $frameHeight): void {
            if (! array_key_exists('confidence', $det) || ! is_numeric($det['confidence'])) {
                throw new RuntimeException('AI detection confidence is missing or non-numeric.');
            }
            $conf = (float) $det['confidence'];
            if (! is_finite($conf) || $conf < 0.0 || $conf > 1.0) {
                throw new RuntimeException("Detection confidence [{$conf}] is outside the allowed [0, 1] range.");
            }

            $speciesBlock = is_array($det['species'] ?? null) ? $det['species'] : null;
            $category = $speciesBlock['name']
                ?? $det['class_name']
                ?? 'Mangrove Canopy';
            $categoryConf = isset($speciesBlock['confidence']) && is_numeric($speciesBlock['confidence'])
                ? max(0.0, min(1.0, (float) $speciesBlock['confidence']))
                : $conf;

            $detections[] = [
                'bbox' => $det['bbox'] ?? null,
                'bbox_normalized' => $det['bbox_normalized'] ?? null,
                'segmentation_polygon' => $det['segmentation_polygon'] ?? $det['polygon'] ?? null,
                'confidence' => round($conf, 4),
                'category' => trim((string) $category) ?: 'Mangrove Canopy',
                'category_confidence' => round($categoryConf, 4),
                'is_non_mangrove' => (bool) ($det['is_non_mangrove'] ?? false),
                'frame_number' => $frameNum,
                'timestamp_seconds' => $ts,
                'source_frames' => $sourceFrames,
                'frame_width' => $frameWidth,
                'frame_height' => $frameHeight,
            ];
        };

        if ($isVideo) {
            foreach ($data['trees'] as $index => $tree) {
                $push($tree, $tree['frame_number'], (float) $tree['timestamp_seconds'], $data['source_frames']);
                $detections[$index]['video_tracking'] = [
                    'schema_version' => 1,
                    'track_id' => $tree['track_id'],
                    'member_track_ids' => $tree['member_track_ids'],
                    'species_evidence' => $tree['species_evidence'] ?? [],
                ];
            }

            return $detections;
        }

        foreach (($data['detections'] ?? []) as $det) {
            if (is_array($det)) {
                $push(
                    $det,
                    isset($det['frame_number']) ? (int) $det['frame_number'] : null,
                    isset($det['timestamp_seconds']) ? (float) $det['timestamp_seconds'] : null,
                    null,
                );
            }
        }

        return $detections;
    }

    /** @param list<array<string, mixed>> $detections */
    private function prepareVideoObservationSet(ProcessingJob $job, MediaAsset $asset, array $detections, mixed $now): string
    {
        $mediaIds = [$asset->media_asset_id];
        if ($asset->checksum_sha256) {
            $mediaIds = DB::table('media_assets')->where('file_type', 'video')
                ->where('checksum_sha256', $asset->checksum_sha256)->pluck('media_asset_id')->push($asset->media_asset_id)->all();
        }
        $prior = DB::table('tree_observations')->where('mission_id', $job->mission_id)
            ->whereIn('source_media_id', $mediaIds)->whereNull('deleted_at')->lockForUpdate()
            ->get(['tree_observation_id', 'source_media_id', 'bounding_box', 'validation_status', 'verified_at']);

        $expected = array_column(array_column($detections, 'video_tracking'), 'identity_key');
        $tracked = [];
        $replaceable = [];
        $legacyUnreviewed = [];
        $reviewed = false;
        $duplicate = false;
        foreach ($prior as $row) {
            $box = json_decode($row->bounding_box ?? '{}', true);
            $identity = $box['video_tracking']['identity_key'] ?? null;
            $isReviewed = $row->validation_status !== 'unvalidated' || $row->verified_at !== null;
            $reviewed = $reviewed || $isReviewed;
            if (is_string($identity)) {
                $tracked[] = $identity;
                $duplicate = $duplicate || $row->source_media_id !== $asset->media_asset_id;
            } elseif (! $isReviewed) {
                $legacyUnreviewed[] = $row->tree_observation_id;
            }
            if (! $isReviewed) {
                $replaceable[] = $row->tree_observation_id;
            }
        }
        sort($expected);
        sort($tracked);

        if ($duplicate || $expected === $tracked && count($prior) === count($tracked) || $reviewed) {
            $this->supersedeObservations($legacyUnreviewed, $job, $now);

            return match (true) {
                $duplicate => 'duplicate_source',
                $expected === $tracked && count($prior) === count($tracked) => 'reused',
                default => 'reviewed_set_retained',
            };
        }

        $this->supersedeObservations($replaceable, $job, $now);

        return 'replaced';
    }

    /**
     * @param  list<array<string, mixed>>  $detections
     */
    private function persistAssetObservations(
        ProcessingJob $job,
        MediaAsset $asset,
        ?string $runId,
        array $detections,
        float $confThreshold,
        mixed $now,
        bool $trackedVideo,
    ): ?int {
        $mission = $job->mission;
        $siteId = $mission?->site_id;
        if (! $mission || ! $siteId) {
            return 0;
        }

        // Older uploads can contain duplicate asset rows. Keep one active observation set per source image.
        if (! $trackedVideo && $asset->file_type === 'image' && $asset->checksum_sha256 !== null
            && DB::table('tree_observations as observation')
                ->join('media_assets as source', 'source.media_asset_id', '=', 'observation.source_media_id')
                ->where('observation.mission_id', $job->mission_id)
                ->where('source.file_type', 'image')
                ->where('source.checksum_sha256', $asset->checksum_sha256)
                ->where('observation.source_media_id', '<>', $asset->media_asset_id)
                ->whereNull('observation.deleted_at')
                ->exists()) {
            return null;
        }

        $baseLng = 123.154055;
        $baseLat = 9.074296;

        if (! $trackedVideo && DB::getDriverName() === 'pgsql') {
            $geo = DB::table('media_assets')
                ->where('media_asset_id', $asset->media_asset_id)
                ->whereNotNull('capture_location')
                ->selectRaw('ST_X(capture_location) AS lng, ST_Y(capture_location) AS lat')
                ->first();

            if (! $geo || $geo->lng === null || $geo->lat === null) {
                $geo = DB::table('survey_sites')
                    ->where('site_id', $siteId)
                    ->whereNotNull('center_point')
                    ->selectRaw('ST_X(center_point) AS lng, ST_Y(center_point) AS lat')
                    ->first();
            }

            if ($geo && $geo->lng !== null && $geo->lat !== null) {
                $baseLng = (float) $geo->lng;
                $baseLat = (float) $geo->lat;
            }
        } elseif (! $trackedVideo && $asset->capture_location) {
            $decodedGeo = is_string($asset->capture_location)
                ? json_decode($asset->capture_location, true)
                : (is_array($asset->capture_location) ? $asset->capture_location : null);
            if (is_array($decodedGeo) && isset($decodedGeo['coordinates'][0], $decodedGeo['coordinates'][1])) {
                $baseLng = (float) $decodedGeo['coordinates'][0];
                $baseLat = (float) $decodedGeo['coordinates'][1];
            }
        }

        // IP-004 & AI-002: Replace/version prior unvalidated AI observations for this image without duplicating or overwriting manually verified records.
        if (! $trackedVideo) {
            $priorUnvalidatedIds = DB::table('tree_observations')
                ->where('source_media_id', $asset->media_asset_id)
                ->where('validation_status', 'unvalidated')
                ->whereNull('deleted_at')
                ->pluck('tree_observation_id')->all();
            $this->supersedeObservations($priorUnvalidatedIds, $job, $now);
        }

        $effectiveDetections = $trackedVideo ? $detections : array_slice($detections, 0, 60);
        // AI-001 & AI-005: If inference detected 0 objects, store 0 observations (never fabricate a placeholder row).
        $missionPrefix = strtoupper(substr(str_replace('-', '', $job->mission_id), 0, 6));
        $existingSeqBase = DB::table('tree_observations')->where('mission_id', $job->mission_id)->count();

        $observations = [];
        $speciesResults = [];
        $confidenceFlags = [];
        $flaggedCount = 0;

        foreach ($effectiveDetections as $index => $det) {
            $seq = $existingSeqBase + $index + 1;
            $code = sprintf('TREE-%s-%04d', $missionPrefix, $seq);
            $obsId = (string) Str::uuid();

            $jitterLng = $baseLng + ((($index + 1) % 10 - 5) * 0.00005);
            $jitterLat = $baseLat + ((floor(($index + 1) / 10) - 2) * 0.00005);

            $loc = null;
            if (! $trackedVideo) {
                $loc = DB::getDriverName() === 'pgsql'
                    ? DB::raw("ST_SetSRID(ST_MakePoint({$jitterLng}, {$jitterLat}), 4326)")
                    : json_encode(['type' => 'Point', 'coordinates' => [$jitterLng, $jitterLat]], JSON_THROW_ON_ERROR);
            }

            $bbox = $this->encodeBoundingBoxPayload($det);
            $conf = (float) $det['confidence'];
            $aiCategory = (string) ($det['category'] ?? 'Mangrove Canopy');
            $isNonMangrove = (bool) ($det['is_non_mangrove'] ?? false);

            // IP-005 & IP-005a strict rule: confidence < CONF_THRESHOLD => requires manual verification; >= CONF_THRESHOLD passes.
            $requiresManual = $conf < $confThreshold || $isNonMangrove;
            if ($requiresManual) {
                $flaggedCount++;
            }

            $speciesId = $this->resolveSpeciesId($aiCategory, $isNonMangrove, $now, $trackedVideo);

            $observations[] = [
                'tree_observation_id' => $obsId,
                'mission_id' => $job->mission_id,
                'flight_session_id' => $job->flight_session_id ?: $asset->flight_session_id,
                'model_run_id' => $runId,
                'source_media_id' => $asset->media_asset_id,
                'tree_code' => $code,
                'tree_location' => $loc,
                'bounding_box' => $bbox,
                'detection_confidence' => $conf,
                'ai_category' => $aiCategory,
                'ai_confidence' => (float) ($det['category_confidence'] ?? $conf),
                'requires_manual_verification' => $requiresManual,
                'final_species_id' => $trackedVideo ? null : $speciesId,
                'final_height_meters' => null,
                'final_estimated_age_years' => null,
                'validation_status' => 'unvalidated',
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if ($speciesId !== null && $runId !== null) {
                $speciesResults[] = [
                    'classification_result_id' => (string) Str::uuid(),
                    'tree_observation_id' => $obsId,
                    'model_run_id' => $runId,
                    'predicted_species_id' => $speciesId,
                    'confidence_score' => (float) ($det['category_confidence'] ?? $conf),
                    'rank_no' => 1,
                    'classification_basis' => json_encode([
                        'architecture' => 'YOLO26 Instance Segmentation',
                        'ai_category' => $aiCategory,
                        'requires_manual_verification' => $requiresManual,
                    ], JSON_THROW_ON_ERROR),
                    'is_final' => ! $trackedVideo,
                    'created_at' => $now,
                ];
            }

            if ($requiresManual) {
                $severity = match (true) {
                    $conf < 0.40 => 'critical',
                    $conf < $confThreshold * 0.85 => 'high',
                    default => 'medium',
                };
                $confidenceFlags[] = [
                    'confidence_flag_id' => (string) Str::uuid(),
                    'mission_id' => $job->mission_id,
                    'result_id' => $obsId,
                    'result_type' => 'detection',
                    'status' => 'open',
                    'severity' => $severity,
                    'reason' => $isNonMangrove
                        ? "Non-mangrove prediction ({$aiCategory}) — Requires manual verification or false-positive rejection."
                        : sprintf('Requires manual verification (confidence %.2f%% < %.2f%% threshold).', $conf * 100, $confThreshold * 100),
                    'created_by' => $job->created_by,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($observations, 100) as $batch) {
            DB::table('tree_observations')->insert($batch);
        }
        foreach (array_chunk($speciesResults, 100) as $batch) {
            DB::table('species_classification_results')->insert($batch);
        }
        foreach (array_chunk($confidenceFlags, 100) as $batch) {
            DB::table('confidence_flags')->insert($batch);
        }

        return $flaggedCount;
    }

    private function supersedeObservations(array $ids, ProcessingJob $job, mixed $now): void
    {
        foreach (array_chunk($ids, 500) as $batch) {
            DB::table('tree_observations')->whereIn('tree_observation_id', $batch)
                ->update(['deleted_at' => $now, 'updated_at' => $now]);
            DB::table('confidence_flags')->where('result_type', 'detection')->whereIn('result_id', $batch)
                ->whereIn('status', ['open', 'in_review'])->update([
                    'status' => 'dismissed',
                    'resolution_notes' => 'Superseded by reprocessing run '.$job->processing_job_id,
                    'updated_at' => $now,
                ]);
        }
    }

    /** @param array<string, mixed> $det */
    private function encodeBoundingBoxPayload(array $det): ?string
    {
        $rawBox = $det['bbox'] ?? null;
        if (! is_array($rawBox)) {
            return null;
        }

        if (array_is_list($rawBox) && count($rawBox) >= 4) {
            $x1 = (float) $rawBox[0];
            $y1 = (float) $rawBox[1];
            $x2 = (float) $rawBox[2];
            $y2 = (float) $rawBox[3];
        } else {
            $x1 = isset($rawBox['x1']) ? (float) $rawBox['x1'] : (isset($rawBox['x']) ? (float) $rawBox['x'] : null);
            $y1 = isset($rawBox['y1']) ? (float) $rawBox['y1'] : (isset($rawBox['y']) ? (float) $rawBox['y'] : null);
            $x2 = isset($rawBox['x2']) ? (float) $rawBox['x2'] : ($x1 !== null && isset($rawBox['width']) ? $x1 + (float) $rawBox['width'] : null);
            $y2 = isset($rawBox['y2']) ? (float) $rawBox['y2'] : ($y1 !== null && isset($rawBox['height']) ? $y1 + (float) $rawBox['height'] : null);
        }

        $boxPayload = array_filter([
            'x1' => $x1,
            'y1' => $y1,
            'x2' => $x2,
            'y2' => $y2,
            'x' => $x1,
            'y' => $y1,
            'width' => ($x1 !== null && $x2 !== null) ? round($x2 - $x1, 2) : null,
            'height' => ($y1 !== null && $y2 !== null) ? round($y2 - $y1, 2) : null,
            'bbox_normalized' => $det['bbox_normalized'] ?? null,
            'frame_number' => $det['frame_number'] ?? null,
            'timestamp_seconds' => $det['timestamp_seconds'] ?? null,
            'source_frames' => $det['source_frames'] ?? null,
            'frame_width' => $det['frame_width'] ?? null,
            'frame_height' => $det['frame_height'] ?? null,
            'segmentation_polygon' => $det['segmentation_polygon'] ?? null,
            'video_tracking' => $det['video_tracking'] ?? null,
        ], static fn (mixed $value): bool => $value !== null);

        return $boxPayload !== [] ? json_encode($boxPayload, JSON_THROW_ON_ERROR) : null;
    }

    private function resolveSpeciesId(string $category, bool $isNonMangrove, mixed $now, bool $trackedVideo): ?string
    {
        $clean = trim($category);
        if ($clean === '' || $isNonMangrove || strcasecmp($clean, 'Mangrove Canopy') === 0 || strcasecmp($clean, 'Mangrove crown') === 0) {
            return null;
        }

        $label = Str::lower($clean);
        if ($trackedVideo && $label === 'unknown') {
            return null;
        }

        $labels = DB::table('mangrove_species')->whereRaw('LOWER(scientific_name) = ?', [$label]);
        $isGenus = in_array($label, \App\Services\Species\ModelSpeciesLabels::GENERA, true);
        $existing = (clone $labels)->value('species_id');
        if ($existing === null && $isGenus) {
            $existing = DB::table('mangrove_species')->whereRaw('LOWER(scientific_name) = ?', [$label.' spp.'])->value('species_id');
        }
        if ($existing === null && ! $trackedVideo && ! $isGenus) {
            $existing = DB::table('mangrove_species')->whereRaw('LOWER(common_name) = ?', [$label])
                ->orWhereRaw('LOWER(scientific_name) LIKE ?', [$label.' %'])->value('species_id');
        }

        if (is_string($existing) && $existing !== '') {
            return $existing;
        }
        if ($trackedVideo) {
            return null;
        }

        $newId = (string) Str::uuid();
        DB::table('mangrove_species')->insert([
            'species_id' => $newId,
            'scientific_name' => Str::limit($clean, 150, ''),
            'common_name' => Str::limit($clean, 150, ''),
            'description' => 'Auto-registered dynamically from YOLO26 Instance Segmentation model classes.',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $newId;
    }

    private function resolveAiService(): ?AiService
    {
        return AiService::query()
            ->where('enabled', true)
            ->where('health_status', 'healthy')
            ->first()
            ?: AiService::query()->where('enabled', true)->first();
    }

    private function resolveApiKey(?AiService $service): string
    {
        if ($service instanceof AiService) {
            try {
                $rawKey = DB::getDriverName() === 'pgsql'
                    ? DB::scalar('SELECT app.ai_service_encrypted_key(?)', [$service->ai_service_id])
                    : DB::table('ai_services')->where('ai_service_id', $service->ai_service_id)->value('encrypted_api_key');

                if (is_string($rawKey) && trim($rawKey) !== '') {
                    return Crypt::decryptString($rawKey);
                }
            } catch (Throwable) {
                // fall back to default key
            }
        }

        return (string) config('mangroscan.ai_services.default_key', '');
    }

    private function copyAnnotatedArtifact(?string $relativeArtifactPath, string $baseUrl, string $apiKey): ?string
    {
        if (! is_string($relativeArtifactPath)
            || ! preg_match('#^/outputs/(?:images|videos)/[A-Za-z0-9_-]+\.(?:jpg|jpeg|png|mp4)$#D', $relativeArtifactPath)) {
            return null;
        }

        $destKey = 'annotated/'.basename($relativeArtifactPath);
        $local = base_path('../MangroScan AI Module'.$relativeArtifactPath);
        $stream = null;
        try {
            if (is_file($local)) {
                $stream = fopen($local, 'rb');
            } else {
                $response = Http::connectTimeout(5)->timeout(120)
                    ->withoutRedirecting()->withOptions(['stream' => true, 'read_timeout' => 15])
                    ->withHeader('X-API-Key', $apiKey)->get(rtrim($baseUrl, '/').$relativeArtifactPath);
                if ($response->successful()) {
                    $stream = $response->toPsrResponse()->getBody()->detach();
                }
            }

            if (is_resource($stream) && Storage::disk('public')->put($destKey, $stream)) {
                return '/storage/'.$destKey;
            }
        } catch (Throwable $exception) {
            Log::warning('Could not copy AI annotated artifact', ['error' => $exception->getMessage()]);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return null;
    }

    public static function dispatchBackground(string $jobId): void
    {
        $php = PHP_BINARY;
        $artisan = base_path('artisan');

        if (str_starts_with(strtoupper(PHP_OS), 'WIN')) {
            $cmd = sprintf('cmd /c start /B "" "%s" "%s" processing:process "%s"', $php, $artisan, $jobId);
            pclose(popen($cmd, 'r'));
        } else {
            $cmd = sprintf('%s %s processing:process %s > /dev/null 2>&1 &', escapeshellarg($php), escapeshellarg($artisan), escapeshellarg($jobId));
            exec($cmd);
        }
    }
}
