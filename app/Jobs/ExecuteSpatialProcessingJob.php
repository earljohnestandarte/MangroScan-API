<?php

namespace App\Jobs;

use App\Services\Spatial\SpatialProcessingOrchestrator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ExecuteSpatialProcessingJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(
        public readonly string $sensorDatasetId,
        public readonly string $processingJobId,
    ) {
        $this->onQueue('processing');
    }

    public function handle(SpatialProcessingOrchestrator $orchestrator): void
    {
        $orchestrator->execute($this->sensorDatasetId, $this->processingJobId);
    }
}

