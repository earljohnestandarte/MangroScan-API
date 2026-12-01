<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Role;
use Database\Seeders\RbacSeedData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RegistrationOptionsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $organizations = Organization::query()
            ->whereNull('deleted_at')
            ->where('status', 'active')
            ->orderBy('organization_name')
            ->get(['organization_id', 'organization_name', 'organization_type']);

        $roles = Role::query()
            ->whereIn('role_code', ['researcher', 'environmental_specialist', 'drone_operator'])
            ->select(['role_code', 'role_name', 'description'])
            ->distinct()
            ->orderBy('role_name')
            ->get()
            ->unique('role_code')
            ->values();

        return response()->json([
            'data' => [
                'organizations' => $organizations,
                'roles' => $roles,
                'departments' => RbacSeedData::DEPARTMENTS,
            ],
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
