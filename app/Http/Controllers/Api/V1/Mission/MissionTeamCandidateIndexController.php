<?php

namespace App\Http\Controllers\Api\V1\Mission;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MissionTeamCandidateIndexController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $users = User::query()
            ->where('organization_id', $actor->organization_id)
            ->where('status', 'active')
            ->with(['roles' => fn ($query) => $query->whereNull('roles.organization_id')->orWhere('roles.organization_id', $actor->organization_id)])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('user_id')
            ->get();

        return response()->json([
            'data' => $users->map(fn (User $user): array => [
                'user_id' => $user->user_id,
                'name' => trim(implode(' ', array_filter([$user->first_name, $user->middle_name, $user->last_name]))) ?: $user->email,
                'email' => $user->email,
                'roles' => $user->roles->map(fn ($role): array => [
                    'code' => $role->role_code,
                    'name' => $role->role_name,
                ])->values()->all(),
            ])->values()->all(),
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }
}