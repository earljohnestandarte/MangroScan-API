<?php

namespace App\Http\Controllers\Api\V1\Media;

use App\Http\Controllers\Controller;
use App\Models\MediaAsset;
use App\Support\Media\MediaRangeResponder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class MediaStreamController extends Controller
{
    /**
     * Serve raw tenant media via a relative HMAC-signed preview link with bounded HTTP byte-range support
     * so browser <img> and <video> players can seek directly to detection timestamps.
     */
    public function __invoke(Request $request, string $media): Response
    {
        if (! $request->hasValidRelativeSignature()) {
            abort(403, 'Invalid or expired media preview signature.');
        }

        $asset = MediaAsset::query()
            ->whereHas('flight.mission.site')
            ->findOrFail($media);

        $disk = $asset->storage_disk ?? (string) config('mangroscan.media.disk', 'local');
        if (! Storage::disk($disk)->exists($asset->storage_key)) {
            return response()->json(['message' => 'Media file not found on storage disk.'], 404);
        }

        $fullPath = Storage::disk($disk)->path($asset->storage_key);
        $mime = $asset->mime_type ?: 'application/octet-stream';

        return MediaRangeResponder::stream($request, $fullPath, $mime);
    }
}
