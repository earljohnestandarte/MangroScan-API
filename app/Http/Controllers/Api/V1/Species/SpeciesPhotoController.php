<?php

namespace App\Http\Controllers\Api\V1\Species;

use App\Http\Controllers\Controller;
use App\Http\Requests\Species\SpeciesPhotoRequest;
use App\Models\MangroveSpecies;
use App\Services\Species\SpeciesPhotos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SpeciesPhotoController extends Controller
{
    public function index(Request $request, string $species, SpeciesPhotos $photos): JsonResponse
    {
        $record = MangroveSpecies::query()->findOrFail($species);
        $gallery = $photos->gallery($record->species_id);

        return response()->json([
            'data' => array_values(array_map(fn ($photo) => $photos->present($record->species_id, $photo), $gallery['photos'])),
            'meta' => ['cover_photo_id' => $gallery['cover_photo_id'], 'request_id' => $request->attributes->get('request_id')],
        ]);
    }

    public function file(string $species, string $photo, SpeciesPhotos $photos): BinaryFileResponse
    {
        $record = MangroveSpecies::query()->findOrFail($species);
        [$path, $mime] = $photos->file($record->species_id, $photo);

        return response()->file($path, ['Content-Type' => $mime, 'Cache-Control' => 'private, no-cache', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function save(SpeciesPhotoRequest $request, SpeciesPhotos $photos, string $species, ?string $photo = null): JsonResponse
    {
        $data = $photos->mutate($species, $photo, $photo === null ? 'create' : 'update', $request->validated(), $request->file('image'), $request);

        return response()->json([
            'data' => $photos->present($species, $data),
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ], $photo === null ? 201 : 200);
    }

    public function destroy(Request $request, string $species, string $photo, SpeciesPhotos $photos): JsonResponse
    {
        $photos->mutate($species, $photo, 'delete', [], null, $request);

        return response()->json(['data' => ['photo_id' => $photo], 'meta' => ['request_id' => $request->attributes->get('request_id')]]);
    }
}
