<?php

namespace App\Http\Controllers\Api\V1\Organization;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrganizationRequestResource;
use App\Models\Organization;
use App\Models\OrganizationRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrganizationRequestApproveController extends Controller
{
    public function __invoke(Request $request, string $id): JsonResponse
    {
        /** @var OrganizationRequest $organizationRequest */
        $organizationRequest = OrganizationRequest::findOrFail($id);

        if ($organizationRequest->status !== 'pending') {
            return response()->json([
                'error' => [
                    'code' => 'INVALID_STATUS',
                    'message' => 'Only pending organization requests can be approved.',
                ],
            ], 422);
        }

        $organization = Organization::create([
            'organization_name' => $organizationRequest->organization_name,
            'organization_type' => $organizationRequest->organization_type,
            'contact_email' => $organizationRequest->contact_email,
            'contact_number' => $organizationRequest->contact_phone,
            'address' => $organizationRequest->address,
            'status' => 'active',
        ]);

        $organizationRequest->update([
            'status' => 'approved',
            'reviewed_by' => $request->user()?->user_id,
            'reviewed_at' => now(),
            'created_organization_id' => $organization->organization_id,
        ]);

        return response()->json([
            'data' => (new OrganizationRequestResource($organizationRequest))->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
