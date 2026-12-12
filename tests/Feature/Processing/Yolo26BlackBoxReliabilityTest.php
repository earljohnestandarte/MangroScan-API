<?php

namespace Tests\Feature\Processing;

use App\Models\User;
use App\Models\MangroveSpecies;
use App\Services\Processing\ProcessingJobExecutionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class Yolo26BlackBoxReliabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_ip004_ip004a_ip005_detection_mask_storage_confidence_bounds_and_threshold_flagging(): void
    {
        Storage::fake('local');
        $graph = $this->createGraph();
        $reference = MangroveSpecies::create(['scientific_name' => 'Rhizophora apiculata']);
        $genus = MangroveSpecies::create(['scientific_name' => 'Avicennia spp.']);
        MangroveSpecies::firstOrCreate(['scientific_name' => 'Avicennia marina']);
        Storage::disk('local')->put($graph['storage_key'], 'fake-jpeg-bytes');

        // Default CONF_THRESHOLD is 0.65:
        // det #1 = 0.88 (>= 0.65 -> NOT flagged)
        // det #2 = 0.65 (== CONF_THRESHOLD -> strictly NOT flagged)
        // det #3 = 0.64 (< 0.65 -> flagged for manual verification)
        Http::fake([
            '*/api/v1/analyze/image*' => Http::response([
                'status' => 'ok',
                'processing_time_ms' => 42.5,
                'trees_detected' => 3,
                'model_architecture' => 'yolo26s-seg.yaml',
                'model_task' => 'segment',
                'detections' => [
                    [
                        'bbox' => ['x1' => 10, 'y1' => 20, 'x2' => 110, 'y2' => 140],
                        'bbox_normalized' => ['x1' => 0.01, 'y1' => 0.02, 'x2' => 0.11, 'y2' => 0.14],
                        'segmentation_polygon' => [[10, 20], [110, 20], [110, 140], [10, 140]],
                        'confidence' => 0.88,
                        'class_name' => 'Rhizophora',
                        'class_id' => 5,
                        'requires_manual_verification' => false,
                    ],
                    [
                        'bbox' => ['x1' => 150, 'y1' => 20, 'x2' => 240, 'y2' => 130],
                        'segmentation_polygon' => [[150, 20], [240, 20], [240, 130], [150, 130]],
                        'confidence' => 0.65,
                        'class_name' => 'Avicennia',
                        'class_id' => 0,
                        'requires_manual_verification' => false,
                    ],
                    [
                        'bbox' => ['x1' => 300, 'y1' => 40, 'x2' => 410, 'y2' => 150],
                        'segmentation_polygon' => [[300, 40], [410, 40], [410, 150], [300, 150]],
                        'confidence' => 0.64,
                        'class_name' => 'Ceriops',
                        'class_id' => 2,
                        'requires_manual_verification' => true,
                    ],
                ],
                'annotated_url' => null,
            ], 200),
        ]);

        $queued = $this->postJson('/api/v1/processing-jobs', [
            'mission_id' => $graph['mission_id'],
            'flight_session_id' => $graph['flight_id'],
            'job_type' => 'full_pipeline',
            'media_ids' => [$graph['media_id']],
            'parameters' => [],
        ], [
            'Authorization' => 'Bearer '.$graph['token'],
            'Idempotency-Key' => 'ip004-key-1',
        ])->assertAccepted();

        $jobId = (string) $queued->json('data.processing_job_id');
        app(ProcessingJobExecutionService::class)->execute($jobId);

        $this->assertDatabaseHas('processing_jobs', [
            'processing_job_id' => $jobId,
            'job_status' => 'completed',
        ]);

        $observations = DB::table('tree_observations')
            ->where('mission_id', $graph['mission_id'])
            ->orderByDesc('detection_confidence')
            ->get();

        $this->assertCount(3, $observations);
        $this->assertNotSame($reference->species_id, $observations[0]->final_species_id);
        $this->assertDatabaseHas('mangrove_species', ['species_id' => $observations[0]->final_species_id, 'scientific_name' => 'Rhizophora']);
        $this->assertSame($genus->species_id, $observations[1]->final_species_id);
        foreach ($observations as $obs) {
            $this->assertGreaterThanOrEqual(0.0, (float) $obs->detection_confidence);
            $this->assertLessThanOrEqual(1.0, (float) $obs->detection_confidence);
            $bbox = json_decode((string) $obs->bounding_box, true, flags: JSON_THROW_ON_ERROR);
            $this->assertArrayHasKey('x1', $bbox);
            $this->assertCount(4, $bbox['segmentation_polygon']);
        }

        // Strict threshold assertions (IP-005 / IP-005a)
        $this->assertFalse((bool) $observations[0]->requires_manual_verification); // 0.88
        $this->assertFalse((bool) $observations[1]->requires_manual_verification); // 0.65 (boundary == threshold)
        $this->assertTrue((bool) $observations[2]->requires_manual_verification);  // 0.64 (< threshold)

        $this->assertDatabaseCount('confidence_flags', 1);
        $this->assertDatabaseHas('confidence_flags', [
            'result_id' => $observations[2]->tree_observation_id,
            'status' => 'open',
        ]);

        // Verify API TreeObservationResource exposes AI vs Manual audit & source fields
        $listResp = $this->withToken($graph['token'])
            ->getJson('/api/v1/tree-observations?mission_id='.$graph['mission_id'].'&include=source_media,final_species,verifier')
            ->assertOk();

        $firstItem = $listResp->json('data.0');
        $this->assertSame($graph['file_name'], $firstItem['source_image_filename']);
        $this->assertNotNull($firstItem['ai_category']);
        $this->assertArrayHasKey('segmentation_polygon', $firstItem['region_coordinates']);
    }

    public function test_existing_duplicate_image_assets_do_not_create_duplicate_detections(): void
    {
        Storage::fake('local');
        $graph = $this->createGraph(withSecondMedia: true);
        $assets = DB::table('media_assets')->where('flight_session_id', $graph['flight_id'])->get();
        $bytes = 'identical-image-fixture-bytes';
        foreach ($assets as $asset) {
            Storage::disk('local')->put($asset->storage_key, $bytes);
            DB::table('media_assets')->where('media_asset_id', $asset->media_asset_id)->update([
                'checksum_sha256' => hash('sha256', $bytes),
                'file_size_bytes' => strlen($bytes),
            ]);
        }
        Http::fake([
            '*/api/v1/analyze/image*' => Http::response([
                'status' => 'ok',
                'trees_detected' => 1,
                'detections' => [[
                    'bbox' => ['x1' => 10, 'y1' => 20, 'x2' => 110, 'y2' => 140],
                    'confidence' => 0.88,
                    'species_name' => 'Rhizophora',
                ]],
            ]),
        ]);

        $queued = $this->withToken($graph['token'])->withHeader('Idempotency-Key', 'duplicate-image-job')->postJson('/api/v1/processing-jobs', [
            'mission_id' => $graph['mission_id'],
            'flight_session_id' => $graph['flight_id'],
            'job_type' => 'detection',
            'media_ids' => $assets->pluck('media_asset_id')->all(),
        ])->assertAccepted();
        $job = $queued->json('data.processing_job_id');
        app(ProcessingJobExecutionService::class)->execute($job);

        $this->assertDatabaseHas('processing_jobs', ['processing_job_id' => $job, 'job_status' => 'completed']);
        $this->assertSame(1, DB::table('tree_observations')->where('mission_id', $graph['mission_id'])->whereNull('deleted_at')->count());
        $summary = DB::table('processing_jobs')->where('processing_job_id', $job)->value('output_summary');
        $this->assertSame(1, json_decode($summary, true, flags: JSON_THROW_ON_ERROR)['trees_detected']);
    }

    public function test_video_jobs_persist_canonical_tracks_once_and_preserve_reviewed_observations(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $graph = $this->createGraph(withSecondMedia: true);
        $media = [$graph['media_id'], $graph['second_media_id']];
        DB::table('media_assets')->whereIn('media_asset_id', $media)->update([
            'file_type' => 'video', 'mime_type' => 'video/mp4', 'checksum_sha256' => hash('sha256', 'video-fixture'),
        ]);
        Storage::disk('local')->put($graph['storage_key'], 'video-fixture');
        Storage::disk('local')->put($graph['second_storage_key'], 'video-fixture');

        $payload = $this->trackedVideoPayload(65);
        $payload['annotated_video'] = '/outputs/videos/detection-video-fixture.mp4';
        Http::fake([
            '*/api/v1/analyze/video' => function () use (&$payload) {
                return Http::response($payload);
            },
            '*/outputs/videos/detection-video-fixture.mp4' => Http::response('annotated-video-bytes', 200, ['Content-Type' => 'video/mp4']),
        ]);

        $first = $this->executeVideoJob($graph, $media, 'video-first');
        $this->assertSame(65, $first['trees_detected']);
        $this->assertSame('estimated_unique_video_local_trees', $first['tree_count_semantics']);
        $this->assertSame('/storage/annotated/detection-video-fixture.mp4', $first['video_tracking'][0]['annotated_artifact']);
        Storage::disk('public')->assertExists('annotated/detection-video-fixture.mp4');
        $this->assertSame(['replaced', 'duplicate_source'], array_column($first['video_tracking'], 'observation_persistence'));
        $active = DB::table('tree_observations')->where('mission_id', $graph['mission_id'])->whereNull('deleted_at');
        $this->assertSame(65, $active->count());
        $this->assertSame(65, (clone $active)->whereNull('tree_location')->whereNull('final_species_id')->count());
        $this->assertSame(65, DB::table('species_classification_results')->where('is_final', false)->count());

        $example = (clone $active)->orderBy('tree_code')->first();
        $box = json_decode($example->bounding_box, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame([1, 1001], $box['video_tracking']['member_track_ids']);
        $this->assertSame(1, $box['video_tracking']['track_id']);
        $this->assertSame(5, $box['frame_number']);
        $this->assertSame($first['video_tracking'][0]['media_asset_id'], $example->source_media_id);
        $this->assertNotNull($example->model_run_id);
        DB::table('tree_observations')->where('tree_observation_id', $example->tree_observation_id)
            ->update(['validation_status' => 'validated', 'verified_by' => $graph['actor_id'], 'verified_at' => now()]);

        $repeat = $this->executeVideoJob($graph, [$example->source_media_id], 'video-repeat');
        $this->assertSame('reused', $repeat['video_tracking'][0]['observation_persistence']);
        $this->assertSame(65, DB::table('tree_observations')->count());
        $payload = $this->trackedVideoPayload(1);
        $changed = $this->executeVideoJob($graph, [$example->source_media_id], 'video-changed');
        $this->assertSame('reviewed_set_retained', $changed['video_tracking'][0]['observation_persistence']);
        $this->assertSame(65, $active->count());
        $this->assertDatabaseHas('tree_observations', [
            'tree_observation_id' => $example->tree_observation_id,
            'validation_status' => 'validated',
            'model_run_id' => $example->model_run_id,
        ]);
    }

    public function test_video_jobs_reject_frame_sums_and_duplicate_track_members_then_accept_empty_tracking(): void
    {
        Storage::fake('local');
        $graph = $this->createGraph();
        $media = [$graph['media_id']];
        DB::table('media_assets')->where('media_asset_id', $graph['media_id'])
            ->update(['file_type' => 'video', 'mime_type' => 'video/mp4']);
        Storage::disk('local')->put($graph['storage_key'], 'video-fixture');

        $payload = ['trees_detected' => 60, 'per_frame_statistics' => [['tree_count' => 60]]];
        Http::fake([
            '*/api/v1/analyze/video' => Http::response([], 404),
            '*/api/v1/detection/video' => function () use (&$payload) {
                return Http::response($payload);
            },
        ]);
        $legacy = $this->executeVideoJob($graph, $media, 'video-legacy');
        $this->assertSame('failed', $legacy['status']);
        $this->assertStringContainsString('track-based result', $legacy['failure_reason']);

        $payload = $this->trackedVideoPayload(2);
        $payload['trees'][1]['member_track_ids'][] = 1001;
        $invalid = $this->executeVideoJob($graph, $media, 'video-invalid');
        $this->assertSame('failed', $invalid['status']);
        $this->assertStringContainsString('only one tree', $invalid['failure_reason']);
        $this->assertDatabaseEmpty('tree_observations');

        $payload = $this->trackedVideoPayload(0);
        $empty = $this->executeVideoJob($graph, $media, 'video-empty');
        $this->assertSame('success', $empty['status']);
        $this->assertSame(0, $empty['trees_detected']);
        $this->assertDatabaseEmpty('tree_observations');
    }

    private function trackedVideoPayload(int $count): array
    {
        $trees = [];
        for ($id = 1; $id <= $count; $id++) {
            $trees[] = [
                'track_id' => $id, 'member_track_ids' => $id === 1 ? [1, 1001] : [$id],
                'frame_number' => 5, 'timestamp_seconds' => 0.133,
                'bbox' => ['x1' => $id, 'y1' => 20, 'x2' => $id + 11, 'y2' => 38],
                'confidence' => 0.92, 'species' => ['name' => 'Avicennia marina', 'confidence' => 0.89],
                'species_evidence' => [['source' => 'detector_class', 'frame_number' => 5, 'confidence' => 0.89]],
            ];
        }

        return [
            'trees_detected' => $count, 'unique_tree_count' => $count, 'trees' => $trees,
            'frame_width' => 160, 'frame_height' => 120, 'source_frames' => 30, 'frames_processed' => 10,
            'frame_interval' => 3, 'post_nms_detection_count' => 900,
            'per_frame_statistics' => [['detections' => [['confidence' => 'diagnostic data only']]]],
            'tracking' => [
                'schema_version' => 1, 'count_semantics' => 'estimated_unique_video_local_trees',
                'algorithm' => 'botsort', 'version' => '8.4.108', 'configuration' => [],
            ],
        ];
    }

    private function executeVideoJob(array $graph, array $media, string $key): array
    {
        $job = $this->withToken($graph['token'])->withHeader('Idempotency-Key', $key)->postJson('/api/v1/processing-jobs', [
            'mission_id' => $graph['mission_id'], 'flight_session_id' => $graph['flight_id'],
            'job_type' => 'detection', 'media_ids' => $media,
        ])->assertAccepted()->json('data.processing_job_id');
        try {
            app(ProcessingJobExecutionService::class)->execute($job);
        } catch (\App\Exceptions\DownstreamServiceException $exception) {
            $this->assertDatabaseHas('processing_jobs', ['processing_job_id' => $job, 'job_status' => 'failed']);
        }

        return json_decode(DB::table('processing_jobs')->where('processing_job_id', $job)->value('output_summary'), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_ip004a_rejects_out_of_range_confidence_without_corrupting_db(): void
    {
        Storage::fake('local');
        $graph = $this->createGraph();
        Storage::disk('local')->put($graph['storage_key'], 'fake-jpeg-bytes');

        Http::fake([
            '*/api/v1/analyze/image*' => Http::response([
                'status' => 'ok',
                'processing_time_ms' => 10.0,
                'trees_detected' => 1,
                'detections' => [
                    [
                        'bbox' => ['x1' => 1, 'y1' => 2, 'x2' => 10, 'y2' => 20],
                        'confidence' => 1.42,
                        'species_name' => 'Rhizophora',
                    ],
                ],
            ], 200),
        ]);

        $queued = $this->postJson('/api/v1/processing-jobs', [
            'mission_id' => $graph['mission_id'],
            'flight_session_id' => $graph['flight_id'],
            'job_type' => 'detection',
            'media_ids' => [$graph['media_id']],
        ], [
            'Authorization' => 'Bearer '.$graph['token'],
            'Idempotency-Key' => 'ip004a-bounds',
        ])->assertAccepted();

        $jobId = (string) $queued->json('data.processing_job_id');
        try {
            app(ProcessingJobExecutionService::class)->execute($jobId);
            $this->fail('Expected out-of-range confidence to abort job cleanly.');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('confidence', strtolower($e->getMessage()));
        }

        $this->assertDatabaseHas('processing_jobs', [
            'processing_job_id' => $jobId,
            'job_status' => 'failed',
        ]);
        $this->assertDatabaseCount('tree_observations', 0);
    }

    public function test_ip004b_blocks_duplicate_active_processing_job_on_same_mission(): void
    {
        $graph = $this->createGraph();

        $this->postJson('/api/v1/processing-jobs', [
            'mission_id' => $graph['mission_id'],
            'flight_session_id' => $graph['flight_id'],
            'job_type' => 'detection',
            'media_ids' => [$graph['media_id']],
        ], [
            'Authorization' => 'Bearer '.$graph['token'],
            'Idempotency-Key' => 'ip004b-first',
        ])->assertAccepted();

        // A second distinct key on the same mission while first job is queued must return 409 CONFLICT
        $this->postJson('/api/v1/processing-jobs', [
            'mission_id' => $graph['mission_id'],
            'flight_session_id' => $graph['flight_id'],
            'job_type' => 'detection',
            'media_ids' => [$graph['media_id']],
        ], [
            'Authorization' => 'Bearer '.$graph['token'],
            'Idempotency-Key' => 'ip004b-second',
        ])->assertConflict()->assertJsonPath('error.code', 'CONFLICT');

        $this->assertDatabaseCount('processing_jobs', 1);
    }

    public function test_photogrammetry_and_stale_orphaned_jobs_do_not_deadlock_ai_reprocessing(): void
    {
        $graph = $this->createGraph();

        // A queued photogrammetry (layer build) job must not block AI vision jobs.
        DB::table('processing_jobs')->insert([
            'processing_job_id' => (string) Str::uuid(),
            'mission_id' => $graph['mission_id'],
            'flight_session_id' => null,
            'job_type' => 'photogrammetry',
            'job_status' => 'queued',
            'input_summary' => json_encode(['layer_build' => ['layer_types' => ['tree_points']]]),
            'created_by' => $graph['actor_id'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // An orphaned AI detection job stuck > 30 minutes ago must be automatically reclaimed.
        $staleJobId = (string) Str::uuid();
        DB::table('processing_jobs')->insert([
            'processing_job_id' => $staleJobId,
            'mission_id' => $graph['mission_id'],
            'flight_session_id' => $graph['flight_id'],
            'job_type' => 'detection',
            'job_status' => 'queued',
            'input_summary' => json_encode(['media_ids' => [$graph['media_id']], 'media_count' => 1]),
            'created_by' => $graph['actor_id'],
            'created_at' => now()->subHours(2),
            'updated_at' => now()->subHours(2),
        ]);

        $this->postJson('/api/v1/processing-jobs', [
            'mission_id' => $graph['mission_id'],
            'flight_session_id' => $graph['flight_id'],
            'job_type' => 'detection',
            'media_ids' => [$graph['media_id']],
        ], [
            'Authorization' => 'Bearer '.$graph['token'],
            'Idempotency-Key' => 'reclaim-stale-and-ignore-photo',
        ])->assertAccepted();

        $this->assertDatabaseHas('processing_jobs', [
            'processing_job_id' => $staleJobId,
            'job_status' => 'failed',
        ]);
    }

    public function test_ip004c_rolls_back_all_detections_on_partial_batch_failure(): void
    {
        Storage::fake('local');
        $graph = $this->createGraph(withSecondMedia: true);
        Storage::disk('local')->put($graph['storage_key'], 'fake-jpeg-1');
        Storage::disk('local')->put($graph['second_storage_key'], 'fake-jpeg-2');

        Http::fake([
            '*/api/v1/analyze/image*' => Http::sequence()
                ->push([
                    'status' => 'ok',
                    'processing_time_ms' => 15.0,
                    'trees_detected' => 1,
                    'detections' => [[
                        'bbox' => ['x1' => 5, 'y1' => 5, 'x2' => 50, 'y2' => 50],
                        'segmentation_polygon' => [[5, 5], [50, 5], [50, 50], [5, 50]],
                        'confidence' => 0.91,
                        'species_name' => 'Rhizophora',
                    ]],
                ], 200)
                ->push(['detail' => 'Inference worker crashed on second file'], 500),
        ]);

        $queued = $this->postJson('/api/v1/processing-jobs', [
            'mission_id' => $graph['mission_id'],
            'flight_session_id' => $graph['flight_id'],
            'job_type' => 'detection',
            'media_ids' => [$graph['media_id'], $graph['second_media_id']],
        ], [
            'Authorization' => 'Bearer '.$graph['token'],
            'Idempotency-Key' => 'ip004c-batch',
        ])->assertAccepted();

        $jobId = (string) $queued->json('data.processing_job_id');
        try {
            app(ProcessingJobExecutionService::class)->execute($jobId);
            $this->fail('Expected partial batch failure to throw and roll back.');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('Analysis failed. Please retry.', $e->getMessage());
        }

        $job = DB::table('processing_jobs')->where('processing_job_id', $jobId)->first();
        $this->assertNotNull($job);
        $this->assertSame('failed', $job->job_status);
        $this->assertNotNull($job->failed_at);
        $this->assertStringContainsString('Analysis failed. Please retry.', (string) $job->error_message);
        // Zero partial tree observations or classification/height/age rows committed
        $this->assertDatabaseCount('tree_observations', 0);
        $this->assertDatabaseCount('species_classification_results', 0);
    }

    public function test_ip006_to_ip006c_failure_retry_history_limit_and_data_integrity(): void
    {
        $graph = $this->createGraph();
        // Set retry limit to 2 for deterministic test verification
        DB::table('system_settings')->updateOrInsert(
            ['setting_key' => 'processing_retry_limit'],
            [
                'setting_group' => 'processing',
                'setting_value' => '2',
                'updated_at' => now(),
            ],
        );

        $failedJobId = (string) Str::uuid();
        DB::table('media_assets')->where('media_asset_id', $graph['media_id'])->update(['processing_status' => 'failed']);
        DB::table('processing_jobs')->insert([
            'processing_job_id' => $failedJobId,
            'mission_id' => $graph['mission_id'],
            'flight_session_id' => $graph['flight_id'],
            'job_type' => 'detection',
            'job_status' => 'failed',
            'attempt_number' => 1,
            'input_summary' => json_encode(['media_ids' => [$graph['media_id']], 'media_count' => 1]),
            'error_message' => 'Analysis failed. Please retry.',
            'failed_at' => now(),
            'created_by' => $graph['actor_id'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('model_runs')->insert([
            'model_run_id' => (string) Str::uuid(),
            'processing_job_id' => $failedJobId,
            'model_version_id' => $graph['version_id'],
            'run_type' => 'tree_detection',
            'input_media_id' => $graph['media_id'],
            'parameters' => json_encode([]),
            'run_status' => 'failed',
            'created_at' => now(),
        ]);

        // Retry #1 -> Attempt #2 succeeds in queuing and preserves original failed job
        $retry1 = $this->withToken($graph['token'])
            ->withHeader('Idempotency-Key', 'retry-attempt-2')
            ->postJson('/api/v1/processing-jobs/'.$failedJobId.'/retry', ['reason' => 'Worker recovered'])
            ->assertAccepted();

        $retry1Id = (string) $retry1->json('data.processing_job_id');
        $this->assertSame(2, (int) DB::table('processing_jobs')->where('processing_job_id', $retry1Id)->value('attempt_number'));
        $this->assertDatabaseHas('processing_jobs', ['processing_job_id' => $failedJobId, 'job_status' => 'failed']);

        // Retry #2 (second allowed retry) -> attempt #3
        DB::table('processing_jobs')->where('processing_job_id', $retry1Id)->update(['job_status' => 'failed', 'failed_at' => now()]);
        DB::table('media_assets')->where('media_asset_id', $graph['media_id'])->update(['processing_status' => 'failed']);

        $retry2 = $this->withToken($graph['token'])
            ->withHeader('Idempotency-Key', 'retry-attempt-3')
            ->postJson('/api/v1/processing-jobs/'.$retry1Id.'/retry', ['reason' => 'Second retry'])
            ->assertAccepted();
        $retry2Id = (string) $retry2->json('data.processing_job_id');
        $this->assertSame(3, (int) DB::table('processing_jobs')->where('processing_job_id', $retry2Id)->value('attempt_number'));

        // Retry #3 exceeds retry_limit = 2 -> rejected with 409 CONFLICT
        DB::table('processing_jobs')->where('processing_job_id', $retry2Id)->update(['job_status' => 'failed', 'failed_at' => now()]);
        DB::table('media_assets')->where('media_asset_id', $graph['media_id'])->update(['processing_status' => 'failed']);

        $blocked = $this->withToken($graph['token'])
            ->withHeader('Idempotency-Key', 'retry-attempt-4-blocked')
            ->postJson('/api/v1/processing-jobs/'.$retry2Id.'/retry', ['reason' => 'Exceeds limit'])
            ->assertConflict()
            ->assertJsonPath('error.code', 'CONFLICT');
        $this->assertStringContainsString('Maximum retry limit (2) reached', (string) $blocked->json('error.message'));
    }

    public function test_ai001_ai002_ai003_ai005_unreadable_empty_reprocessing_and_manual_rejection_exclusion(): void
    {
        Storage::fake('local');
        $graph = $this->createGraph();
        Storage::disk('local')->put($graph['storage_key'], 'image-bytes');

        // Register full HTTP sequence for AI-001 -> AI-005 -> AI-003 -> AI-002 reprocessing
        $ai002DetectionsPayload = [
            'status' => 'ok',
            'processing_time_ms' => 25.0,
            'trees_detected' => 2,
            'detections' => [
                [
                    'bbox' => ['x1' => 10, 'y1' => 10, 'x2' => 100, 'y2' => 100],
                    'segmentation_polygon' => [[10, 10], [100, 10], [100, 100], [10, 100]],
                    'confidence' => 0.90,
                    'species_name' => 'Rhizophora',
                ],
                [
                    'bbox' => ['x1' => 120, 'y1' => 120, 'x2' => 220, 'y2' => 220],
                    'segmentation_polygon' => [[120, 120], [220, 120], [220, 220], [120, 220]],
                    'confidence' => 0.55,
                    'species_name' => 'Avicennia',
                ],
            ],
        ];
        Http::fake([
            '*/api/v1/analyze/image*' => Http::sequence()
                ->push(['detail' => 'Analysis cannot be performed on this image. Brightness too low.'], 422)
                ->push(['status' => 'ok', 'processing_time_ms' => 11.2, 'trees_detected' => 0, 'detections' => []], 200)
                ->push($ai002DetectionsPayload, 200)
                ->push($ai002DetectionsPayload, 200),
        ]);

        // AI-001: Unreadable / corrupted / featureless 422 response -> zero fabricated records
        $job1Id = (string) $this->postJson('/api/v1/processing-jobs', [
            'mission_id' => $graph['mission_id'],
            'flight_session_id' => $graph['flight_id'],
            'job_type' => 'detection',
            'media_ids' => [$graph['media_id']],
        ], [
            'Authorization' => 'Bearer '.$graph['token'],
            'Idempotency-Key' => 'ai001-key',
        ])->assertAccepted()->json('data.processing_job_id');

        try {
            app(ProcessingJobExecutionService::class)->execute($job1Id);
            $this->fail('Expected 422 unsuitable media to fail job cleanly.');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('Analysis cannot be performed on this image.', $e->getMessage());
        }
        $this->assertDatabaseHas('processing_jobs', ['processing_job_id' => $job1Id, 'job_status' => 'failed']);
        $this->assertStringContainsString(
            'Analysis cannot be performed on this image.',
            (string) DB::table('processing_jobs')->where('processing_job_id', $job1Id)->value('error_message'),
        );
        $this->assertDatabaseCount('tree_observations', 0);

        // AI-005: Valid image with 0 trees -> Completed cleanly, zero fabricated records
        $job2Id = (string) $this->postJson('/api/v1/processing-jobs', [
            'mission_id' => $graph['mission_id'],
            'flight_session_id' => $graph['flight_id'],
            'job_type' => 'detection',
            'media_ids' => [$graph['media_id']],
        ], [
            'Authorization' => 'Bearer '.$graph['token'],
            'Idempotency-Key' => 'ai005-key',
        ])->assertAccepted()->json('data.processing_job_id');

        app(ProcessingJobExecutionService::class)->execute($job2Id);
        $this->assertDatabaseHas('processing_jobs', ['processing_job_id' => $job2Id, 'job_status' => 'completed']);
        $this->assertDatabaseCount('tree_observations', 0);

        // AI-002 + AI-003: Run inference -> 2 detections; reject 1 manually (requires rejection_reason);
        // keep audit trail; verify excluded from active report totals & CSV; then reprocess preserves validated/rejected record!
        $job3Id = (string) $this->postJson('/api/v1/processing-jobs', [
            'mission_id' => $graph['mission_id'],
            'flight_session_id' => $graph['flight_id'],
            'job_type' => 'detection',
            'media_ids' => [$graph['media_id']],
        ], [
            'Authorization' => 'Bearer '.$graph['token'],
            'Idempotency-Key' => 'ai002-key',
        ])->assertAccepted()->json('data.processing_job_id');

        app(ProcessingJobExecutionService::class)->execute($job3Id);
        $this->assertDatabaseCount('tree_observations', 2);

        $lowConfObs = DB::table('tree_observations')->where('requires_manual_verification', true)->first();
        $this->assertNotNull($lowConfObs);

        // Create validation session and reject the low-confidence detection without reason -> 422
        $sessionId = (string) Str::uuid();
        DB::table('validation_sessions')->insert([
            'validation_session_id' => $sessionId,
            'mission_id' => $graph['mission_id'],
            'site_id' => $graph['site_id'],
            'validated_by' => $graph['actor_id'],
            'validation_date' => now()->toDateString(),
            'method' => 'expert_review',
            'status' => 'open',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withToken($graph['token'])
            ->postJson('/api/v1/validation-sessions/'.$sessionId.'/decisions', [
                'tree_observation_id' => $lowConfObs->tree_observation_id,
                'decision' => 'false_positive',
            ])->assertUnprocessable();

        // Reject WITH rejection_reason -> 201, stores ai_category + verified_by + rejection_reason
        $this->withToken($graph['token'])
            ->postJson('/api/v1/validation-sessions/'.$sessionId.'/decisions', [
                'tree_observation_id' => $lowConfObs->tree_observation_id,
                'decision' => 'false_positive',
                'rejection_reason' => 'Shadow artifact on water surface',
            ])->assertCreated();

        $this->assertDatabaseHas('tree_observations', [
            'tree_observation_id' => $lowConfObs->tree_observation_id,
            'validation_status' => 'rejected',
            'verified_by' => $graph['actor_id'],
            'rejection_reason' => 'Shadow artifact on water surface',
        ]);

        // Create report & verify rejected detection is excluded from active totals & CSV while audit preview lists it in rejected_detections
        $reportId = (string) Str::uuid();
        DB::table('reports')->insert([
            'report_id' => $reportId,
            'mission_id' => $graph['mission_id'],
            'site_id' => $graph['site_id'],
            'report_title' => 'AI-003 Reliability Audit Report',
            'report_type' => 'monitoring_summary',
            'report_status' => 'draft',
            'formats' => json_encode(['csv', 'pdf']),
            'generated_by' => $graph['actor_id'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $previewResp = $this->withToken($graph['token'])
            ->getJson('/api/v1/reports/'.$reportId.'/preview')
            ->assertOk();

        $this->assertSame(1, $previewResp->json('data.totals.total_detections'));
        $this->assertSame(1, $previewResp->json('data.totals.rejected_count'));
        $this->assertCount(1, $previewResp->json('data.detections'));
        $this->assertCount(1, $previewResp->json('data.rejected_detections'));

        $csvResp = $this->withToken($graph['token'])
            ->get('/api/v1/reports/'.$reportId.'/export-csv?include_comparison=1')
            ->assertOk();
        $csvContent = (string) $csvResp->getContent();
        $this->assertStringContainsString('"AI Category","AI Confidence","Verified Category","Verified By","Verified Date","Rejection Reason"', $csvContent);
        $this->assertStringNotContainsString('Shadow artifact on water surface', $csvContent);

        // AI-002 Reprocess same asset on completed mission -> replaces unvalidated row while preserving manually rejected audit record
        $job4Id = (string) $this->postJson('/api/v1/processing-jobs', [
            'mission_id' => $graph['mission_id'],
            'flight_session_id' => $graph['flight_id'],
            'job_type' => 'detection',
            'media_ids' => [$graph['media_id']],
        ], [
            'Authorization' => 'Bearer '.$graph['token'],
            'Idempotency-Key' => 'ai002-reprocess-key',
        ])->assertAccepted()->json('data.processing_job_id');

        app(ProcessingJobExecutionService::class)->execute($job4Id);
        $this->assertDatabaseHas('tree_observations', [
            'tree_observation_id' => $lowConfObs->tree_observation_id,
            'validation_status' => 'rejected',
            'rejection_reason' => 'Shadow artifact on water surface',
        ]);
    }

    /** @return array<string, string> */
    private function createGraph(bool $withSecondMedia = false): array
    {
        $org = (string) Str::uuid();
        $actor = (string) Str::uuid();
        $site = (string) Str::uuid();
        $mission = (string) Str::uuid();
        $drone = (string) Str::uuid();
        $flight = (string) Str::uuid();
        $media = (string) Str::uuid();
        $secondMedia = (string) Str::uuid();
        $service = (string) Str::uuid();
        $model = (string) Str::uuid();
        $version = (string) Str::uuid();
        $role = (string) Str::uuid();

        DB::table('organizations')->insert([
            'organization_id' => $org,
            'organization_name' => 'YOLO26 QA Org',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('users')->insert([
            'user_id' => $actor,
            'organization_id' => $org,
            'first_name' => 'QA',
            'last_name' => 'Specialist',
            'email' => 'qa-yolo26@example.test',
            'password' => Hash::make('password'),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('roles')->insert([
            'role_id' => $role,
            'organization_id' => $org,
            'role_name' => 'QA Full Role',
            'role_code' => 'qa_full_role',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        foreach ([
            'processing_jobs.create',
            'processing_jobs.manage',
            'results.read',
            'validation.decide',
            'reports.read',
            'reports.create',
            'reports.generate',
            'results.export',
            'exports.download',
            'settings.manage',
        ] as $permCode) {
            $permId = DB::table('permissions')->where('permission_code', $permCode)->value('permission_id');
            if (! $permId) {
                $permId = (string) Str::uuid();
                DB::table('permissions')->insert([
                    'permission_id' => $permId,
                    'permission_code' => $permCode,
                    'permission_name' => $permCode,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $role,
                'permission_id' => $permId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        DB::table('user_roles')->insert([
            'user_id' => $actor,
            'role_id' => $role,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('mangrove_species')->insertOrIgnore([
            ['species_id' => (string) Str::uuid(), 'scientific_name' => 'Rhizophora mucronata', 'common_name' => 'Rhizophora', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['species_id' => (string) Str::uuid(), 'scientific_name' => 'Avicennia marina', 'common_name' => 'Avicennia', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['species_id' => (string) Str::uuid(), 'scientific_name' => 'Ceriops tagal', 'common_name' => 'Ceriops', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('survey_sites')->insert([
            'site_id' => $site,
            'organization_id' => $org,
            'site_name' => 'YOLO26 Site',
            'site_code' => 'Y26-SITE',
            'province' => 'Negros Oriental',
            'city_municipality' => 'Bais City',
            'environment_type' => 'estuarine',
            'status' => 'active',
            'created_by' => $actor,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('survey_missions')->insert([
            'mission_id' => $mission,
            'site_id' => $site,
            'mission_code' => 'Y26-MSN',
            'mission_title' => 'YOLO26 Reliability Mission',
            'mission_objective' => 'Verify AI pipeline contracts.',
            'mission_status' => 'completed',
            'created_by' => $actor,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('drones')->insert([
            'drone_id' => $drone,
            'organization_id' => $org,
            'drone_name' => 'Mavic 3E',
            'model' => 'DJI Mavic 3E',
            'serial_number' => 'Y26-DRONE',
            'status' => 'available',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('flight_sessions')->insert([
            'flight_session_id' => $flight,
            'mission_id' => $mission,
            'drone_id' => $drone,
            'pilot_user_id' => $actor,
            'flight_code' => 'Y26-FLT',
            'flight_status' => 'completed',
            'quality_status' => 'acceptable',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $storageKey = 'uploads/'.$media.'.jpg';
        $fileName = 'bais-canopy-01.jpg';
        DB::table('media_assets')->insert([
            'media_asset_id' => $media,
            'flight_session_id' => $flight,
            'uploaded_by_user_id' => $actor,
            'file_name' => $fileName,
            'file_type' => 'image',
            'mime_type' => 'image/jpeg',
            'file_size_bytes' => 2048,
            'storage_key' => $storageKey,
            'quality_status' => 'acceptable',
            'processing_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $secondStorageKey = 'uploads/'.$secondMedia.'.jpg';
        if ($withSecondMedia) {
            DB::table('media_assets')->insert([
                'media_asset_id' => $secondMedia,
                'flight_session_id' => $flight,
                'uploaded_by_user_id' => $actor,
                'file_name' => 'bais-canopy-02.jpg',
                'file_type' => 'image',
                'mime_type' => 'image/jpeg',
                'file_size_bytes' => 2048,
                'storage_key' => $secondStorageKey,
                'quality_status' => 'acceptable',
                'processing_status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('ai_services')->insert([
            'ai_service_id' => $service,
            'service_name' => 'YOLO26 Inference',
            'base_url' => 'http://127.0.0.1:8001',
            'encrypted_api_key' => Crypt::encryptString('secret'),
            'environment' => 'testing',
            'enabled' => true,
            'health_status' => 'healthy',
            'created_by' => $actor,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('ai_models')->insert([
            [
                'model_id' => $model,
                'ai_service_id' => $service,
                'external_model_key' => 'yolo26_mangrove_seg',
                'model_name' => 'YOLO26 Mangrove Segmentation',
                'model_type' => 'tree_detector',
                'created_by' => $actor,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'model_id' => $classifierModel = (string) Str::uuid(),
                'ai_service_id' => $service,
                'external_model_key' => 'yolo26_mangrove_cls',
                'model_name' => 'YOLO26 Species Classifier',
                'model_type' => 'species_classifier',
                'created_by' => $actor,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        DB::table('ai_model_versions')->insert([
            [
                'model_version_id' => $version,
                'model_id' => $model,
                'version_label' => 'yolo26s-seg-v1',
                'model_file_path' => 'models/yolo26_mangrove_seg.pt',
                'is_deployed' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'model_version_id' => (string) Str::uuid(),
                'model_id' => $classifierModel,
                'version_label' => 'yolo26s-seg-v1',
                'model_file_path' => 'models/yolo26_mangrove_seg.pt',
                'is_deployed' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        return [
            'actor_id' => $actor,
            'site_id' => $site,
            'mission_id' => $mission,
            'flight_id' => $flight,
            'media_id' => $media,
            'file_name' => $fileName,
            'storage_key' => $storageKey,
            'second_media_id' => $secondMedia,
            'second_storage_key' => $secondStorageKey,
            'service_id' => $service,
            'version_id' => $version,
            'token' => User::query()->findOrFail($actor)->createToken('qa-yolo26')->plainTextToken,
        ];
    }
}
