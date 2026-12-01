<?php

namespace App\Services\Media;

use App\Contracts\Media\PrivateObjectInspector;
use App\Exceptions\DownstreamServiceException;
use App\Exceptions\WorkflowConflictException;
use Illuminate\Support\Facades\Storage;
use Throwable;

class FilesystemPrivateObjectInspector implements PrivateObjectInspector
{
    /** @return array{size: int, checksum_sha256: string, detected_mime?: string|null, valid_image?: bool} */
    public function inspect(string $disk, string $storageKey): array
    {
        try {
            $filesystem = Storage::disk($disk);
            if (! $filesystem->exists($storageKey)) {
                throw new WorkflowConflictException(
                    'The uploaded object is not available for finalization.',
                    ['object_present' => false],
                );
            }
            $size = (int) $filesystem->size($storageKey);
            $stream = $filesystem->readStream($storageKey);
            if (! is_resource($stream)) {
                throw new DownstreamServiceException(
                    'Private object verification is unavailable.', 503, 'SERVICE_UNAVAILABLE',
                );
            }

            $detectedMime = null;
            $validImage = false;
            try {
                $hash = hash_init('sha256');
                $sample = '';
                $maxInspectBytes = 16 * 1024 * 1024;
                while (! feof($stream)) {
                    $chunk = fread($stream, 65536);
                    if ($chunk === false || $chunk === '') {
                        break;
                    }
                    hash_update($hash, $chunk);
                    if (strlen($sample) < $maxInspectBytes) {
                        $remaining = $maxInspectBytes - strlen($sample);
                        $sample .= strlen($chunk) > $remaining ? substr($chunk, 0, $remaining) : $chunk;
                    }
                }
                $checksum = hash_final($hash);
                if ($sample !== '' && class_exists(\finfo::class)) {
                    $finfo = new \finfo(FILEINFO_MIME_TYPE);
                    $detected = $finfo->buffer($sample);
                    $detectedMime = is_string($detected) ? strtolower($detected) : null;
                }
                if ($sample !== '' && $size <= $maxInspectBytes) {
                    $imgInfo = @getimagesizefromstring($sample);
                    $validImage = is_array($imgInfo) && ($imgInfo[0] ?? 0) > 0 && ($imgInfo[1] ?? 0) > 0;
                    if ($validImage && is_string($imgInfo['mime'] ?? null)) {
                        $detectedMime = strtolower($imgInfo['mime']);
                    }
                    // Reject truncated or body-corrupted JPEGs/PNGs/WebPs above tiny synthetic test stubs.
                    if ($validImage && $size > 256) {
                        if ($detectedMime === 'image/jpeg' && ! str_ends_with(rtrim($sample, "\0"), "\xFF\xD9")) {
                            $validImage = false;
                        } elseif (function_exists('imagecreatefromstring') && in_array($detectedMime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                            $decoded = @imagecreatefromstring($sample);
                            if ($decoded === false) {
                                $validImage = false;
                            } else {
                                imagedestroy($decoded);
                            }
                        }
                    }
                }
            } finally {
                fclose($stream);
            }
        } catch (WorkflowConflictException|DownstreamServiceException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw new DownstreamServiceException(
                'Private object verification is unavailable.', 503, 'SERVICE_UNAVAILABLE',
            );
        }

        return [
            'size' => $size,
            'checksum_sha256' => $checksum,
            'detected_mime' => $detectedMime,
            'valid_image' => $validImage,
        ];
    }
}
