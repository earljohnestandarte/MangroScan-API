<?php

namespace App\Providers;

use App\Contracts\Ai\AiInferenceClient;
use App\Contracts\Export\PrivateDownloadUrlIssuer as ExportPrivateDownloadUrlIssuer;
use App\Contracts\Media\PrivateDownloadUrlIssuer as MediaPrivateDownloadUrlIssuer;
use App\Contracts\Media\PrivateObjectInspector;
use App\Contracts\Media\PrivateUploadUrlIssuer;
use App\Models\PersonalAccessToken;
use App\Services\Ai\HttpAiInferenceClient;
use App\Services\Export\FilesystemPrivateDownloadUrlIssuer as FilesystemExportPrivateDownloadUrlIssuer;
use App\Services\Media\FilesystemPrivateDownloadUrlIssuer as FilesystemMediaPrivateDownloadUrlIssuer;
use App\Services\Media\FilesystemPrivateObjectInspector;
use App\Services\Media\FilesystemPrivateUploadUrlIssuer;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AiInferenceClient::class, HttpAiInferenceClient::class);
        $this->app->bind(ExportPrivateDownloadUrlIssuer::class, FilesystemExportPrivateDownloadUrlIssuer::class);
        $this->app->bind(PrivateUploadUrlIssuer::class, FilesystemPrivateUploadUrlIssuer::class);
        $this->app->bind(MediaPrivateDownloadUrlIssuer::class, FilesystemMediaPrivateDownloadUrlIssuer::class);
        $this->app->bind(PrivateObjectInspector::class, FilesystemPrivateObjectInspector::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        ResetPassword::createUrlUsing(static function (object $notifiable, string $token): string {
            return rtrim((string) config('mangroscan.web_url'), '/')
                .'/reset-password?token='.rawurlencode($token)
                .'&email='.rawurlencode((string) $notifiable->getEmailForPasswordReset());
        });

        RateLimiter::for('auth.login', function (Request $request): Limit {
            $email = Str::lower((string) $request->input('email'));

            return Limit::perMinute(max(
                1,
                (int) config('mangroscan.auth.login_attempts_per_minute'),
            ))
                ->by($email.'|'.$request->ip());
        });

        RateLimiter::for('auth.authenticated', function (Request $request): Limit {
            return Limit::perMinute(max(
                1,
                (int) config('mangroscan.auth.authenticated_requests_per_minute'),
            ))
                ->by(($request->user()?->getAuthIdentifier() ?? 'guest').'|'.$request->ip());
        });

        RateLimiter::for('spatial.read', function (Request $request): Limit {
            return Limit::perMinute(600)
                ->by(($request->user()?->getAuthIdentifier() ?? 'guest').'|spatial|'.$request->ip());
        });

        // Override Laravel's local receiver to stream the body instead of reading it into a string.
        $this->app->booted(function (): void {
            if ($this->app->routesAreCached()) {
                return;
            }

            Route::put('storage/{path}', function (Request $request, string $path) {
                abort_unless($request->boolean('upload') && $request->hasValidRelativeSignature(), 403);
                abort_if(str_contains($path, '..'), 404);
                @set_time_limit(0);

                $stream = $request->getContent(true);
                abort_unless(is_resource($stream), 400, 'Unable to open upload stream.');

                $disk = Storage::disk('local');
                $directory = dirname($path);
                if ($directory !== '.' && $directory !== '') {
                    $disk->makeDirectory($directory);
                }

                $targetPath = $disk->path($path);
                $contentRange = trim((string) $request->header('Content-Range', ''));

                if ($contentRange !== '') {
                    abort_unless(
                        preg_match('/^bytes\s+(\d+)-(\d+)\/(\d+)$/i', $contentRange, $matches) === 1,
                        400,
                        'Malformed Content-Range header.',
                    );
                    $start = (int) $matches[1];
                    $end = (int) $matches[2];
                    $total = (int) $matches[3];
                    abort_unless($start >= 0 && $end >= $start && $total > $end, 400, 'Invalid Content-Range bounds.');

                    $partialPath = $targetPath.'.chunks';
                    $out = @fopen($partialPath, 'c+b');
                    abort_unless(is_resource($out), 503, 'Private storage could not open chunk buffer.');

                    $copied = 0;
                    try {
                        abort_unless(@fseek($out, $start) === 0, 503, 'Failed seeking chunk offset.');
                        while (! feof($stream)) {
                            $chunk = fread($stream, 1048576);
                            if ($chunk === false) {
                                abort(503, 'Failed reading upload chunk stream.');
                            }
                            if ($chunk !== '') {
                                $written = fwrite($out, $chunk);
                                if ($written === false || $written !== strlen($chunk)) {
                                    abort(503, 'Failed writing upload chunk.');
                                }
                                $copied += $written;
                            }
                        }
                        fflush($out);
                    } finally {
                        fclose($out);
                        fclose($stream);
                    }

                    $expectedLen = $end - $start + 1;
                    abort_unless($copied === $expectedLen, 400, 'Uploaded chunk length mismatch.');

                    clearstatcache(true, $partialPath);
                    if ($end + 1 === $total && filesize($partialPath) === $total) {
                        if (is_file($targetPath)) {
                            @unlink($targetPath);
                        }
                        abort_unless(@rename($partialPath, $targetPath), 503, 'Private storage could not finalize the chunked upload.');
                    }

                    return response()->noContent()
                        ->header('Access-Control-Allow-Origin', '*')
                        ->header('Access-Control-Allow-Headers', '*');
                }

                $tempPath = $targetPath.'.part.'.bin2hex(random_bytes(6));
                $out = @fopen($tempPath, 'wb');
                abort_unless(is_resource($out), 503, 'Private storage could not store the file.');

                try {
                    while (! feof($stream)) {
                        $chunk = fread($stream, 1048576);
                        if ($chunk === false) {
                            abort(503, 'Failed reading upload stream.');
                        }
                        if ($chunk !== '') {
                            $written = fwrite($out, $chunk);
                            if ($written === false || $written !== strlen($chunk)) {
                                abort(503, 'Failed writing upload stream to private storage.');
                            }
                        }
                    }
                    fflush($out);
                    fclose($out);
                    $out = null;
                    if (is_file($targetPath)) {
                        @unlink($targetPath);
                    }
                    abort_unless(@rename($tempPath, $targetPath), 503, 'Private storage could not finalize the uploaded file.');
                } finally {
                    if (is_resource($out)) {
                        fclose($out);
                    }
                    if (is_file($tempPath)) {
                        @unlink($tempPath);
                    }
                    fclose($stream);
                }

                return response()->noContent()->header('Access-Control-Allow-Origin', '*');
            })->where('path', '.*')->name('storage.local.upload');
        });
    }
}
