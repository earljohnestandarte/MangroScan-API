<?php

use App\Http\Controllers\Api\V1\Species\SpeciesReferenceController;
use App\Http\Controllers\Api\V1\Species\SpeciesPhotoController;
use App\Http\Middleware\EnsureActiveIdentity;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', EnsureActiveIdentity::class, 'permission:results.read', 'throttle:auth.authenticated'])
    ->prefix('species')->group(function (): void {
        Route::get('/', [SpeciesReferenceController::class, 'index']);
        Route::get('/{species}', [SpeciesReferenceController::class, 'show'])->whereUuid('species');
        Route::get('/{species}/photos', [SpeciesPhotoController::class, 'index'])->whereUuid('species');
        Route::get('/{species}/photos/{photo}/file', [SpeciesPhotoController::class, 'file'])->whereUuid(['species', 'photo']);
        Route::middleware('permission:species.manage')->group(function (): void {
            Route::post('/', [SpeciesReferenceController::class, 'store']);
            Route::patch('/{species}', [SpeciesReferenceController::class, 'update'])->whereUuid('species');
            Route::delete('/{species}', [SpeciesReferenceController::class, 'destroy'])->whereUuid('species');
            Route::post('/{species}/photos', [SpeciesPhotoController::class, 'save'])->whereUuid('species');
            Route::match(['post', 'patch'], '/{species}/photos/{photo}', [SpeciesPhotoController::class, 'save'])->whereUuid(['species', 'photo']);
            Route::delete('/{species}/photos/{photo}', [SpeciesPhotoController::class, 'destroy'])->whereUuid(['species', 'photo']);
        });
    });
