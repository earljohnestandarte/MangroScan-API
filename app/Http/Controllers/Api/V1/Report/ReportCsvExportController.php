<?php

namespace App\Http\Controllers\Api\V1\Report;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Report\ReportDetailService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ReportCsvExportController extends Controller
{
    public function __invoke(
        Request $request,
        string $report,
        ReportDetailService $details,
        AuditLogger $auditLogger,
    ): Response {
        /** @var User $actor */
        $actor = $request->user();
        $preview = $details->preview($actor, $report);
        $missionCode = (string) ($preview['mission']['mission_code'] ?? $preview['mission']['mission_id'] ?? '');
        $detections = $preview['detections'] ?? [];

        $stream = fopen('php://temp', 'r+b');
        if ($stream === false) {
            abort(500, 'Unable to allocate CSV export stream.');
        }

        fputcsv($stream, [
            'Mission ID',
            'Image',
            'Detection ID',
            'Category',
            'Confidence',
            'Verification Status',
            'Latitude',
            'Longitude',
            'Age Estimate',
            'Notes',
        ], ',', '"', '');

        foreach ($detections as $det) {
            $confidence = $det['confidence'] !== null ? (string) $det['confidence'] : '';
            $lat = $det['latitude'] !== null ? number_format((float) $det['latitude'], 6, '.', '') : '';
            $lng = $det['longitude'] !== null ? number_format((float) $det['longitude'], 6, '.', '') : '';
            $age = $det['age_estimate_years'] !== null ? (string) $det['age_estimate_years'] : '';

            fputcsv($stream, [
                (string) ($det['mission_code'] ?? $missionCode),
                (string) ($det['image_name'] ?? ''),
                (string) ($det['tree_code'] ?: $det['tree_observation_id']),
                (string) ($det['category'] ?? ''),
                $confidence,
                (string) ($det['verification_status'] ?? 'AI-generated'),
                $lat,
                $lng,
                $age,
                (string) ($det['notes'] ?? ''),
            ], ',', '"', '');
        }

        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);
        $csv = is_string($csv) ? $csv : '';

        $fileName = (Str::slug((string) ($preview['mission']['mission_code'] ?? $preview['report_title'])) ?: 'mission-report').'-detections.csv';

        $auditLogger->record(
            action: 'report.csv.export',
            tableName: 'reports',
            recordId: (string) $preview['report_id'],
            userId: $actor->user_id,
            oldValues: null,
            newValues: ['file_name' => $fileName, 'row_count' => count($detections)],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            requestId: $request->attributes->get('request_id'),
        );

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$fileName.'"',
            'Content-Length' => (string) strlen($csv),
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }
}
