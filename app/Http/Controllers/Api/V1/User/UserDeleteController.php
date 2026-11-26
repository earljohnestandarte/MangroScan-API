<?php

namespace App\Http\Controllers\Api\V1\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\User\ScopedUserService;
use App\Services\User\UserDeleteService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UserDeleteController extends Controller
{
    // [USR-07] Soft-delete one user within the authorized organization scope.
    public function __invoke(
        Request $request,
        string $user,
        ScopedUserService $users,
        UserDeleteService $userDelete,
    ): Response {
        /** @var User $actor */
        $actor = $request->user();
        $target = $users->find($actor, $user);

        $userDelete->delete(
            actor: $actor,
            authorizedTarget: $target,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            requestId: $request->attributes->get('request_id'),
        );

        return response()->noContent();
    }
}
