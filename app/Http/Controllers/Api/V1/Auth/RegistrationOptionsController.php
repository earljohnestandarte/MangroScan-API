<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\Role;
use Database\Seeders\RbacSeedData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class RegistrationOptionsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $input = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:20'],
        ]);
        $organizationsQuery = Organization::query()->where('status', 'active')
            ->orderBy('organization_name')->orderBy('organization_id');

        if ($request->hasAny(['q', 'limit'])) {
            $term = Str::lower(trim($input['q'] ?? ''));
            if ($term !== '') {
                $pattern = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $organizationsQuery->whereRaw("LOWER(organization_name) LIKE ? ESCAPE '!'", [$pattern]);
            }
            $organizationsQuery->limit($input['limit'] ?? 20);
        }

        $organizations = $organizationsQuery->get(['organization_id', 'organization_name', 'organization_type']);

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
