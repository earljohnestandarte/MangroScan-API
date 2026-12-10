<?php

namespace App\Console\Commands;

use App\Services\Spatial\SpatialProcessingOrchestrator;
use Illuminate\Console\Command;

class ProcessSpatialDatasetCommand extends Command
{
    protected $signature = 'spatial:process {sensorDatasetId} {processingJobId}';

    protected $description = 'Execute E57 spatial dataset ingestion and analysis pipeline via the spatial service.';

    public function handle(SpatialProcessingOrchestrator $orchestrator): int
    {
        $orchestrator->execute(
            (string) $this->argument('sensorDatasetId'),
            (string) $this->argument('processingJobId'),
        );

        return self::SUCCESS;
    }
}

