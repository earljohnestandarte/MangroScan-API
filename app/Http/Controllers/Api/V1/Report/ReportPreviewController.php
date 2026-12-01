<?php

namespace App\Http\Controllers\Api\V1\Report;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Report\ReportDetailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportPreviewController extends Controller
{
    public function __invoke(Request $request, string $report, ReportDetailService $details): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        return response()->json(['data' => $details->preview($actor, $report)]);
    }
}
