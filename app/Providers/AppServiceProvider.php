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
                @set_time_limit(0);

                $stream = $request->getContent(true);
                abort_unless(is_resource($stream), 400, 'Unable to open upload stream.');
                try {
                    $stored = Storage::disk('local')->put($path, $stream);
                    abort_unless($stored, 503, 'Private storage could not store the file.');
                } finally {
                    fclose($stream);
                }

                return response()->noContent()->header('Access-Control-Allow-Origin', '*');
            })->where('path', '.*')->name('storage.local.upload');
        });
    }
}
