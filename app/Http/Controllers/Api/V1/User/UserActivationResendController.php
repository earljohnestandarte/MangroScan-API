<?php

namespace App\Http\Controllers\Api\V1\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\AccountActivationService;
use App\Services\User\ScopedUserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserActivationResendController extends Controller
{
    // [USR-06] Re-issue an account confirmation and password setup email for a pending user.
    public function __invoke(
        Request $request,
        string $user,
        ScopedUserService $scopedUsers,
        AccountActivationService $activations,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $target = $scopedUsers->find($actor, $user);

        $activations->resend(
            user: $target,
            actor: $actor,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            requestId: $request->attributes->get('request_id'),
        );

        return response()->json([
            'data' => [
                'message' => 'Account activation email sent.',
                'user_id' => $target->user_id,
            ],
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ], 202);
    }
}
