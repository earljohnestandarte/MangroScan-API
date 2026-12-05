<?php

namespace App\Services\Media;

use App\Contracts\Media\PrivateObjectInspector;
use App\Exceptions\DownstreamServiceException;
use App\Exceptions\WorkflowConflictException;
use Illuminate\Support\Facades\Storage;
use Throwable;

class FilesystemPrivateObjectInspector implements PrivateObjectInspector
{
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
            $captureLocation = null;
            try {
                $hash = hash_init('sha256');
                $sample = '';
                $maxInspectBytes = ImageUploadPolicy::INSPECTION_LIMIT;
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
                    // Check JPEG framing even for small files, then decode when the pixel count permits.
                    if ($validImage) {
                        if ($detectedMime === 'image/jpeg' && ! str_ends_with(rtrim($sample, "\0"), "\xFF\xD9")) {
                            $validImage = false;
                        } elseif (($imgInfo[0] * $imgInfo[1]) <= 12_000_000
                            && function_exists('imagecreatefromstring') && in_array($detectedMime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                            $decoded = @imagecreatefromstring($sample);
                            if ($decoded === false) {
                                $validImage = false;
                            } else {
                                imagedestroy($decoded);
                            }
                        }
                    }
                    if ($validImage && in_array($detectedMime, ['image/jpeg', 'image/tiff'], true)) {
                        $captureLocation = $this->exifLocation($sample);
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
            'capture_location' => $captureLocation,
        ];
    }

    /** @return array{type:'Point', coordinates:array{float,float}}|null */
    private function exifLocation(string $image): ?array
    {
        if (! function_exists('exif_read_data')) {
            return null;
        }

        $stream = fopen('php://memory', 'w+b');
        if ($stream === false) {
            return null;
        }

        try {
            fwrite($stream, $image);
            rewind($stream);
            $gps = @exif_read_data($stream, 'GPS', true)['GPS'] ?? [];
        } finally {
            fclose($stream);
        }

        $lat = $this->gpsDegrees($gps['GPSLatitude'] ?? null, $gps['GPSLatitudeRef'] ?? null, 'N', 'S', 90);
        $lng = $this->gpsDegrees($gps['GPSLongitude'] ?? null, $gps['GPSLongitudeRef'] ?? null, 'E', 'W', 180);

        return $lat === null || $lng === null ? null : ['type' => 'Point', 'coordinates' => [$lng, $lat]];
    }

    private function gpsDegrees(mixed $parts, mixed $reference, string $positive, string $negative, int $max): ?float
    {
        if (! is_array($parts) || count($parts) !== 3 || ! in_array($reference, [$positive, $negative], true)) {
            return null;
        }

        $values = [];
        foreach ($parts as $part) {
            [$numerator, $denominator] = array_pad(explode('/', (string) $part, 2), 2, '1');
            if (! is_numeric($numerator) || ! is_numeric($denominator) || (float) $denominator <= 0 || (float) $numerator < 0) {
                return null;
            }
            $values[] = (float) $numerator / (float) $denominator;
        }

        [$degrees, $minutes, $seconds] = $values;
        $decimal = $degrees + $minutes / 60 + $seconds / 3600;
        if (! is_finite($decimal) || $decimal > $max || $minutes >= 60 || $seconds >= 60) {
            return null;
        }

        return $reference === $negative && $decimal !== 0.0 ? -$decimal : $decimal;
    }
}
