<?php

namespace App\Http\Controllers\Api\V1\Sensor;

use App\Http\Controllers\Controller;
use App\Http\Resources\SensorDatasetDetailResource;
use App\Models\ProcessingJob;
use App\Models\SensorDataset;
use App\Models\User;
use App\Services\Spatial\SpatialProcessingOrchestrator;
use App\Services\Spatial\SpatialServiceClient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

class SpatialDatasetController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $query = $this->scopedQuery($actor)
            ->with(['flight.mission.site', 'sensor'])
            ->latest('created_at');

        if ($request->filled('mission_id')) {
            $missionId = (string) $request->query('mission_id');
            $query->whereHas('flight', fn (Builder $q) => $q->where('mission_id', $missionId));
        }
        if ($request->filled('flight_session_id')) {
            $query->where('flight_session_id', (string) $request->query('flight_session_id'));
        }
        if ($request->filled('file_format')) {
            $query->whereRaw('LOWER(file_format) = ?', [strtolower((string) $request->query('file_format'))]);
        }

        $items = $query->limit(100)->get();

        return response()->json([
            'data' => SensorDatasetDetailResource::collection($items)->resolve($request),
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }

    public function byFlight(Request $request, string $flight): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $items = $this->scopedQuery($actor)
            ->where('flight_session_id', $flight)
            ->with(['flight.mission.site', 'sensor'])
            ->latest('created_at')
            ->get();

        return response()->json([
            'data' => SensorDatasetDetailResource::collection($items)->resolve($request),
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }

    public function byMission(Request $request, string $mission): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $items = $this->scopedQuery($actor)
            ->whereHas('flight', fn (Builder $q) => $q->where('mission_id', $mission))
            ->with(['flight.mission.site', 'sensor'])
            ->latest('created_at')
            ->get();

        return response()->json([
            'data' => SensorDatasetDetailResource::collection($items)->resolve($request),
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }

    public function show(Request $request, string $sensorDataset): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $dataset = $this->findScoped($actor, $sensorDataset);

        return response()->json([
            'data' => (new SensorDatasetDetailResource($dataset))->resolve($request),
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }

    public function process(
        Request $request,
        string $sensorDataset,
        SpatialProcessingOrchestrator $orchestrator,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $dataset = $this->findScoped($actor, $sensorDataset);
        $force = $request->boolean('force', false) || $dataset->processing_status === 'failed';

        $result = $orchestrator->enqueue(
            dataset: $dataset,
            actor: $actor,
            force: $force,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            requestId: $request->attributes->get('request_id'),
        );

        $fresh = $result['dataset']->load(['flight.mission.site', 'sensor']);

        return response()->json([
            'data' => (new SensorDatasetDetailResource($fresh))->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
                'processing_job_id' => $result['processing_job']->processing_job_id,
            ],
        ], 202);
    }

    public function status(
        Request $request,
        string $sensorDataset,
        SpatialServiceClient $client,
        SpatialProcessingOrchestrator $orchestrator,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $dataset = $this->findScoped($actor, $sensorDataset);
        $spatialId = $dataset->spatial_dataset_id ?: 'sd-'.$dataset->sensor_dataset_id;

        if (in_array($dataset->processing_status, SpatialProcessingOrchestrator::ACTIVE_STATUSES, true)) {
            try {
                $remote = $client->status($spatialId);
                $orchestrator->syncStatusFields($dataset->sensor_dataset_id, $remote);

                if (in_array($remote['status'] ?? null, ['ready', 'completed'], true)
                    && $dataset->active_processing_job_id) {
                    $job = ProcessingJob::query()->find($dataset->active_processing_job_id);
                    if ($job instanceof ProcessingJob && $job->job_status !== 'completed') {
                        $orchestrator->persistSpatialResults(
                            $dataset->refresh(),
                            $job,
                            $client->analysis($spatialId),
                            $client->manifest($spatialId),
                        );
                    }
                }
                $dataset->refresh()->load(['flight.mission.site', 'sensor']);
            } catch (Throwable) {
                // Keep authoritative DB state if transient poll fails.
            }
        }

        return response()->json([
            'data' => (new SensorDatasetDetailResource($dataset))->resolve($request),
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }

    public function manifest(Request $request, string $sensorDataset, SpatialServiceClient $client): JsonResponse
    {
        $dataset = $this->findReadyDataset($request->user(), $sensorDataset);

        return response()->json([
            'data' => $client->manifest($this->spatialId($dataset)),
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }

    public function analysis(Request $request, string $sensorDataset, SpatialServiceClient $client): JsonResponse
    {
        $dataset = $this->findReadyDataset($request->user(), $sensorDataset);

        return response()->json([
            'data' => $client->analysis($this->spatialId($dataset)),
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }

    public function scenes(Request $request, string $sensorDataset, SpatialServiceClient $client): JsonResponse
    {
        $dataset = $this->findReadyDataset($request->user(), $sensorDataset);

        return response()->json($client->scenes($this->spatialId($dataset)));
    }

    public function sceneObservations(
        Request $request,
        string $sensorDataset,
        string $sceneId,
        SpatialServiceClient $client,
    ): JsonResponse {
        $dataset = $this->findReadyDataset($request->user(), $sensorDataset);

        return response()->json($client->sceneObservations($this->spatialId($dataset), $sceneId));
    }

    public function pointCloud(Request $request, string $sensorDataset, SpatialServiceClient $client): JsonResponse
    {
        $dataset = $this->findReadyDataset($request->user(), $sensorDataset);

        return response()->json($client->pointCloud($this->spatialId($dataset)));
    }

    public function trees(Request $request, string $sensorDataset, SpatialServiceClient $client): JsonResponse
    {
        $dataset = $this->findReadyDataset($request->user(), $sensorDataset);
        $query = array_filter([
            'species' => $request->query('species'),
            'age_available' => $request->query('age_available'),
            'sort_by' => $request->query('sort_by'),
            'descending' => $request->query('descending'),
        ], static fn (mixed $v): bool => $v !== null);

        return response()->json($client->trees($this->spatialId($dataset), $query));
    }

    public function tree(Request $request, string $sensorDataset, string $treeId, SpatialServiceClient $client): JsonResponse
    {
        $dataset = $this->findReadyDataset($request->user(), $sensorDataset);

        return response()->json($client->tree($this->spatialId($dataset), $treeId));
    }

    public function treeInstancesPreview(Request $request, string $sensorDataset, SpatialServiceClient $client): JsonResponse
    {
        $dataset = $this->findReadyDataset($request->user(), $sensorDataset);

        return response()->json($client->treeInstancesPreview($this->spatialId($dataset)));
    }

    public function asset(
        Request $request,
        string $sensorDataset,
        string $asset,
        SpatialServiceClient $client,
    ): Response {
        $dataset = $this->findReadyDataset($request->user(), $sensorDataset);
        if (! preg_match('/^(cubemaps\/scan-\d+-[frblud]\.jpg|point-cloud-preview\.ply)$/', $asset)) {
            abort(404);
        }

        $upstream = $client->assetResponse($this->spatialId($dataset), $asset);
        $mime = str_ends_with($asset, '.jpg') ? 'image/jpeg' : 'application/octet-stream';

        return response($upstream->body(), 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function measureHeight(
        Request $request,
        string $sensorDataset,
        string $treeId,
        SpatialServiceClient $client,
        SpatialProcessingOrchestrator $orchestrator,
    ): JsonResponse {
        return $this->proxyTreeMutation($request, $sensorDataset, 'POST', "trees/{$treeId}/measure-height", $client, $orchestrator);
    }

    public function measureDiameter(
        Request $request,
        string $sensorDataset,
        string $treeId,
        SpatialServiceClient $client,
        SpatialProcessingOrchestrator $orchestrator,
    ): JsonResponse {
        return $this->proxyTreeMutation($request, $sensorDataset, 'POST', "trees/{$treeId}/measure-diameter", $client, $orchestrator);
    }

    public function assignSpecies(
        Request $request,
        string $sensorDataset,
        string $treeId,
        SpatialServiceClient $client,
        SpatialProcessingOrchestrator $orchestrator,
    ): JsonResponse {
        return $this->proxyTreeMutation($request, $sensorDataset, 'PUT', "trees/{$treeId}/species", $client, $orchestrator);
    }

    public function recalculateAge(
        Request $request,
        string $sensorDataset,
        string $treeId,
        SpatialServiceClient $client,
        SpatialProcessingOrchestrator $orchestrator,
    ): JsonResponse {
        return $this->proxyTreeMutation($request, $sensorDataset, 'POST', "trees/{$treeId}/age", $client, $orchestrator);
    }

    private function proxyTreeMutation(
        Request $request,
        string $sensorDataset,
        string $method,
        string $suffix,
        SpatialServiceClient $client,
        SpatialProcessingOrchestrator $orchestrator,
    ): JsonResponse {
        $dataset = $this->findReadyDataset($request->user(), $sensorDataset);
        $spatialId = $this->spatialId($dataset);
        $result = $client->mutateTree($spatialId, $method, $suffix, $request->all());

        $job = $this->processingJobFor($dataset);
        if ($job instanceof ProcessingJob) {
            $orchestrator->persistSpatialResults(
                $dataset,
                $job,
                $client->analysis($spatialId),
                $client->manifest($spatialId),
            );
        }

        return response()->json($result);
    }

    private function scopedQuery(User $actor): Builder
    {
        return SensorDataset::query()->whereHas('flight.mission.site', function (Builder $query) use ($actor): void {
            $query->where('organization_id', $actor->organization_id);
        });
    }

    private function findScoped(User $actor, string $id): SensorDataset
    {
        return $this->scopedQuery($actor)
            ->with(['flight.mission.site', 'sensor'])
            ->findOrFail($id);
    }

    private function findReadyDataset(User $actor, string $id): SensorDataset
    {
        $dataset = $this->findScoped($actor, $id);
        if ($dataset->processing_status !== 'ready') {
            abort(409, 'Spatial processing has not completed for this dataset yet.');
        }

        return $dataset;
    }

    private function spatialId(SensorDataset $dataset): string
    {
        return $dataset->spatial_dataset_id ?: 'sd-'.$dataset->sensor_dataset_id;
    }

    private function processingJobFor(SensorDataset $dataset): ?ProcessingJob
    {
        if ($dataset->active_processing_job_id) {
            $active = ProcessingJob::query()->find($dataset->active_processing_job_id);
            if ($active instanceof ProcessingJob) {
                return $active;
            }
        }

        $missionId = $dataset->flight?->mission_id;
        if (! is_string($missionId) || $missionId === '') {
            return null;
        }

        return ProcessingJob::query()
            ->where('mission_id', $missionId)
            ->where('job_type', 'photogrammetry')
            ->latest('created_at')
            ->get()
            ->first(static fn (ProcessingJob $job): bool => ($job->input_summary['sensor_dataset_id'] ?? null) === $dataset->sensor_dataset_id
            );
    }
}
