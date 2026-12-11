<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterUserRequest;
use App\Http\Resources\UserRegistrationResource;
use App\Models\Organization;
use App\Models\User;
use App\Models\UserRegistrationRequest;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RegisterUserController extends Controller
{
    public function __invoke(RegisterUserRequest $request, AuditLogger $auditLogger): JsonResponse
    {
        $validated = $request->validated();
        $emailLower = Str::lower($validated['email']);
        $usernameLower = Str::lower($validated['username']);
        $password = Hash::make($validated['password']);

        $registration = DB::transaction(function () use ($request, $auditLogger, $validated, $emailLower, $usernameLower, $password): UserRegistrationRequest {
            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['membership:email:'.$emailLower]);
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['membership:username:'.$usernameLower]);
            }
            if (! Organization::query()->where('status', 'active')->sharedLock()->find($validated['organization_id'])) {
                throw ValidationException::withMessages(['organization_id' => ['Select an active organization.']]);
            }

            if (User::withTrashed()->whereRaw('LOWER(email) = ?', [$emailLower])->exists()
                || UserRegistrationRequest::query()->where('status', 'pending')->whereRaw('LOWER(email) = ?', [$emailLower])->exists()) {
                throw ValidationException::withMessages(['email' => ['Email already registered.']]);
            }
            if (User::withTrashed()->whereRaw('LOWER(username) = ?', [$usernameLower])->exists()
                || UserRegistrationRequest::query()->where('status', 'pending')->whereRaw('LOWER(username) = ?', [$usernameLower])->exists()) {
                throw ValidationException::withMessages(['username' => ['Username already exists.']]);
            }

            $registration = UserRegistrationRequest::query()->create([
                'organization_id' => $validated['organization_id'],
                'first_name' => $validated['first_name'],
                'middle_name' => $validated['middle_name'] ?? null,
                'last_name' => $validated['last_name'],
                'username' => $validated['username'],
                'email' => $emailLower,
                'password' => $password,
                'requested_role_code' => $validated['role_code'],
                'requested_department' => $validated['department'],
                'position_title' => $validated['position_title'] ?? null,
                'status' => 'pending',
            ]);

            $auditLogger->record(
                action: 'user.registration.submit',
                tableName: 'user_registration_requests',
                recordId: $registration->registration_id,
                userId: null,
                oldValues: null,
                newValues: [
                    'organization_id' => $registration->organization_id,
                    'username' => $registration->username,
                    'email' => $registration->email,
                    'requested_role_code' => $registration->requested_role_code,
                    'requested_department' => $registration->requested_department,
                    'status' => 'pending',
                ],
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
                requestId: $request->attributes->get('request_id'),
            );

            return $registration;
        });
        $registration->load('organization');

        return response()->json([
            'data' => (new UserRegistrationResource($registration))->resolve($request),
            'meta' => [
                'message' => 'Registration submitted. Your account is pending administrator approval.',
                'request_id' => $request->attributes->get('request_id'),
            ],
        ], 201);
    }
}
