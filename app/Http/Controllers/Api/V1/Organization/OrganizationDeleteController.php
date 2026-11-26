<?php

namespace App\Http\Controllers\Api\V1\Organization;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Organization\OrganizationDeleteService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class OrganizationDeleteController extends Controller
{
    // [ORG-05] Soft-delete an organization with immutable audit evidence.
    public function __invoke(
        Request $request,
        string $organization,
        OrganizationDeleteService $organizationDelete,
    ): Response {
        /** @var User $actor */
        $actor = $request->user();

        $organizationDelete->delete(
            actor: $actor,
            organizationId: $organization,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            requestId: $request->attributes->get('request_id'),
        );

        return response()->noContent();
    }
}
