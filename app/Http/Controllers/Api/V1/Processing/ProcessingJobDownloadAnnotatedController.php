<?php

namespace App\Http\Controllers\Api\V1\Processing;

use App\Http\Controllers\Controller;
use App\Models\ProcessingJob;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class ProcessingJobDownloadAnnotatedController extends Controller
{
    public function __invoke(Request $request, string $job): BinaryFileResponse|Response
    {
        /** @var User|null $actor */
        $actor = $request->user();

        // Support authentication via token query parameter (useful for direct browser link downloads)
        if (! $actor && $request->filled('token')) {
            $token = \Laravel\Sanctum\PersonalAccessToken::findToken($request->query('token'));
            if ($token) {
                $actor = $token->tokenable;
            }
        }

        $query = ProcessingJob::query();
        if ($actor && $actor->organization_id) {
            $query->whereHas('mission.site', function (Builder $b) use ($actor): void {
                $b->where('organization_id', $actor->organization_id);
            });
        }

        $processingJob = $query->findOrFail($job);

        $summary = $processingJob->output_summary ?? [];
        $artifact = $summary['annotated_artifact'] ?? null;

        if (! $artifact || ! is_string($artifact)) {
            return response()->json(['message' => 'No annotated artifact available for this job.'], 404);
        }

        $relPath = preg_replace('#^/?storage/#', '', $artifact);
        $fullPath = Storage::disk('public')->path($relPath);

        if (! file_exists($fullPath)) {
            $altPath = public_path(ltrim($artifact, '/'));
            if (file_exists($altPath)) {
                $fullPath = $altPath;
            } else {
                return response()->json(['message' => 'Annotated file not found on disk.'], 404);
            }
        }

        $extension = pathinfo($fullPath, PATHINFO_EXTENSION) ?: 'mp4';
        $downloadName = 'annotated-' . ($processingJob->mission?->mission_code ?? 'job') . '-' . substr($processingJob->processing_job_id, 0, 8) . '.' . $extension;
        $mime = $extension === 'mp4' ? 'video/mp4' : ($extension === 'jpg' || $extension === 'jpeg' ? 'image/jpeg' : 'application/octet-stream');

        if ($request->boolean('stream') || $request->query('disposition') === 'inline') {
            return response()->file($fullPath, [
                'Content-Type' => $mime,
                'Access-Control-Allow-Origin' => '*',
                'Accept-Ranges' => 'bytes',
            ]);
        }

        return response()->download($fullPath, $downloadName, [
            'Content-Type' => $mime,
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Expose-Headers' => 'Content-Disposition',
        ]);
    }
}
