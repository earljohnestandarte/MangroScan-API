<?php

namespace App\Http\Controllers\Api\V1\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\UserUpdateRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\EffectiveAccessService;
use App\Services\User\ScopedUserService;
use App\Services\User\UserUpdateService;
use Illuminate\Http\JsonResponse;
use Throwable;

class UserUpdateController extends Controller
{
    // [USR-04] Update a scoped safe profile with immutable before/after evidence.
    public function __invoke(
        UserUpdateRequest $request,
        string $user,
        ScopedUserService $scopedUsers,
        UserUpdateService $userUpdate,
        EffectiveAccessService $effectiveAccess,
        AuditLogger $auditLogger,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $target = $scopedUsers->find($actor, $user);
        $permissions = $effectiveAccess->rolesAndPermissions($actor)['permissions'];

        if ($actor->user_id !== $target->user_id && ! in_array('users.manage', $permissions, true)) {
            return response()->json([
                'error' => [
                    'code' => 'FORBIDDEN',
                    'message' => 'You are not authorized to perform this action.',
                    'details' => ['required_permission' => 'users.manage'],
                    'request_id' => $request->attributes->get('request_id'),
                ],
            ], 403);
        }

        $validated = $request->validated();
        if (array_key_exists('roles', $validated) && ! in_array('roles.manage', $permissions, true)) {
            try {
                $auditLogger->record(
                    action: 'access.denied',
                    tableName: 'user_roles',
                    recordId: $target->user_id,
                    userId: $actor->user_id,
                    oldValues: null,
                    newValues: [
                        'required_permission' => 'roles.manage',
                        'outcome' => 'denied',
                        'target_user_id' => $target->user_id,
                    ],
                    ipAddress: $request->ip(),
                    userAgent: $request->userAgent(),
                    requestId: $request->attributes->get('request_id'),
                );
            } catch (Throwable) {
                // Keep 403 response deterministic.
            }

            return response()->json([
                'error' => [
                    'code' => 'FORBIDDEN',
                    'message' => 'You are not authorized to perform this action.',
                    'details' => ['required_permission' => 'roles.manage'],
                    'request_id' => $request->attributes->get('request_id'),
                ],
            ], 403);
        }

        $target = $userUpdate->update(
            actor: $actor,
            authorizedTarget: $target,
            data: $validated,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            requestId: $request->attributes->get('request_id'),
        );

        return response()->json([
            'data' => (new UserResource($target))->resolve($request),
            'meta' => ['request_id' => $request->attributes->get('request_id')],
        ]);
    }
}
