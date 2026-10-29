<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::get('/', function () {
    return view('welcome');
});

Route::options('storage/{path}', function () {
    return response('', 200)
        ->header('Access-Control-Allow-Origin', '*')
        ->header('Access-Control-Allow-Methods', 'PUT, GET, OPTIONS')
        ->header('Access-Control-Allow-Headers', '*');
})->where('path', '.*');

Route::put('storage/{path}', function (Request $request, string $path) {
    abort_unless($request->boolean('upload') && $request->hasValidRelativeSignature(), 403);

    $stream = fopen('php://input', 'rb');
    if ($stream) {
        $disk = config('mangroscan.media.disk', 'local');
        Storage::disk($disk)->put($path, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }
        return response()->noContent()
            ->header('Access-Control-Allow-Origin', '*')
            ->header('Access-Control-Allow-Methods', 'PUT, GET, OPTIONS')
            ->header('Access-Control-Allow-Headers', '*');
    }
    abort(400, 'Unable to open upload stream');
})->where('path', '.*')->name('storage.local.upload');

