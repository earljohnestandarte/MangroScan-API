<?php

namespace App\Http\Controllers\Api\V1\Media;

use App\Http\Controllers\Controller;
use App\Models\ModelRun;
use App\Models\ProcessingJob;
use App\Models\User;
use App\Services\Media\ScopedMediaAssetService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class MediaPreviewController extends Controller
{
    /**
     * Issue temporary relative-signed preview URLs for tenant-visible drone media
     * and any completed annotated AI output artifact so Environmental Specialists
     * and Researchers can inspect detection frames cleanly.
     */
    public function __invoke(
        Request $request,
        string $media,
        ScopedMediaAssetService $scoped,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $asset = $scoped->find($actor, $media);

        $ttlMinutes = max(5, (int) config('mangroscan.media.download_url_ttl_minutes', 30));
        $expiresAt = CarbonImmutable::now('UTC')->addMinutes($ttlMinutes);
        $baseHost = $request->getSchemeAndHttpHost();

        $streamRelative = URL::temporarySignedRoute(
            'v1.media.stream',
            $expiresAt,
            ['media' => $asset->media_asset_id],
            absolute: false,
        );

        $disk = $asset->storage_disk ?? (string) config('mangroscan.media.disk', 'local');
        $sourceAvailable = Storage::disk($disk)->exists($asset->storage_key);

        $annotatedUrl = null;
        $processingJobId = null;

        $latestRun = ModelRun::query()
            ->where('input_media_id', $asset->media_asset_id)
            ->orderByDesc('completed_at')
            ->orderByDesc('created_at')
            ->first();

        $job = $latestRun?->processing_job_id
            ? ProcessingJob::query()->find($latestRun->processing_job_id)
            : ProcessingJob::query()
                ->where('flight_session_id', $asset->flight_session_id)
                ->where('job_status', 'completed')
                ->orderByDesc('completed_at')
                ->first();

        if ($job instanceof ProcessingJob) {
            $processingJobId = $job->processing_job_id;
            $artifact = $job->output_summary['annotated_artifact'] ?? null;
            if (is_string($artifact) && $artifact !== '') {
                $relPath = preg_replace('#^/?storage/#', '', $artifact);
                if (Storage::disk('public')->exists($relPath) || file_exists(public_path(ltrim($artifact, '/')))) {
                    $annotatedRelative = URL::temporarySignedRoute(
                        'v1.processing.annotated-stream',
                        $expiresAt,
                        ['job' => $job->processing_job_id],
                        absolute: false,
                    );
                    $annotatedUrl = $baseHost . $annotatedRelative;
                }
            }
        }

        return response()->json([
            'data' => [
                'media_asset_id' => $asset->media_asset_id,
                'file_name' => $asset->file_name,
                'file_type' => $asset->file_type,
                'mime_type' => $asset->mime_type,
                'source_available' => $sourceAvailable,
                'stream_url' => $sourceAvailable ? $baseHost . $streamRelative : null,
                'annotated_url' => $annotatedUrl,
                'processing_job_id' => $processingJobId,
                'expires_at' => $expiresAt->toIso8601String(),
            ],
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
