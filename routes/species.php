<?php

use App\Http\Controllers\Api\V1\Species\SpeciesReferenceController;
use App\Http\Middleware\EnsureActiveIdentity;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', EnsureActiveIdentity::class, 'permission:results.read', 'throttle:auth.authenticated'])
    ->prefix('species')->group(function (): void {
        Route::get('/', [SpeciesReferenceController::class, 'index']);
        Route::get('/{species}', [SpeciesReferenceController::class, 'show'])->whereUuid('species');
        Route::middleware('permission:species.manage')->group(function (): void {
            Route::post('/', [SpeciesReferenceController::class, 'store']);
            Route::patch('/{species}', [SpeciesReferenceController::class, 'update'])->whereUuid('species');
            Route::delete('/{species}', [SpeciesReferenceController::class, 'destroy'])->whereUuid('species');
        });
    });
