<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\PasswordResetRequest;
use App\Services\Auth\AccountActivationService;
use Illuminate\Http\Response;

class AccountActivateController extends Controller
{
    // [AUTH-09] Confirm email and set the initial password for a newly provisioned account.
    public function __invoke(PasswordResetRequest $request, AccountActivationService $activations): Response
    {
        $validated = $request->validated();
        $activations->activate(
            email: $validated['email'],
            token: $validated['token'],
            password: $validated['password'],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            requestId: $request->attributes->get('request_id'),
        );

        return response()->noContent();
    }
}
