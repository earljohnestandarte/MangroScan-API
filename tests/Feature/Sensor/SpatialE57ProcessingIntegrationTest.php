<?php

namespace Tests\Feature\Sensor;

use App\Contracts\Media\PrivateObjectInspector;
use App\Exceptions\DownstreamServiceException;
use App\Jobs\ExecuteSpatialProcessingJob;
use App\Models\ProcessingJob;
use App\Models\SensorDataset;
use App\Models\User;
use App\Services\Spatial\SpatialProcessingOrchestrator;
use App\Services\Spatial\SpatialServiceClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class SpatialE57ProcessingIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private string $demoSha = '2c0fd31efecd43adde72dc4d62b7f85e681e8c826bdb44680a7c03d2f2935fff';

    protected function setUp(): void
    {
        parent::setUp();
        config(['mangroscan.spatial.api_key' => 'test-spatial-key']);
    }

    public function test_spatial_client_fails_closed_without_an_internal_api_key(): void
    {
        config(['mangroscan.spatial.api_key' => '']);

        $this->expectException(DownstreamServiceException::class);
        $this->expectExceptionMessage('SPATIAL_SERVICE_API_KEY is not configured.');

        app(SpatialServiceClient::class)->status('sd-test');
    }

    public function test_e57_upload_completion_auto_enqueues_spatial_job_without_exposing_storage_key(): void
    {
        config(['queue.default' => 'database']);
        Queue::fake();
        Storage::fake('local');

        $ctx = $this->graph();
        $e57Bytes = "ASTM-E57\x01\x00demo-e57-stream";
        Storage::disk('local')->put($ctx['storage_key'], $e57Bytes);
        $sha = hash('sha256', $e57Bytes);

        $this->app->bind(PrivateObjectInspector::class, fn () => new class($e57Bytes, $sha) implements PrivateObjectInspector
        {
            public function __construct(private string $bytes, private string $sha) {}

            public function inspect(string $disk, string $storageKey): array
            {
                return ['size' => strlen($this->bytes), 'checksum_sha256' => $this->sha];
            }
        });

        $response = $this->withToken($ctx['token'])
            ->withHeader('Idempotency-Key', 'e57-complete-1')
            ->postJson('/api/v1/sensor-datasets/uploads/'.$ctx['upload'].'/complete', [
                'checksum_sha256' => $sha,
            ])
            ->assertCreated();

        $datasetId = $response->json('data.sensor_dataset_id');
        $this->assertStringNotContainsString('storage_key', $response->getContent());

        Queue::assertPushed(ExecuteSpatialProcessingJob::class, function (ExecuteSpatialProcessingJob $job) use ($datasetId): bool {
            return $job->sensorDatasetId === $datasetId;
        });

        $this->assertDatabaseHas('sensor_datasets', [
            'sensor_dataset_id' => $datasetId,
            'file_name' => 'site_001.e57',
            'file_format' => 'E57',
            'checksum_sha256' => $sha,
            'file_size_bytes' => strlen($e57Bytes),
            'processing_status' => 'queued',
            'spatial_dataset_id' => 'sd-'.$datasetId,
        ]);

        // Unready dataset blocks viewer proxy endpoints with 409
        $this->withToken($ctx['token'])
            ->getJson("/api/v1/sensor-datasets/{$datasetId}/spatial/analysis")
            ->assertConflict();
    }

    public function test_spatial_orchestrator_persists_demo_results_and_serves_authenticated_viewer(): void
    {
        Storage::fake('local');
        $ctx = $this->graph();
        $datasetId = (string) Str::uuid();
        $spatialId = 'sd-'.$datasetId;
        $storageKey = "missions/{$ctx['mission']}/flights/{$ctx['flight']}/sensor-datasets/{$datasetId}.e57";
        Storage::disk('local')->put($storageKey, 'ASTM-E57-DEMO-PAYLOAD');

        DB::table('sensor_datasets')->insert([
            'sensor_dataset_id' => $datasetId,
            'flight_session_id' => $ctx['flight'],
            'sensor_id' => $ctx['sensor'],
            'dataset_type' => 'lidar_point_cloud',
            'file_name' => 'point_cloud.e57',
            'storage_key' => $storageKey,
            'file_format' => 'E57',
            'checksum_sha256' => $this->demoSha,
            'file_size_bytes' => 375249920,
            'spatial_reference' => 'LOCAL-E57',
            'metadata' => json_encode(['storage_disk' => 'local']),
            'quality_status' => 'pending',
            'processing_status' => 'uploaded',
            'processing_stage' => 'uploaded',
            'progress_percent' => 5,
            'spatial_dataset_id' => $spatialId,
            'created_at' => now('UTC')->toIso8601String(),
            'updated_at' => now('UTC')->toIso8601String(),
        ]);

        $demoAnalysis = [
            'schema_version' => '1.0.0',
            'dataset_id' => $spatialId,
            'profile' => [
                'available' => true,
                'matched' => true,
                'profile_id' => 'realsee_site_001_v3',
                'profile_name' => 'Realsee Site 001 Predefined Terrestrial LiDAR Simulation Profile',
                'segmentation_method' => 'predefined_simulation_profile',
            ],
            'provenance_disclosures' => [
                'segmentation_type' => 'Predefined simulation profile',
            ],
            'dataset_analysis' => [
                'scan_count' => 14,
                'recorded_point_count' => 5673634,
                'valid_finite_point_count' => 5673634,
                'renderable_point_count' => 472803,
                'sampling_stride' => 12,
                'scene_count' => 14,
                'active_tree_count' => 1,
                'dimensions_m' => ['width_x_m' => 53.712, 'depth_y_m' => 42.971, 'height_z_m' => 18.977],
            ],
            'trees' => [
                [
                    'tree_id' => 'tree-894fff014da0',
                    'lifecycle_status' => 'active',
                    'point_count' => 6551,
                    'measured_bounds_m' => [[-1.0, -1.0, -0.5], [1.0, 1.0, 5.2]],
                    'species' => ['scientific_name' => 'Avicennia spp.', 'identification_status' => 'provisional'],
                    'measurements' => [
                        'height' => ['status' => 'lower_bound', 'value_m' => 5.682],
                        'trunk_diameter' => ['status' => 'experimental', 'value_m' => 0.414],
                    ],
                    'presentation_age' => ['status' => 'illustrative_unverified', 'value_years' => 44],
                    'age' => ['status' => 'unavailable', 'measurement_inputs' => new \stdClass],
                ],
            ],
        ];

        Http::fake([
            '*/api/v1/spatial/datasets/upload' => Http::response(['dataset_id' => $spatialId, 'status' => 'queued'], 202),
            "*/api/v1/spatial/datasets/{$spatialId}/status" => Http::response([
                'dataset_id' => $spatialId,
                'status' => 'ready',
                'stage' => 'ready',
                'progress_percent' => 100,
                'profile_matched' => true,
                'profile_id' => 'realsee_site_001_v3',
            ], 200),
            "*/api/v1/spatial/datasets/{$spatialId}/analysis" => Http::response($demoAnalysis + [
                'source' => ['path' => '/private/source.e57', 'preserved_path' => '/private/preserved.e57', 'size_bytes' => 375249920],
            ], 200),
            "*/api/v1/spatial/datasets/{$spatialId}/manifest" => Http::response(['dataset' => [
                'pipeline_version' => '2026.12.10.1',
                'source' => ['path' => '/private/source.e57', 'preserved_path' => '/private/preserved.e57'],
            ]], 200),
            "*/outputs/spatial/{$spatialId}/point-cloud-preview.ply" => Http::response("ply\nformat binary_little_endian 1.0\n", 200),
        ]);

        config(['mangroscan.spatial.poll_interval_ms' => 1]);
        $dataset = SensorDataset::query()->findOrFail($datasetId);
        $actor = User::query()->findOrFail($ctx['actor']);

        $orchestrator = app(SpatialProcessingOrchestrator::class);
        $queued = $orchestrator->enqueue($dataset, $actor);
        $duplicateWhileActive = $orchestrator->enqueue($dataset->refresh(), $actor, force: true);
        $this->assertSame(
            $queued['processing_job']->processing_job_id,
            $duplicateWhileActive['processing_job']->processing_job_id,
        );
        $orchestrator->syncStatusFields($datasetId, ['status' => 'ready', 'stage' => 'ready', 'progress_percent' => 100]);
        $this->withToken($ctx['token'])->getJson("/api/v1/sensor-datasets/{$datasetId}/spatial/status")
            ->assertOk()
            ->assertJsonPath('data.processing_status', 'generating_analysis')
            ->assertJsonPath('data.progress_percent', 95);
        $this->withToken($ctx['token'])->getJson("/api/v1/sensor-datasets/{$datasetId}/spatial/analysis")
            ->assertConflict();
        Http::assertNothingSent();
        $orchestrator->execute($datasetId, $queued['processing_job']->processing_job_id);

        $this->assertDatabaseHas('sensor_datasets', [
            'sensor_dataset_id' => $datasetId,
            'processing_status' => 'ready',
            'progress_percent' => 100,
            'processing_profile' => 'realsee_site_001_v3',
        ]);
        $this->assertDatabaseHas('processing_jobs', [
            'processing_job_id' => $queued['processing_job']->processing_job_id,
            'job_type' => 'photogrammetry',
            'job_status' => 'completed',
        ]);
        $this->assertDatabaseHas('photogrammetry_products', [
            'mission_id' => $ctx['mission'],
            'product_type' => 'point_cloud',
        ]);
        $this->assertDatabaseHas('geospatial_layers', [
            'mission_id' => $ctx['mission'],
            'layer_type' => 'tree_points',
        ]);
        $this->assertDatabaseHas('tree_observations', [
            'mission_id' => $ctx['mission'],
            'source_dataset_id' => $datasetId,
            'tree_location' => null,
            'final_species_id' => null,
            'final_height_meters' => null,
            'final_estimated_age_years' => null,
        ]);
        $this->assertDatabaseHas('canopy_height_estimations', [
            'source_dataset_id' => $datasetId,
            'height_meters' => 5.68,
            'is_final' => false,
        ]);
        $observation = DB::table('tree_observations')->where('source_dataset_id', $datasetId)->first();
        $estimation = DB::table('canopy_height_estimations')->where('source_dataset_id', $datasetId)->first();
        $demoAnalysis['trees'][0]['measurements']['height']['value_m'] = 4.56;
        $orchestrator->persistSpatialResults($dataset->refresh(), $queued['processing_job'], $demoAnalysis, []);
        $this->assertDatabaseHas('canopy_height_estimations', [
            'height_estimation_id' => $estimation->height_estimation_id,
            'tree_observation_id' => $observation->tree_observation_id,
            'height_meters' => 4.56,
        ]);

        DB::table('tree_observations')->where('tree_observation_id', $observation->tree_observation_id)
            ->update(['validation_status' => 'corrected', 'final_height_meters' => 6.25]);
        $orchestrator->persistSpatialResults($dataset->refresh(), $queued['processing_job'], $demoAnalysis, []);
        $this->assertDatabaseHas('tree_observations', [
            'tree_observation_id' => $observation->tree_observation_id,
            'validation_status' => 'corrected',
            'final_height_meters' => 6.25,
        ]);
        $this->assertSame(1, DB::table('tree_observations')->where('source_dataset_id', $datasetId)->count());
        $this->assertSame(1, DB::table('canopy_height_estimations')->where('source_dataset_id', $datasetId)->count());
        $this->assertDatabaseHas('geospatial_layers', [
            'storage_key' => "spatial/datasets/{$spatialId}/analysis/analysis-manifest.json",
            'is_visible_default' => false,
        ]);

        // Authorized user reads analysis & asset proxy
        $analysisResponse = $this->withToken($ctx['token'])
            ->getJson("/api/v1/sensor-datasets/{$datasetId}/spatial/analysis")
            ->assertOk()
            ->assertJsonPath('data.dataset_analysis.scan_count', 14)
            ->assertJsonPath('data.profile.profile_id', 'realsee_site_001_v3')
            ->assertJsonPath('data.source.size_bytes', 375249920)
            ->assertJsonMissingPath('data.source.path')
            ->assertJsonMissingPath('data.source.preserved_path');
        $document = json_decode($analysisResponse->getContent(), flags: JSON_THROW_ON_ERROR);
        $this->assertInstanceOf(\stdClass::class, $document->data->trees[0]->age->measurement_inputs);

        $this->withToken($ctx['token'])->getJson("/api/v1/sensor-datasets/{$datasetId}/spatial/manifest")
            ->assertOk()
            ->assertJsonMissingPath('data.dataset.source.path')
            ->assertJsonMissingPath('data.dataset.source.preserved_path');

        $this->withToken($ctx['token'])
            ->get("/api/v1/sensor-datasets/{$datasetId}/spatial/assets/point-cloud-preview.ply")
            ->assertOk();

        // Scenario E: Foreign org user is isolated (404) & unauthenticated rejected (401)
        $this->app['auth']->forgetGuards();
        $this->withHeaders(['Authorization' => ''])->getJson("/api/v1/sensor-datasets/{$datasetId}/spatial/analysis")->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($ctx['foreign_token'])
            ->getJson("/api/v1/sensor-datasets/{$datasetId}/spatial/analysis")
            ->assertNotFound();
        $this->withToken($ctx['foreign_token'])
            ->get("/api/v1/sensor-datasets/{$datasetId}/spatial/assets/point-cloud-preview.ply")
            ->assertNotFound();

        // Scenario B: Duplicate trigger without force returns existing ready job idempotently
        $second = $orchestrator->enqueue($dataset->refresh(), $actor, force: false);
        $this->assertSame($queued['processing_job']->processing_job_id, $second['processing_job']->processing_job_id);
        $this->assertSame(1, ProcessingJob::query()->where('mission_id', $ctx['mission'])->count());
    }

    public function test_unsupported_e57_creates_no_fabricated_trees_and_failure_can_retry(): void
    {
        Storage::fake('local');
        $ctx = $this->graph('unsup-');
        $datasetId = (string) Str::uuid();
        $spatialId = 'sd-'.$datasetId;
        $storageKey = "missions/{$ctx['mission']}/flights/{$ctx['flight']}/sensor-datasets/{$datasetId}.e57";
        Storage::disk('local')->put($storageKey, 'ASTM-E57-UNSUPPORTED');

        DB::table('sensor_datasets')->insert([
            'sensor_dataset_id' => $datasetId,
            'flight_session_id' => $ctx['flight'],
            'sensor_id' => $ctx['sensor'],
            'dataset_type' => 'lidar_point_cloud',
            'file_name' => 'other_scan.e57',
            'storage_key' => $storageKey,
            'file_format' => 'E57',
            'checksum_sha256' => str_repeat('9', 64),
            'file_size_bytes' => 1024,
            'spatial_reference' => 'LOCAL-E57',
            'metadata' => json_encode(['storage_disk' => 'local']),
            'quality_status' => 'pending',
            'processing_status' => 'uploaded',
            'processing_stage' => 'uploaded',
            'progress_percent' => 5,
            'spatial_dataset_id' => $spatialId,
            'created_at' => now('UTC')->toIso8601String(),
            'updated_at' => now('UTC')->toIso8601String(),
        ]);

        // Scenario D: First run fails on spatial service, then Retry finishes unsupported generic E57 with 0 trees
        $phase = 'fail';
        Http::fake(function (Request $request) use (&$phase, $spatialId) {
            $url = $request->url();
            if ($phase === 'unavailable') {
                throw new ConnectionException('Simulated spatial service connection failure');
            }
            if ($phase === 'fail') {
                if (str_contains($url, '/datasets/upload')) {
                    return Http::response(['dataset_id' => $spatialId, 'status' => 'queued'], 202);
                }

                return Http::response([
                    'dataset_id' => $spatialId,
                    'status' => 'failed',
                    'stage' => 'failed',
                    'error' => 'Simulated E57 corruption failure',
                ], 200);
            }

            if (str_contains($url, '/datasets/upload')) {
                return Http::response(['detail' => 'Dataset is already ingested'], 409);
            }
            if (str_contains($url, '/process')) {
                return Http::response(['dataset_id' => $spatialId, 'status' => 'queued'], 202);
            }
            if (str_contains($url, '/status')) {
                return Http::response([
                    'dataset_id' => $spatialId,
                    'status' => 'ready',
                    'stage' => 'ready',
                    'progress_percent' => 100,
                    'profile_matched' => false,
                ], 200);
            }
            if (str_contains($url, '/analysis')) {
                return Http::response([
                    'schema_version' => '1.0.0',
                    'dataset_id' => $spatialId,
                    'profile' => ['available' => false, 'matched' => false, 'profile_id' => null, 'reason' => 'Unsupported checksum'],
                    'dataset_analysis' => ['scan_count' => 2, 'recorded_point_count' => 2000, 'renderable_point_count' => 2000, 'scene_count' => 0, 'active_tree_count' => 0],
                    'trees' => [],
                ], 200);
            }

            return Http::response(['dataset' => ['pipeline_version' => '2026.12.10.1']], 200);
        });

        config(['mangroscan.spatial.poll_interval_ms' => 1]);
        $dataset = SensorDataset::query()->findOrFail($datasetId);
        $actor = User::query()->findOrFail($ctx['actor']);
        $orchestrator = app(SpatialProcessingOrchestrator::class);
        $job1 = $orchestrator->enqueue($dataset, $actor);
        $orchestrator->execute($datasetId, $job1['processing_job']->processing_job_id);

        $this->assertDatabaseHas('sensor_datasets', [
            'sensor_dataset_id' => $datasetId,
            'processing_status' => 'failed',
            'processing_error' => 'Simulated E57 corruption failure',
        ]);
        $this->assertDatabaseHas('processing_jobs', [
            'processing_job_id' => $job1['processing_job']->processing_job_id,
            'job_status' => 'failed',
        ]);

        $phase = 'unavailable';
        $outageJob = $orchestrator->enqueue($dataset->refresh(), $actor, force: true)['processing_job'];
        $orchestrator->execute($datasetId, $outageJob->processing_job_id);
        $this->assertDatabaseHas('processing_jobs', [
            'processing_job_id' => $outageJob->processing_job_id,
            'job_status' => 'failed',
        ]);
        $this->assertDatabaseHas('sensor_datasets', [
            'sensor_dataset_id' => $datasetId,
            'processing_status' => 'failed',
            'progress_percent' => 0,
        ]);

        // Scenario C + D Retry: Retry finishes unsupported generic E57 with 0 trees
        $phase = 'succeed';
        Queue::fake();
        $retryResp = $this->withToken($ctx['token'])
            ->postJson("/api/v1/sensor-datasets/{$datasetId}/spatial/process", ['force' => true])
            ->assertAccepted();
        $retryJobId = $retryResp->json('meta.processing_job_id');
        $this->assertNotSame($job1['processing_job']->processing_job_id, $retryJobId);
        $this->assertNotSame($outageJob->processing_job_id, $retryJobId);

        $orchestrator->execute($datasetId, $retryJobId);
        $this->assertDatabaseHas('sensor_datasets', [
            'sensor_dataset_id' => $datasetId,
            'processing_status' => 'ready',
            'processing_profile' => 'unsupported',
        ]);
        $this->assertSame(0, DB::table('tree_observations')->where('source_dataset_id', $datasetId)->count());
    }

    public function test_chunked_range_put_assembles_sensor_dataset(): void
    {
        Storage::fake('local');
        $g = $this->graph('chunk-');
        $payload = 'ASTM-E57-CHUNKED-PAYLOAD!';
        $total = strlen($payload);
        $signedUrl = URL::temporarySignedRoute(
            'storage.local.upload',
            now()->addMinutes(15),
            ['path' => $g['storage_key'], 'upload' => 1],
            absolute: false,
        );

        $this->call('PUT', $signedUrl, [], [], [], [
            'HTTP_CONTENT_RANGE' => 'bytes 10-'.($total - 1)."/{$total}",
        ], substr($payload, 10))->assertConflict();

        $this->call('PUT', $signedUrl, [], [], [], [
            'HTTP_CONTENT_RANGE' => 'bytes 0-9/'.($total + 1),
        ], substr($payload, 0, 10))->assertBadRequest();

        $this->call('PUT', $signedUrl, [], [], [], [
            'HTTP_CONTENT_RANGE' => "bytes 0-9/{$total}",
        ], substr($payload, 0, 10))->assertNoContent();

        $this->call('PUT', $signedUrl, [], [], [], [
            'HTTP_CONTENT_RANGE' => 'bytes 10-'.($total - 1)."/{$total}",
        ], substr($payload, 10, 2))->assertBadRequest();

        $this->assertFalse(Storage::disk('local')->exists($g['storage_key']));

        $this->call('PUT', $signedUrl, [], [], [], [
            'HTTP_CONTENT_RANGE' => 'bytes 10-'.($total - 1)."/{$total}",
        ], substr($payload, 10))->assertNoContent();

        $this->assertTrue(Storage::disk('local')->exists($g['storage_key']));
        $this->assertSame($payload, Storage::disk('local')->get($g['storage_key']));
    }

    /** @return array<string, string> */
    private function graph(string $prefix = ''): array
    {
        $org = (string) Str::uuid();
        $foreignOrg = (string) Str::uuid();
        $actor = (string) Str::uuid();
        $foreignActor = (string) Str::uuid();

        DB::table('organizations')->insert([
            ['organization_id' => $org, 'organization_name' => $prefix.'Spatial Org', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $foreignOrg, 'organization_name' => $prefix.'Foreign Spatial Org', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('users')->insert([
            ['user_id' => $actor, 'organization_id' => $org, 'first_name' => 'Spatial', 'last_name' => 'User', 'email' => $prefix.'spatial@example.test', 'password' => Hash::make('password'), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $foreignActor, 'organization_id' => $foreignOrg, 'first_name' => 'Foreign', 'last_name' => 'User', 'email' => $prefix.'foreign@example.test', 'password' => Hash::make('password'), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $role = (string) Str::uuid();
        DB::table('roles')->insert(['role_id' => $role, 'organization_id' => $org, 'role_name' => $prefix.'Researcher', 'role_code' => $prefix.'researcher', 'created_at' => now(), 'updated_at' => now()]);
        $foreignRole = (string) Str::uuid();
        DB::table('roles')->insert(['role_id' => $foreignRole, 'organization_id' => $foreignOrg, 'role_name' => $prefix.'Foreign', 'role_code' => $prefix.'foreign', 'created_at' => now(), 'updated_at' => now()]);

        foreach (['media.read', 'media.upload', 'results.read'] as $code) {
            $permId = DB::table('permissions')->where('permission_code', $code)->value('permission_id') ?? (string) Str::uuid();
            DB::table('permissions')->insertOrIgnore(['permission_id' => $permId, 'permission_code' => $code, 'permission_name' => $code, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permId, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('role_permissions')->insertOrIgnore(['role_id' => $foreignRole, 'permission_id' => $permId, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('user_roles')->insert([
            ['user_id' => $actor, 'role_id' => $role, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $foreignActor, 'role_id' => $foreignRole, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $site = (string) Str::uuid();
        $mission = (string) Str::uuid();
        $drone = (string) Str::uuid();
        $flight = (string) Str::uuid();
        $sensor = (string) Str::uuid();
        DB::table('survey_sites')->insert(['site_id' => $site, 'organization_id' => $org, 'site_name' => $prefix.'Site', 'site_code' => $prefix.'SITE', 'province' => 'Negros Oriental', 'city_municipality' => 'Dumaguete City', 'environment_type' => 'estuarine', 'status' => 'active', 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('survey_missions')->insert(['mission_id' => $mission, 'site_id' => $site, 'mission_code' => $prefix.'MSN', 'mission_title' => $prefix.'Mission', 'mission_objective' => 'E57 survey', 'mission_status' => 'completed', 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('drones')->insert(['drone_id' => $drone, 'organization_id' => $org, 'drone_name' => $prefix.'Drone', 'model' => 'Realsee', 'serial_number' => $prefix.'SN-01', 'status' => 'available', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('flight_sessions')->insert(['flight_session_id' => $flight, 'mission_id' => $mission, 'drone_id' => $drone, 'pilot_user_id' => $actor, 'flight_code' => $prefix.'FLT', 'flight_status' => 'completed', 'quality_status' => 'acceptable', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('drone_sensors')->insert(['sensor_id' => $sensor, 'drone_id' => $drone, 'sensor_name' => 'Galois LiDAR', 'sensor_type' => 'lidar', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);

        $upload = (string) Str::uuid();
        $storageKey = "sensor-complete/{$upload}.e57";
        DB::table('upload_sessions')->insert([
            'upload_id' => $upload,
            'upload_kind' => 'sensor_dataset',
            'flight_session_id' => $flight,
            'sensor_id' => $sensor,
            'initiated_by_user_id' => $actor,
            'idempotency_key' => $prefix.'init-e57',
            'request_fingerprint' => str_repeat('a', 64),
            'storage_disk' => 'local',
            'storage_key' => $storageKey,
            'file_name' => 'site_001.e57',
            'dataset_type' => 'lidar_point_cloud',
            'file_format' => 'E57',
            'file_size_bytes' => 25,
            'spatial_reference' => 'LOCAL-E57',
            'metadata' => json_encode([]),
            'upload_status' => 'initiated',
            'expires_at' => now('UTC')->addHour()->toIso8601String(),
            'created_at' => now('UTC')->toIso8601String(),
            'updated_at' => now('UTC')->toIso8601String(),
        ]);

        return [
            'org' => $org,
            'actor' => $actor,
            'token' => User::query()->findOrFail($actor)->createToken('spatial-test')->plainTextToken,
            'foreign_token' => User::query()->findOrFail($foreignActor)->createToken('foreign-test')->plainTextToken,
            'site' => $site,
            'mission' => $mission,
            'flight' => $flight,
            'sensor' => $sensor,
            'upload' => $upload,
            'storage_key' => $storageKey,
        ];
    }
}
