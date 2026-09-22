<?php

namespace App\Http\Controllers\Api\V1\Organization;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\OrganizationRequestStoreRequest;
use App\Http\Resources\OrganizationRequestResource;
use App\Models\OrganizationRequest;
use Illuminate\Http\JsonResponse;

class OrganizationRequestStoreController extends Controller
{
    public function __invoke(OrganizationRequestStoreRequest $request): JsonResponse
    {
        $organizationRequest = OrganizationRequest::create($request->validated());

        return response()->json([
            'data' => (new OrganizationRequestResource($organizationRequest))->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ], 201);
    }
}
