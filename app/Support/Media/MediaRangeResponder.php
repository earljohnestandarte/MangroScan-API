<?php

namespace App\Support\Media;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class MediaRangeResponder
{
    private const MAX_CHUNK_BYTES = 2097152; // 2 MiB per chunk keeps single-threaded servers responsive.

    public static function stream(Request $request, string $fullPath, string $mime): BinaryFileResponse|StreamedResponse|Response
    {
        $size = filesize($fullPath);
        if ($size === false) {
            return response()->json(['message' => 'Unable to read media file size.'], 500);
        }

        $headers = [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=300',
            'Accept-Ranges' => 'bytes',
            'Access-Control-Allow-Origin' => '*',
        ];

        $isLargeVideo = str_starts_with($mime, 'video/') && $size > self::MAX_CHUNK_BYTES;
        $rangeHeader = $request->header('Range');

        if (! $isLargeVideo && ! $rangeHeader) {
            return response()->file($fullPath, $headers);
        }

        $start = 0;
        $end = min($size - 1, self::MAX_CHUNK_BYTES - 1);

        if (is_string($rangeHeader) && preg_match('/bytes=(\d*)-(\d*)/i', $rangeHeader, $matches)) {
            $rawStart = $matches[1];
            $rawEnd = $matches[2];

            if ($rawStart === '' && $rawEnd !== '') {
                $suffixLength = (int) $rawEnd;
                $start = max(0, $size - $suffixLength);
                $end = $size - 1;
            } else {
                $start = $rawStart !== '' ? (int) $rawStart : 0;
                $end = $rawEnd !== ''
                    ? min($size - 1, (int) $rawEnd)
                    : min($size - 1, $start + self::MAX_CHUNK_BYTES - 1);
            }

            if ($start >= $size || $start > $end) {
                return response('', 416, [
                    'Content-Range' => "bytes */{$size}",
                    'Access-Control-Allow-Origin' => '*',
                ]);
            }
        }

        $length = $end - $start + 1;

        return response()->stream(function () use ($fullPath, $start, $length): void {
            $handle = fopen($fullPath, 'rb');
            if ($handle === false) {
                return;
            }
            try {
                fseek($handle, $start);
                $remaining = $length;
                while ($remaining > 0 && ! feof($handle)) {
                    $readSize = min(65536, $remaining);
                    $buffer = fread($handle, $readSize);
                    if ($buffer === false || $buffer === '') {
                        break;
                    }
                    echo $buffer;
                    flush();
                    $remaining -= strlen($buffer);
                }
            } finally {
                fclose($handle);
            }
        }, 206, array_merge($headers, [
            'Content-Length' => (string) $length,
            'Content-Range' => "bytes {$start}-{$end}/{$size}",
        ]));
    }
}
