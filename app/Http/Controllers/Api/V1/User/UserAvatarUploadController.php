<?php

namespace App\Http\Controllers\Api\V1\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\Upload\ImageUploadRequest;
use App\Http\Resources\UserResource;
use App\Services\Auth\EffectiveAccessService;
use App\Services\Upload\ImageUploadService;
use App\Services\User\ScopedUserService;
use App\Services\User\UserUpdateService;
use Illuminate\Http\JsonResponse;

class UserAvatarUploadController extends Controller
{
    public function __invoke(
        ImageUploadRequest $request,
        string $user,
        ScopedUserService $scopedUsers,
        UserUpdateService $userUpdate,
        ImageUploadService $uploadService,
        EffectiveAccessService $effectiveAccess,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $target = $scopedUsers->find($actor, $user);

        if ($actor->user_id !== $target->user_id) {
            $permissions = $effectiveAccess->rolesAndPermissions($actor)['permissions'];
            if (! in_array('users.manage', $permissions, true)) {
                return response()->json([
                    'error' => [
                        'code' => 'FORBIDDEN',
                        'message' => 'Action requires users.manage permission.',
                        'details' => ['required_permission' => 'users.manage'],
                    ],
                ], 403);
            }
        }

        $file = $request->file('image');
        $uploaded = $uploadService->storeImage($file, 'profile');

        $updated = $userUpdate->update(
            actor: $actor,
            authorizedTarget: $target,
            data: ['avatar_path' => $uploaded['file_path']],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            requestId: $request->attributes->get('request_id'),
        );

        return response()->json([
            'data' => (new UserResource($updated))->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
                'upload' => $uploaded,
            ],
        ], 200);
    }
}
