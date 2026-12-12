<?php

namespace App\Services\Spatial;

use App\Exceptions\DownstreamServiceException;
use App\Exceptions\WorkflowConflictException;
use App\Jobs\ExecuteSpatialProcessingJob;
use App\Models\FlightSession;
use App\Models\ProcessingJob;
use App\Models\SensorDataset;
use App\Models\SurveyMission;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Dashboard\DashboardReadModelRefresher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class SpatialProcessingOrchestrator
{
    public const ACTIVE_STATUSES = [
        'queued',
        'validating',
        'extracting_scans',
        'generating_panoramas',
        'processing_point_cloud',
        'applying_segmentation',
        'calculating_measurements',
        'generating_analysis',
    ];

    public function __construct(
        private readonly SpatialServiceClient $client,
        private readonly AuditLogger $auditLogger,
        private readonly DashboardReadModelRefresher $readModelRefresher,
    ) {}

    /** @return array{dataset: SensorDataset, processing_job: ProcessingJob} */
    public function enqueue(
        SensorDataset $dataset,
        User $actor,
        bool $force = false,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?string $requestId = null,
    ): array {
        if (! $dataset->isE57()) {
            throw new WorkflowConflictException(
                'Spatial intelligence processing currently supports .e57 LiDAR archives.',
                ['file_format' => $dataset->file_format],
            );
        }

        $result = DB::transaction(function () use ($dataset, $actor, $force, $ipAddress, $userAgent, $requestId): array {
            $locked = SensorDataset::query()->with('flight.mission.site')->lockForUpdate()->findOrFail($dataset->sensor_dataset_id);
            $flight = $locked->flight;
            if (! $flight instanceof FlightSession) {
                throw new RuntimeException('Sensor dataset lacks an associated flight session.');
            }

            if (in_array($locked->processing_status, self::ACTIVE_STATUSES, true) && $locked->active_processing_job_id) {
                $existingJob = ProcessingJob::query()->find($locked->active_processing_job_id);
                if ($existingJob instanceof ProcessingJob) {
                    return ['dataset' => $locked, 'processing_job' => $existingJob, 'dispatch' => false];
                }
            }

            if ($locked->processing_status === 'ready' && ! $force && $locked->active_processing_job_id) {
                $existingJob = ProcessingJob::query()->find($locked->active_processing_job_id);
                if ($existingJob instanceof ProcessingJob) {
                    return ['dataset' => $locked, 'processing_job' => $existingJob, 'dispatch' => false];
                }
            }

            $spatialId = $locked->spatial_dataset_id ?: 'sd-'.$locked->sensor_dataset_id;
            $previousJobId = $locked->active_processing_job_id;
            $attempt = $previousJobId ? ((int) DB::table('processing_jobs')->where('processing_job_id', $previousJobId)->value('attempt_number')) + 1 : 1;

            $jobId = (string) Str::uuid();
            $now = now('UTC')->toIso8601String();

            DB::table('processing_jobs')->insert([
                'processing_job_id' => $jobId,
                'mission_id' => $flight->mission_id,
                'flight_session_id' => $flight->flight_session_id,
                'job_type' => 'photogrammetry',
                'job_status' => 'queued',
                'input_summary' => json_encode([
                    'sensor_dataset_id' => $locked->sensor_dataset_id,
                    'spatial_dataset_id' => $spatialId,
                    'file_name' => $locked->file_name,
                    'checksum_sha256' => $locked->checksum_sha256,
                    'file_size_bytes' => $locked->file_size_bytes,
                ], JSON_THROW_ON_ERROR),
                'retry_of_job_id' => $force ? $previousJobId : null,
                'retry_reason' => $force ? 'Operator requested spatial processing retry/reprocess' : null,
                'attempt_number' => $attempt,
                'created_by' => $actor->user_id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('sensor_datasets')->where('sensor_dataset_id', $locked->sensor_dataset_id)->update([
                'spatial_dataset_id' => $spatialId,
                'active_processing_job_id' => $jobId,
                'processing_status' => 'queued',
                'processing_stage' => 'queued',
                'progress_percent' => 10,
                'processing_error' => null,
                'updated_at' => $now,
            ]);

            $this->auditLogger->record(
                action: 'sensor_dataset.spatial.enqueue',
                tableName: 'sensor_datasets',
                recordId: $locked->sensor_dataset_id,
                userId: $actor->user_id,
                oldValues: null,
                newValues: [
                    'sensor_dataset_id' => $locked->sensor_dataset_id,
                    'processing_job_id' => $jobId,
                    'spatial_dataset_id' => $spatialId,
                    'force' => $force,
                ],
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                requestId: $requestId,
            );

            $locked->refresh();
            $job = ProcessingJob::query()->findOrFail($jobId);

            return [
                'dataset' => $locked,
                'processing_job' => $job,
                'dispatch' => true,
            ];
        });

        if ($result['dispatch']) {
            if (config('queue.default') !== 'sync') {
                ExecuteSpatialProcessingJob::dispatch(
                    $result['dataset']->sensor_dataset_id,
                    $result['processing_job']->processing_job_id,
                );
            } elseif (! app()->runningUnitTests()) {
                self::dispatchBackground(
                    $result['dataset']->sensor_dataset_id,
                    $result['processing_job']->processing_job_id,
                );
            }
        }

        return ['dataset' => $result['dataset'], 'processing_job' => $result['processing_job']];
    }

    public function execute(string $sensorDatasetId, string $processingJobId): void
    {
        $dataset = SensorDataset::query()->with('flight.mission.site')->find($sensorDatasetId);
        $job = ProcessingJob::query()->find($processingJobId);
        if (! $dataset instanceof SensorDataset || ! $job instanceof ProcessingJob) {
            return;
        }

        if ($job->job_status === 'completed') {
            return;
        }

        $spatialId = $dataset->spatial_dataset_id ?: 'sd-'.$dataset->sensor_dataset_id;

        DB::transaction(function () use ($dataset, $job, $spatialId): void {
            $now = now('UTC')->toIso8601String();
            DB::table('processing_jobs')->where('processing_job_id', $job->processing_job_id)->update([
                'job_status' => 'running',
                'started_at' => $job->started_at ?? $now,
                'error_message' => null,
                'failed_at' => null,
                'updated_at' => $now,
            ]);
            DB::table('sensor_datasets')->where('sensor_dataset_id', $dataset->sensor_dataset_id)->update([
                'spatial_dataset_id' => $spatialId,
                'processing_status' => 'validating',
                'processing_stage' => 'validating',
                'progress_percent' => 15,
                'processing_error' => null,
                'updated_at' => $now,
            ]);
        });

        try {
            $disk = (string) ($dataset->metadata['storage_disk'] ?? config('mangroscan.media.disk', 'local'));
            $filePath = Storage::disk($disk)->path($dataset->storage_key);
            if (! is_file($filePath)) {
                throw new DownstreamServiceException("Uploaded E57 file was not found in private storage: {$dataset->storage_key}", 500, 'FILE_NOT_FOUND');
            }

            $maxPoints = (int) config('mangroscan.spatial.max_visualization_points', 750_000);
            $uploadResponse = $this->client->uploadDataset(
                spatialDatasetId: $spatialId,
                filePath: $filePath,
                fileName: $dataset->file_name,
                expectedSha256: $dataset->checksum_sha256,
                maxPoints: $maxPoints,
                autoProcess: true,
            );

            // If dataset already existed on spatial service (HTTP 409), explicitly trigger processing/reprocess cleanly.
            if (($uploadResponse['status'] ?? null) === 'ready' || array_key_exists('detail', $uploadResponse)) {
                $this->client->processDataset($spatialId, force: true, expectedSha256: $dataset->checksum_sha256, maxPoints: $maxPoints);
            }

            $deadline = microtime(true) + max(60, (int) config('mangroscan.spatial.timeout_seconds', 1800));
            $pollMs = max(250, (int) config('mangroscan.spatial.poll_interval_ms', 1500));
            $status = null;

            while (microtime(true) < $deadline) {
                $status = $this->client->status($spatialId);
                $state = (string) ($status['status'] ?? 'validating');
                $this->syncStatusFields($dataset->sensor_dataset_id, $status);

                if (in_array($state, ['ready', 'completed', 'failed'], true)) {
                    break;
                }

                usleep($pollMs * 1000);
            }

            if ($status === null) {
                throw new DownstreamServiceException('Spatial processing did not return a status response.', 504, 'SPATIAL_TIMEOUT');
            }

            $finalState = (string) ($status['status'] ?? '');
            if ($finalState === 'failed') {
                throw new DownstreamServiceException(
                    (string) ($status['error'] ?? 'Spatial engine failed to process E57 dataset.'),
                    422,
                    'SPATIAL_PROCESSING_FAILED',
                );
            }
            if (! in_array($finalState, ['ready', 'completed'], true)) {
                throw new DownstreamServiceException('Spatial processing exceeded configured execution timeout.', 504, 'SPATIAL_TIMEOUT');
            }

            $analysis = $this->client->analysis($spatialId);
            $manifest = $this->client->manifest($spatialId);

            $this->persistSpatialResults($dataset->refresh(), $job->refresh(), $analysis, $manifest);
        } catch (Throwable $exception) {
            Log::error("Spatial processing failed for sensor dataset {$sensorDatasetId}: {$exception->getMessage()}", [
                'sensor_dataset_id' => $sensorDatasetId,
                'processing_job_id' => $processingJobId,
                'exception' => $exception,
            ]);
            $now = now('UTC')->toIso8601String();
            DB::transaction(function () use ($dataset, $job, $exception, $now): void {
                DB::table('processing_jobs')->where('processing_job_id', $job->processing_job_id)->update([
                    'job_status' => 'failed',
                    'error_message' => Str::limit($exception->getMessage(), 2000),
                    'failed_at' => $now,
                    'completed_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table('sensor_datasets')->where('sensor_dataset_id', $dataset->sensor_dataset_id)->update([
                    'processing_status' => 'failed',
                    'processing_stage' => 'failed',
                    'progress_percent' => 0,
                    'processing_error' => Str::limit($exception->getMessage(), 2000),
                    'updated_at' => $now,
                ]);
            });
        }
    }

    /** @param array<string, mixed> $status */
    public function syncStatusFields(string $sensorDatasetId, array $status): void
    {
        $state = (string) ($status['status'] ?? 'uploaded');
        if ($state === 'completed') {
            $state = 'ready';
        }
        if ($state === 'ready') {
            // Only the results transaction may publish a ready dataset and a completed job.
            $state = 'generating_analysis';
            $status['stage'] = $state;
            $status['progress_percent'] = 95;
        }
        $allowed = [
            'uploaded', 'queued', 'validating', 'extracting_scans',
            'generating_panoramas', 'processing_point_cloud',
            'applying_segmentation', 'calculating_measurements',
            'generating_analysis', 'failed',
        ];
        if (! in_array($state, $allowed, true)) {
            $state = 'validating';
        }

        $update = [
            'processing_status' => $state,
            'processing_stage' => (string) ($status['stage'] ?? $state),
            'progress_percent' => max(0, min(100, (int) ($status['progress_percent'] ?? 0))),
            'processing_error' => $status['error'] ?? null,
            'updated_at' => now('UTC')->toIso8601String(),
        ];
        if (! empty($status['profile_id'])) {
            $update['processing_profile'] = (string) $status['profile_id'];
        } elseif (($status['profile_matched'] ?? null) === false) {
            $update['processing_profile'] = 'unsupported';
        }

        DB::table('sensor_datasets')->where('sensor_dataset_id', $sensorDatasetId)->update($update);
    }

    /** @param array<string, mixed> $analysis
     *  @param array<string, mixed> $manifest */
    public function persistSpatialResults(
        SensorDataset $dataset,
        ProcessingJob $job,
        array $analysis,
        array $manifest,
    ): void {
        $flight = $dataset->flight()->with('mission.site')->firstOrFail();
        /** @var SurveyMission $mission */
        $mission = $flight->mission;
        $profile = is_array($analysis['profile'] ?? null) ? $analysis['profile'] : [];
        $summary = is_array($analysis['dataset_analysis'] ?? null) ? $analysis['dataset_analysis'] : [];
        $profileMatched = (bool) ($profile['matched'] ?? false);
        $profileId = $profileMatched ? (string) ($profile['profile_id'] ?? 'realsee_site_001_v3') : 'unsupported';

        $now = now('UTC')->toIso8601String();

        DB::transaction(function () use (
            $dataset,
            $job,
            $flight,
            $mission,
            $analysis,
            $manifest,
            $profile,
            $summary,
            $profileMatched,
            $profileId,
            $now,
        ): void {
            DB::table('sensor_datasets')->where('sensor_dataset_id', $dataset->sensor_dataset_id)
                ->lockForUpdate()->first(['sensor_dataset_id']);
            $previousObservations = DB::table('tree_observations')
                ->where('source_dataset_id', $dataset->sensor_dataset_id)
                ->where('bounding_box->source', 'e57_spatial_pipeline')
                ->lockForUpdate()
                ->get(['tree_observation_id', 'tree_code', 'validation_status', 'deleted_at'])
                ->keyBy('tree_code');
            $previousHeights = DB::table('canopy_height_estimations')
                ->where('source_dataset_id', $dataset->sensor_dataset_id)
                ->where('method', 'lidar')
                ->where('measurement_notes', 'like', 'Full-resolution E57 scan cache vertical separation (%)')
                ->get(['height_estimation_id', 'tree_observation_id'])
                ->keyBy('tree_observation_id');
            $previousAges = DB::table('age_estimations')
                ->whereIn('tree_observation_id', $previousObservations->pluck('tree_observation_id')->all() ?: ['00000000-0000-0000-0000-000000000000'])
                ->get(['age_estimation_id', 'tree_observation_id', 'growth_model_id', 'is_final'])
                ->keyBy(static fn (object $row): string => $row->tree_observation_id.':'.$row->growth_model_id);
            $activeGrowthModels = DB::table('species_growth_models')
                ->where('is_active', true)
                ->orderBy('created_at')
                ->get(['growth_model_id', 'species_id', 'model_name', 'min_height_meters', 'max_height_meters', 'source_reference'])
                ->keyBy('species_id');

            $activeTrees = array_values(array_filter(
                is_array($analysis['trees'] ?? null) ? $analysis['trees'] : [],
                static fn (mixed $item): bool => is_array($item) && (($item['lifecycle_status'] ?? 'active') === 'active')
            ));

            $activeCodes = [];
            if ($profileMatched && $activeTrees !== []) {
                $speciesCache = [];
                $observationRows = [];
                $heightRows = [];
                $ageRows = [];
                $datasetTag = strtoupper(substr(str_replace('-', '', $dataset->sensor_dataset_id), 0, 6));

                foreach ($activeTrees as $tree) {
                    $treeId = (string) ($tree['tree_id'] ?? Str::uuid());
                    $treeCode = "E57-{$datasetTag}-".substr($treeId, -8);
                    $activeCodes[] = $treeCode;
                    $previous = $previousObservations->get($treeCode);
                    if ($previous && ($previous->validation_status !== 'unvalidated' || $previous->deleted_at !== null)) {
                        continue;
                    }
                    $obsId = $previous->tree_observation_id ?? (string) Str::uuid();

                    $species = is_array($tree['species'] ?? null) ? $tree['species'] : [];
                    $speciesName = $species['scientific_name'] ?? $species['name'] ?? null;
                    $speciesIsFinal = ($species['identification_status'] ?? null) === 'confirmed'
                        && in_array(
                            $species['verification_status'] ?? null,
                            ['operator_verified', 'field_verified'],
                            true,
                        );
                    $resolvedSpeciesId = null;
                    if (is_string($speciesName) && trim($speciesName) !== '') {
                        $resolvedSpeciesId = $speciesCache[$speciesName] ??= $this->resolveSpeciesId($speciesName);
                    }
                    $speciesId = $speciesIsFinal ? $resolvedSpeciesId : null;

                    $heightVal = $tree['measurements']['height']['value_m'] ?? null;
                    $diamVal = $tree['measurements']['trunk_diameter']['value_m'] ?? null;
                    $heightStatus = $tree['measurements']['height']['status'] ?? null;
                    $heightIsFinal = is_numeric($heightVal) && $heightStatus === 'complete';
                    $scientificAge = is_array($tree['age'] ?? null) ? $tree['age'] : [];
                    $presentationAge = is_array($tree['presentation_age'] ?? null) ? $tree['presentation_age'] : [];
                    $scientificAgeVal = $scientificAge['value_years'] ?? null;
                    $presentationAgeVal = $presentationAge['value_years'] ?? null;
                    $ageVal = is_numeric($scientificAgeVal) ? $scientificAgeVal : $presentationAgeVal;
                    $ageIsFinal = is_numeric($scientificAgeVal)
                        && ($scientificAge['validation_status'] ?? null) === 'approved_for_individual_estimation';

                    $observationRows[] = [
                        'tree_observation_id' => $obsId,
                        'mission_id' => $mission->mission_id,
                        'flight_session_id' => $flight->flight_session_id,
                        'source_dataset_id' => $dataset->sensor_dataset_id,
                        'tree_code' => $treeCode,
                        // The E57 profile has no persisted ENU-to-EPSG:4326 transform. A site or
                        // takeoff coordinate is not an individual-tree location.
                        'tree_location' => null,
                        'bounding_box' => json_encode([
                            'source' => 'e57_spatial_pipeline',
                            'spatial_dataset_id' => $dataset->spatial_dataset_id,
                            'spatial_tree_id' => $treeId,
                            'measured_bounds_m' => $tree['measured_bounds_m'] ?? null,
                            'height_status' => $tree['measurements']['height']['status'] ?? null,
                            'trunk_diameter_m' => is_numeric($diamVal) ? round((float) $diamVal, 3) : null,
                            'trunk_diameter_status' => $tree['measurements']['trunk_diameter']['status'] ?? null,
                            'trunk_diameter_protocol' => $tree['measurements']['trunk_diameter']['protocol'] ?? null,
                            'species_assignment' => $species,
                            'provisional_species_id' => $resolvedSpeciesId,
                            'provisional_species_name' => is_string($speciesName) ? $speciesName : null,
                            'presentation_age' => $presentationAge,
                            'scientific_age' => $scientificAge,
                            'georeferenced' => false,
                            'provenance_disclosure' => $tree['provenance_disclosure'] ?? [
                                'segmentation_source' => 'predefined_simulation_profile',
                                'profile_id' => $profileId,
                            ],
                        ], JSON_THROW_ON_ERROR),
                        'detection_confidence' => null,
                        'ai_category' => is_string($speciesName) ? "{$speciesName} (provisional manual assessment)" : 'Terrestrial LiDAR Tree (unidentified)',
                        'ai_confidence' => null,
                        'requires_manual_verification' => true,
                        'final_species_id' => $speciesId,
                        'final_height_meters' => $heightIsFinal ? round((float) $heightVal, 2) : null,
                        'final_estimated_age_years' => $ageIsFinal ? round((float) $ageVal, 2) : null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];

                    $heightId = null;
                    if (is_numeric($heightVal) && (float) $heightVal >= 0) {
                        $heightId = $previousHeights->get($obsId)?->height_estimation_id ?? (string) Str::uuid();
                        $heightRows[] = [
                            'height_estimation_id' => $heightId,
                            'tree_observation_id' => $obsId,
                            'method' => 'lidar',
                            'height_meters' => round((float) $heightVal, 2),
                            'height_confidence_score' => null,
                            'source_dataset_id' => $dataset->sensor_dataset_id,
                            'measurement_notes' => 'Full-resolution E57 scan cache vertical separation ('.($tree['measurements']['height']['status'] ?? 'lower_bound').')',
                            'is_final' => $heightIsFinal,
                            'created_at' => $now,
                        ];
                    } elseif ($previousHeight = $previousHeights->get($obsId)) {
                        DB::table('canopy_height_estimations')
                            ->where('height_estimation_id', $previousHeight->height_estimation_id)
                            ->update(['is_final' => false]);
                    }

                    // Persist conditional age approximations only when an identified/provisional species
                    // has an active published growth model and an observed E57 height record.
                    $growthModel = $resolvedSpeciesId ? $activeGrowthModels->get($resolvedSpeciesId) : null;
                    if ($heightId !== null && $growthModel !== null && is_numeric($ageVal) && (float) $ageVal >= 0) {
                        $ageKey = $obsId.':'.$growthModel->growth_model_id;
                        $prevAge = $previousAges->get($ageKey);
                        $outsideRange = (bool) ($presentationAge['outside_reference_age_range'] ?? false);
                        $assumptionParts = [
                            is_numeric($scientificAgeVal)
                                ? 'Literature growth model calculation.'
                                : 'Provisional illustrative benchmark approximation conditional on provisional '.$speciesName.' assignment (Alam and Siddiqi 2012, Table 2: 0.34 m/yr height, 0.95 cm/yr diameter).',
                            $outsideRange ? 'Observed size lies outside the 11-16 yr source plantation calibration range.' : null,
                            is_numeric($diamVal) ? 'Horizontal trunk diameter measured at recorded elevation is not standard DBH at 1.3 m.' : null,
                            'E57 vertical height status: '.($heightStatus ?? 'lower_bound').'.',
                        ];
                        $ageRows[] = [
                            'age_estimation_id' => $prevAge?->age_estimation_id ?? (string) Str::uuid(),
                            'tree_observation_id' => $obsId,
                            'growth_model_id' => $growthModel->growth_model_id,
                            'height_estimation_id' => $heightId,
                            'estimated_age_years' => round((float) $ageVal, 2),
                            'min_estimated_age_years' => null,
                            'max_estimated_age_years' => null,
                            'confidence_score' => null,
                            'assumptions' => implode(' ', array_filter($assumptionParts)),
                            'is_final' => $ageIsFinal,
                            'created_at' => $now,
                        ];
                    }
                }

                if ($observationRows !== []) {
                    DB::table('tree_observations')->upsert($observationRows, ['tree_observation_id'], [
                        'bounding_box', 'ai_category', 'final_species_id', 'final_height_meters',
                        'final_estimated_age_years', 'updated_at',
                    ]);
                }
                if ($heightRows !== []) {
                    DB::table('canopy_height_estimations')->upsert($heightRows, ['height_estimation_id'], [
                        'height_meters', 'measurement_notes', 'is_final',
                    ]);
                }
                if ($ageRows !== []) {
                    DB::table('age_estimations')->upsert($ageRows, ['age_estimation_id'], [
                        'height_estimation_id', 'estimated_age_years', 'assumptions', 'is_final',
                    ]);
                }
            }

            // Retain IDs and linked evidence. Reviewed or manually archived observations remain intact.
            $inactiveIds = $previousObservations->except($activeCodes)
                ->where('validation_status', 'unvalidated')->whereNull('deleted_at')
                ->pluck('tree_observation_id');
            if ($inactiveIds->isNotEmpty()) {
                DB::table('tree_observations')->whereIn('tree_observation_id', $inactiveIds)
                    ->update(['deleted_at' => $now, 'updated_at' => $now]);
            }

            // Upsert photogrammetry product record for point cloud preview
            $pcStorageKey = "spatial/datasets/{$dataset->spatial_dataset_id}/point-cloud-preview.ply";
            $existingProduct = DB::table('photogrammetry_products')->where('storage_key', $pcStorageKey)->first();
            $productData = [
                'mission_id' => $mission->mission_id,
                'processing_job_id' => $job->processing_job_id,
                'product_type' => 'point_cloud',
                'file_name' => 'point-cloud-preview.ply',
                'file_format' => 'PLY',
                'spatial_reference' => 'LOCAL-E57',
                'updated_at' => $now,
            ];
            if ($existingProduct) {
                DB::table('photogrammetry_products')->where('product_id', $existingProduct->product_id)->update($productData);
            } else {
                DB::table('photogrammetry_products')->insert([
                    'product_id' => (string) Str::uuid(),
                    'storage_key' => $pcStorageKey,
                    ...$productData,
                    'created_at' => $now,
                ]);
            }

            // Upsert geospatial layer record referencing the spatial analysis manifest
            $layerPrefix = "spatial/datasets/{$dataset->spatial_dataset_id}";
            $layerKey = "{$layerPrefix}/analysis/analysis-manifest.json";
            $existingLayer = DB::table('geospatial_layers')->where('storage_key', $layerKey)->first()
                ?? DB::table('geospatial_layers')->where('storage_key', "{$layerPrefix}/analysis-manifest.json")->first();
            $layerData = [
                'mission_id' => $mission->mission_id,
                'storage_key' => $layerKey,
                'layer_name' => "E57 Spatial Intelligence · {$dataset->file_name}",
                'layer_type' => 'tree_points',
                'style_config' => json_encode([
                    'source' => 'e57_spatial_pipeline',
                    'sensor_dataset_id' => $dataset->sensor_dataset_id,
                    'spatial_dataset_id' => $dataset->spatial_dataset_id,
                    'profile_matched' => $profileMatched,
                    'profile_id' => $profileId,
                ], JSON_THROW_ON_ERROR),
                'is_visible_default' => false,
                'created_by' => $job->created_by,
                'updated_at' => $now,
            ];
            if ($existingLayer) {
                DB::table('geospatial_layers')->where('layer_id', $existingLayer->layer_id)->update($layerData);
            } else {
                DB::table('geospatial_layers')->insert([
                    'layer_id' => (string) Str::uuid(),
                    ...$layerData,
                    'created_at' => $now,
                ]);
            }

            $existingMeta = is_array($dataset->metadata) ? $dataset->metadata : [];
            $mergedMeta = array_merge($existingMeta, [
                'spatial_profile' => $profile,
                'spatial_summary' => [
                    'scan_count' => $summary['scan_count'] ?? 0,
                    'recorded_point_count' => $summary['recorded_point_count'] ?? 0,
                    'renderable_point_count' => $summary['renderable_point_count'] ?? 0,
                    'scene_count' => $summary['scene_count'] ?? 0,
                    'active_tree_count' => $summary['active_tree_count'] ?? 0,
                    'dimensions_m' => $summary['dimensions_m'] ?? null,
                    'pipeline_version' => $manifest['dataset']['pipeline_version'] ?? null,
                ],
                'provenance_disclosures' => $analysis['provenance_disclosures'] ?? null,
            ]);

            DB::table('processing_jobs')->where('processing_job_id', $job->processing_job_id)->update([
                'job_status' => 'completed',
                'output_summary' => json_encode([
                    'sensor_dataset_id' => $dataset->sensor_dataset_id,
                    'spatial_dataset_id' => $dataset->spatial_dataset_id,
                    'profile_matched' => $profileMatched,
                    'profile_id' => $profileId,
                    'scan_count' => $summary['scan_count'] ?? 0,
                    'recorded_point_count' => $summary['recorded_point_count'] ?? 0,
                    'scene_count' => $summary['scene_count'] ?? 0,
                    'active_tree_count' => $summary['active_tree_count'] ?? 0,
                ], JSON_THROW_ON_ERROR),
                'completed_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('sensor_datasets')->where('sensor_dataset_id', $dataset->sensor_dataset_id)->update([
                'processing_status' => 'ready',
                'processing_stage' => 'ready',
                'progress_percent' => 100,
                'processing_profile' => $profileId,
                'processing_error' => null,
                'processed_at' => $now,
                'quality_status' => 'acceptable',
                'metadata' => json_encode($mergedMeta, JSON_THROW_ON_ERROR),
                'updated_at' => $now,
            ]);
        });

        $this->readModelRefresher->refresh();
    }

    private function resolveSpeciesId(string $name): ?string
    {
        $speciesId = DB::table('mangrove_species')
            ->where('is_active', true)
            ->whereRaw('LOWER(scientific_name) = ?', [Str::lower(trim($name))])
            ->value('species_id');

        return is_string($speciesId) && $speciesId !== '' ? $speciesId : null;
    }

    public static function dispatchBackground(string $sensorDatasetId, string $processingJobId): void
    {
        $php = PHP_BINARY;
        $artisan = base_path('artisan');
        if (str_starts_with(strtoupper(PHP_OS), 'WIN')) {
            $cmd = sprintf('cmd /c start /B "" "%s" "%s" spatial:process "%s" "%s"', $php, $artisan, $sensorDatasetId, $processingJobId);
            pclose(popen($cmd, 'r'));
        } else {
            $cmd = sprintf('%s %s spatial:process %s %s > /dev/null 2>&1 &', escapeshellarg($php), escapeshellarg($artisan), escapeshellarg($sensorDatasetId), escapeshellarg($processingJobId));
            exec($cmd);
        }
    }
}
