<?php

namespace App\Http\Controllers\Api\V1\Share;

use App\Http\Controllers\Controller;
use App\Models\ShareLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShareLinkDeleteController extends Controller
{
    public function __invoke(Request $request, string $id): JsonResponse
    {
        /** @var ShareLink $shareLink */
        $shareLink = ShareLink::findOrFail($id);
        $shareLink->delete();

        return response()->json([
            'data' => [
                'deleted' => true,
                'share_link_id' => $id,
            ],
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
