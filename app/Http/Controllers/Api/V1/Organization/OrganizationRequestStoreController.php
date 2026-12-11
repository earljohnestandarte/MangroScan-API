<?php

namespace App\Http\Controllers\Api\V1\Organization;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\OrganizationRequestStoreRequest;
use App\Http\Resources\OrganizationRequestResource;
use App\Services\Organization\OrganizationRequestService;
use Illuminate\Http\JsonResponse;

class OrganizationRequestStoreController extends Controller
{
    public function __invoke(OrganizationRequestStoreRequest $request, OrganizationRequestService $applications): JsonResponse
    {
        $organizationRequest = $applications->submit($request->validated());

        return response()->json([
            'data' => (new OrganizationRequestResource($organizationRequest))->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ], 201);
    }
}
