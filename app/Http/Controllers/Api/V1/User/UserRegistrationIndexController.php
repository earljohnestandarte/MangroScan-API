<?php

namespace App\Http\Controllers\Api\V1\User;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserRegistrationResource;
use App\Models\User;
use App\Models\UserRegistrationRequest;
use App\Services\Auth\EffectiveAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class UserRegistrationIndexController extends Controller
{
    public function __invoke(Request $request, EffectiveAccessService $effectiveAccess): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $permissions = $effectiveAccess->rolesAndPermissions($actor)['permissions'];
        $canCrossOrg = in_array('organizations.manage', $permissions, true);
        $input = $request->validate(['q' => ['sometimes', 'nullable', 'string', 'max:120']]);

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

        $term = Str::lower(trim($input['q'] ?? ''));
        if ($term !== '') {
            $pattern = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function ($matches) use ($pattern): void {
                $matches->whereRaw("LOWER(first_name || ' ' || last_name) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(email) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(username) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(requested_department) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereHas('organization', function ($organization) use ($pattern): void {
                        $organization->whereRaw("LOWER(organization_name) LIKE ? ESCAPE '!'", [$pattern]);
                    });
            });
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
