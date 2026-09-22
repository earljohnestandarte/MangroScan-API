<?php

namespace App\Http\Controllers\Api\V1\Organization;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrganizationRequestResource;
use App\Models\OrganizationRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrganizationRequestRejectController extends Controller
{
    public function __invoke(Request $request, string $id): JsonResponse
    {
        /** @var OrganizationRequest $organizationRequest */
        $organizationRequest = OrganizationRequest::findOrFail($id);

        if ($organizationRequest->status !== 'pending') {
            return response()->json([
                'error' => [
                    'code' => 'INVALID_STATUS',
                    'message' => 'Only pending organization requests can be rejected.',
                ],
            ], 422);
        }

        $validated = $request->validate([
            'rejection_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $organizationRequest->update([
            'status' => 'rejected',
            'rejection_reason' => $validated['rejection_reason'] ?? null,
            'reviewed_by' => $request->user()?->user_id,
            'reviewed_at' => now(),
        ]);

        return response()->json([
            'data' => (new OrganizationRequestResource($organizationRequest))->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
