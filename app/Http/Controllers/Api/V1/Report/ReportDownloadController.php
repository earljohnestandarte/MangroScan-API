<?php

namespace App\Http\Controllers\Api\V1\Report;

use App\Http\Controllers\Controller;
use App\Models\ReportJob;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Report\ReportDetailService;
use App\Services\Report\ScopedReportService;
use App\Services\Report\SimplePdfRenderer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ReportDownloadController extends Controller
{
    public function __invoke(
        Request $request,
        string $report,
        ScopedReportService $reports,
        ReportDetailService $details,
        SimplePdfRenderer $renderer,
        AuditLogger $auditLogger,
    ): Response {
        /** @var User $actor */
        $actor = $request->user();
        $model = $reports->find($actor, $report);

        $latestJob = ReportJob::query()
            ->ofKind(ReportJob::KIND_PDF_REPORT)
            ->where('organization_id', $actor->organization_id)
            ->where('report_id', $model->report_id)
            ->where('job_status', 'completed')
            ->orderByDesc('completed_at')
            ->first();

        $disk = Storage::disk(config('mangroscan.media.disk', 'local'));
        $fileName = (Str::slug($model->report_title) ?: 'report').'-'.$model->report_id.'.pdf';
        $bytes = null;

        if ($latestJob !== null && is_string($latestJob->storage_key) && $disk->exists($latestJob->storage_key)) {
            $bytes = $disk->get($latestJob->storage_key);
            $fileName = $latestJob->file_name ?: $fileName;
        }

        if (! is_string($bytes) || $bytes === '') {
            $detail = $details->get($actor, $model->report_id);
            $preview = $details->preview($actor, $model->report_id);
            $bytes = $renderer->render($detail['report'], $detail['source_summary'], [
                'page_size' => 'a4',
                'orientation' => 'portrait',
                'include_source_summary' => true,
            ], $preview);
        }

        $auditLogger->record(
            action: 'report.pdf.download',
            tableName: 'reports',
            recordId: $model->report_id,
            userId: $actor->user_id,
            oldValues: null,
            newValues: ['file_name' => $fileName],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            requestId: $request->attributes->get('request_id'),
        );

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$fileName.'"',
            'Content-Length' => (string) strlen($bytes),
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }
}
