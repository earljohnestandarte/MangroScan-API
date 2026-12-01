<?php

namespace App\Http\Controllers\Api\V1\Processing;

use App\Http\Controllers\Controller;
use App\Models\ProcessingJob;
use App\Support\Media\MediaRangeResponder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class ProcessingJobAnnotatedStreamController extends Controller
{
    /**
     * Stream an annotated AI processing artifact via relative signed URL for inline evidence viewing.
     */
    public function __invoke(Request $request, string $job): Response
    {
        if (! $request->hasValidRelativeSignature()) {
            abort(403, 'Invalid or expired annotated artifact signature.');
        }

        $processingJob = ProcessingJob::query()->findOrFail($job);
        $artifact = $processingJob->output_summary['annotated_artifact'] ?? null;

        if (! is_string($artifact) || $artifact === '') {
            return response()->json(['message' => 'No annotated artifact available for this job.'], 404);
        }

        $relPath = preg_replace('#^/?storage/#', '', $artifact);
        $fullPath = Storage::disk('public')->path($relPath);
        if (! file_exists($fullPath)) {
            $altPath = public_path(ltrim($artifact, '/'));
            if (! file_exists($altPath)) {
                return response()->json(['message' => 'Annotated artifact not found on disk.'], 404);
            }
            $fullPath = $altPath;
        }

        $extension = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION) ?: 'mp4');
        $mime = match ($extension) {
            'mp4' => 'video/mp4',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'application/octet-stream',
        };

        return MediaRangeResponder::stream($request, $fullPath, $mime);
    }
}
