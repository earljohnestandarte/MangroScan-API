<?php

use App\Services\Dashboard\DashboardReadModelRefresher;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('dashboard:refresh', function (DashboardReadModelRefresher $refresher) {
    if ($refresher->refresh()) {
        $this->info('Dashboard mission metrics refreshed.');
    } else {
        $this->info('Dashboard mission metrics use a live SQLite compatibility view; no refresh was needed.');
    }
})->purpose('Refresh the PostgreSQL dashboard mission-metrics snapshot');

Artisan::command('processing:process {jobId?}', function (
    ?string $jobId = null,
    \App\Services\Processing\ProcessingJobExecutionService $executionService = null,
) {
    $executionService = $executionService ?? app(\App\Services\Processing\ProcessingJobExecutionService::class);

    if ($jobId) {
        $this->info("Executing processing job: {$jobId}");
        try {
            $executionService->execute($jobId);
            $this->info("Successfully completed processing job: {$jobId}");
        } catch (\Throwable $e) {
            $this->error("Failed to process job {$jobId}: " . $e->getMessage());
            return 1;
        }
        return 0;
    }

    $queuedJobs = \App\Models\ProcessingJob::query()
        ->where('job_status', 'queued')
        ->orderBy('created_at')
        ->pluck('processing_job_id');

    if ($queuedJobs->isEmpty()) {
        $this->comment('No queued processing jobs found.');
        return 0;
    }

    $this->info(sprintf('Found %d queued processing job(s). Beginning execution...', $queuedJobs->count()));
    foreach ($queuedJobs as $id) {
        $this->info("Processing job: {$id}");
        try {
            $executionService->execute($id);
            $this->info("Job {$id} completed.");
        } catch (\Throwable $e) {
            $this->error("Job {$id} failed: " . $e->getMessage());
        }
    }

    return 0;
})->purpose('Execute queued AI processing jobs against the MangroScan AI inference module');

