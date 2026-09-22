<?php

namespace App\Services\Upload;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImageUploadService
{
    /**
     * Resolves a relative storage path (e.g. /uploads/drones/file.webp)
     * to a fully qualified URL using the configured storage base URL.
     */
    public static function resolveUrl(?string $relativePath): ?string
    {
        if ($relativePath === null || trim($relativePath) === '') {
            return null;
        }

        $trimmed = trim($relativePath);

        // If it's already an absolute HTTP/HTTPS URL, return as-is
        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://') || str_starts_with($trimmed, 'blob:') || str_starts_with($trimmed, 'data:')) {
            return $trimmed;
        }

        $baseUrl = config('filesystems.storage_base_url')
            ?: (env('STORAGE_BASE_URL')
                ?: (env('FILE_SERVER_URL')
                    ?: rtrim(config('app.url', 'http://localhost:8000'), '/').'/storage'));

        // Strip leading slash from relative path and any leading /storage prefix if already present
        $cleanPath = ltrim($trimmed, '/');
        if (str_starts_with($cleanPath, 'storage/')) {
            $cleanPath = substr($cleanPath, 8);
        }

        return rtrim($baseUrl, '/').'/'.$cleanPath;
    }

    /**
     * Store an uploaded image and return storage metadata.
     *
     * @return array{
     *     file_path: string,
     *     url: string,
     *     file_name: string,
     *     mime_type: string,
     *     size_bytes: int
     * }
     */
    public function storeImage(UploadedFile $file, string $type = 'drone'): array
    {
        $normalizedType = match ($type) {
            'profile', 'avatar', 'user' => 'profile',
            default => 'drone',
        };

        $directory = $normalizedType === 'profile' ? 'uploads/profiles' : 'uploads/drones';
        $prefix = $normalizedType === 'profile' ? 'avatar-' : 'drone-';

        $extension = Str::lower($file->getClientOriginalExtension());
        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $extension = $file->guessExtension() ?: 'jpg';
        }

        $filename = $prefix.Str::uuid().'.'.$extension;

        // Store file onto public disk
        Storage::disk('public')->putFileAs($directory, $file, $filename);

        $relativePath = '/'.$directory.'/'.$filename;
        $resolvedUrl = self::resolveUrl($relativePath);

        return [
            'file_path' => $relativePath,
            'url' => $resolvedUrl,
            'file_name' => $filename,
            'mime_type' => $file->getMimeType() ?: 'image/'.$extension,
            'size_bytes' => $file->getSize() ?: 0,
        ];
    }
}
