<?php

namespace App\Http\Controllers\Api\V1\Setting;

use App\Http\Controllers\Controller;
use App\Services\Setting\RuntimeConfigService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RuntimeSettingController extends Controller
{
    public function __invoke(Request $request, RuntimeConfigService $runtimeConfig): JsonResponse
    {
        return response()->json([
            'data' => $runtimeConfig->snapshot(),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
