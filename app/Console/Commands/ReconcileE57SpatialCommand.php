<?php

namespace App\Console\Commands;

use App\Models\ProcessingJob;
use App\Models\SensorDataset;
use App\Services\Spatial\SpatialProcessingOrchestrator;
use App\Services\Spatial\SpatialServiceClient;
use Illuminate\Console\Command;
use Throwable;

class ReconcileE57SpatialCommand extends Command
{
    protected $signature = 'mangroscan:spatial:reconcile-e57 {--dataset= : Optional sensor_dataset_id UUID to reconcile}';

    protected $description = 'Idempotently reconcile persisted E57 height, trunk, species provenance, and conditional age approximations from existing spatial manifests.';

    public function handle(SpatialProcessingOrchestrator $orchestrator, SpatialServiceClient $client): int
    {
        $query = SensorDataset::query()
            ->whereIn('processing_status', ['ready', 'completed'])
            ->whereNotNull('spatial_dataset_id');

        if ($id = $this->option('dataset')) {
            $query->where('sensor_dataset_id', (string) $id);
        }

        $datasets = $query->orderBy('sensor_dataset_id')->get();
        if ($datasets->isEmpty()) {
            $this->info('No ready E57 sensor datasets found.');

            return self::SUCCESS;
        }

        foreach ($datasets as $dataset) {
            $job = $dataset->active_processing_job_id
                ? ProcessingJob::query()->find($dataset->active_processing_job_id)
                : null;
            if (! $job instanceof ProcessingJob) {
                $this->warn("Skipping {$dataset->sensor_dataset_id}: no active processing_job record.");
                continue;
            }

            $spatialId = (string) $dataset->spatial_dataset_id;
            $baseDir = base_path('../MangroScan AI Module/outputs/spatial/datasets/'.$spatialId);
            $analysisPath = $baseDir.'/analysis/analysis-manifest.json';
            $manifestPath = $baseDir.'/dataset-manifest.json';

            $analysis = null;
            $manifest = null;

            if (is_file($analysisPath)) {
                $analysis = json_decode((string) file_get_contents($analysisPath), true, flags: JSON_THROW_ON_ERROR);
                $manifest = is_file($manifestPath)
                    ? json_decode((string) file_get_contents($manifestPath), true, flags: JSON_THROW_ON_ERROR)
                    : ['dataset' => ['spatial_dataset_id' => $spatialId]];
            } else {
                try {
                    $analysis = $client->analysis($spatialId);
                    $manifest = $client->manifest($spatialId);
                } catch (Throwable $exception) {
                    $this->error("Failed to fetch spatial artifacts for {$dataset->sensor_dataset_id}: {$exception->getMessage()}");
                    continue;
                }
            }

            $orchestrator->persistSpatialResults($dataset, $job, $analysis, $manifest);
            $this->info("Reconciled {$dataset->sensor_dataset_id} ({$dataset->file_name})");
        }

        return self::SUCCESS;
    }
}

