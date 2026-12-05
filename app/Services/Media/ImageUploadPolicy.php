<?php

namespace App\Services\Media;

use App\Exceptions\WorkflowConflictException;
use App\Models\FlightSession;
use App\Models\SurveyMission;
use Illuminate\Support\Facades\DB;

final class ImageUploadPolicy
{
    public const INSPECTION_LIMIT = 16 * 1024 * 1024;

    public const UNSUPPORTED_TYPE = 'Unsupported file type. Allowed: JPEG, PNG, TIFF, WebP.';

    public static function maxBytes(): int
    {
        return max(1, min(
            self::INSPECTION_LIMIT,
            (int) config('mangroscan.media.max_image_upload_bytes'),
            (int) config('mangroscan.media.max_upload_bytes'),
        ));
    }

    public static function maxSizeLabel(): string
    {
        $bytes = self::maxBytes();

        return match (true) {
            $bytes % (1024 * 1024) === 0 => ($bytes / (1024 * 1024)).' MiB',
            $bytes % 1024 === 0 => ($bytes / 1024).' KiB',
            default => $bytes.' bytes',
        };
    }

    public static function assertEligible(SurveyMission $mission, FlightSession $flight, bool $image): void
    {
        $status = $mission->mission_status;
        if ($image && ! in_array($status, ['completed', 'failed', 'cancelled'], true)
            && DB::table('processing_jobs')->where('mission_id', $mission->mission_id)
                ->whereIn('job_status', ['queued', 'running'])->where('is_deleted', false)->exists()) {
            $status = 'processing';
        }

        $blocked = $image ? ['processing', 'completed', 'failed', 'cancelled'] : ['failed', 'cancelled'];
        if (in_array($status, $blocked, true)) {
            throw new WorkflowConflictException(
                "Images cannot be added to a mission with status {$status}.",
                ['mission_status' => $status],
            );
        }

        $flightStatuses = $image ? ['planned', 'flying', 'completed'] : ['flying', 'completed'];
        if (! in_array($flight->flight_status, $flightStatuses, true)) {
            throw new WorkflowConflictException(
                $image ? 'Images require a planned, flying, or completed flight.' : 'Media uploads require a started or completed flight.',
                ['current_status' => $flight->flight_status],
            );
        }
    }
}
