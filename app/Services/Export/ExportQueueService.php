<?php

namespace App\Services\Export;

use App\Exceptions\WorkflowConflictException;
use App\Jobs\GenerateExportArtifact;
use App\Models\ReportJob;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Report\ScopedReportService;
use Illuminate\Support\Facades\DB;

class ExportQueueService
{
    public function __construct(
        private readonly ScopedReportService $reports,
        private readonly AuditLogger $auditLogger,
    ) {}

    /** @param array<string, mixed> $data */
    public function queue(User $actor, string $reportId, string $key, array $data, ?string $ip, ?string $agent, ?string $requestId): ReportJob
    {
        $filters = $data['filters'] ?? [];
        $options = $data['options'] ?? [];
        ksort($filters);
        ksort($options);
        $payload = ['report_id' => $reportId, 'format' => $data['format'], 'filters' => $filters, 'options' => $options];
        $fingerprint = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $reportId, $key, $payload, $fingerprint, $ip, $agent, $requestId): ReportJob {
            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$actor->user_id.'|export|'.$key]);
            }
            $existing = ReportJob::query()->ofKind(ReportJob::KIND_DATA_EXPORT)->where('created_by', $actor->user_id)->where('idempotency_key', $key)->lockForUpdate()->first();
            if ($existing instanceof ReportJob) {
                if (! hash_equals($existing->request_fingerprint, $fingerprint)) {
                    throw new WorkflowConflictException('This idempotency key was already used for another export request.', ['idempotency_key' => $key]);
                }

                return $existing;
            }
            $report = $this->reports->find($actor, $reportId, true);
            if (ReportJob::query()->ofKind(ReportJob::KIND_DATA_EXPORT)->where('report_id', $report->report_id)->where('format', $payload['format'])
                ->whereIn('job_status', ['queued', 'running'])->exists()) {
                throw new WorkflowConflictException('This report already has an active export of the requested type.', [
                    'report_id' => $report->report_id, 'export_type' => $payload['format'],
                ]);
            }
            $job = ReportJob::query()->create([
                'organization_id' => $actor->organization_id, 'report_id' => $report->report_id,
                'mission_id' => $report->mission_id, 'job_kind' => ReportJob::KIND_DATA_EXPORT, 'format' => $payload['format'],
                'filters' => $payload['filters'], 'options' => $payload['options'], 'job_status' => 'queued',
                'created_by' => $actor->user_id, 'idempotency_key' => $key, 'request_fingerprint' => $fingerprint,
            ]);
            $this->auditLogger->record(
                action: 'export.generate.queue', tableName: 'report_jobs', recordId: $job->report_job_id,
                userId: $actor->user_id, oldValues: null,
                newValues: ['report_id' => $report->report_id, 'mission_id' => $report->mission_id, 'export_type' => $payload['format'], 'filters' => $payload['filters'], 'job_status' => 'queued'],
                ipAddress: $ip, userAgent: $agent, requestId: $requestId,
            );
            GenerateExportArtifact::dispatch($job->report_job_id)->afterCommit();

            return $job;
        });
    }
}
