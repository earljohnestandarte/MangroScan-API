<?php

namespace App\Http\Controllers\Api\V1\Upload;

use App\Http\Controllers\Controller;
use App\Http\Requests\Upload\ImageUploadRequest;
use App\Services\Upload\ImageUploadService;
use Illuminate\Http\JsonResponse;

class ImageUploadController extends Controller
{
    public function __invoke(ImageUploadRequest $request, ImageUploadService $uploadService): JsonResponse
    {
        $file = $request->file('image');
        $type = (string) $request->input('type', 'drone');

        $result = $uploadService->storeImage($file, $type);

        return response()->json([
            'data' => $result,
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ], 201);
    }
}
