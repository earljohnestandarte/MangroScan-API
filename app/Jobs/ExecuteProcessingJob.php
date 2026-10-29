<?php

namespace App\Jobs;

use App\Services\Processing\ProcessingJobExecutionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ExecuteProcessingJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(public readonly string $jobId)
    {
        $this->onQueue('processing');
    }

    public function handle(ProcessingJobExecutionService $execution): void
    {
        $execution->execute($this->jobId);
    }
}
