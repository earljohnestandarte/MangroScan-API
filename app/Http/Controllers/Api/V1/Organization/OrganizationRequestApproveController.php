<?php

namespace App\Http\Controllers\Api\V1\Organization;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrganizationRequestResource;
use App\Models\OrganizationRequest;
use App\Services\Organization\OrganizationRequestApprovalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrganizationRequestApproveController extends Controller
{
    public function __invoke(
        Request $request,
        string $id,
        OrganizationRequestApprovalService $approval,
    ): JsonResponse {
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

        $result = $approval->approve(
            organizationRequest: $organizationRequest,
            actor: $request->user(),
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            requestId: $request->attributes->get('request_id'),
        );

        return response()->json([
            'data' => (new OrganizationRequestResource($result['request']))->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
                'provisioned_users' => $result['provisioned_users'],
            ],
        ]);
    }
}
