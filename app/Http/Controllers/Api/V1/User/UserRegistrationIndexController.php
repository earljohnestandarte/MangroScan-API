<?php

namespace App\Http\Controllers\Api\V1\User;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserRegistrationResource;
use App\Models\User;
use App\Models\UserRegistrationRequest;
use App\Services\Auth\EffectiveAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserRegistrationIndexController extends Controller
{
    public function __invoke(Request $request, EffectiveAccessService $effectiveAccess): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $permissions = $effectiveAccess->rolesAndPermissions($actor)['permissions'];
        $canCrossOrg = in_array('organizations.manage', $permissions, true);

        $query = UserRegistrationRequest::query()
            ->with(['organization', 'reviewer'])
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'approved' THEN 1 ELSE 2 END")
            ->orderByDesc('created_at');

        if (! $canCrossOrg) {
            $query->where('organization_id', $actor->organization_id);
        } elseif ($request->filled('org_id')) {
            $query->where('organization_id', $request->string('org_id')->toString());
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        $items = $query->limit(100)->get();

        return response()->json([
            'data' => UserRegistrationResource::collection($items)->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
