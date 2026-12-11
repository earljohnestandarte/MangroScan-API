<?php

namespace App\Http\Controllers\Api\V1\User;

use App\Exceptions\WorkflowConflictException;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserRegistrationResource;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRegistrationRequest;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\EffectiveAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UserRegistrationApproveController extends Controller
{
    public function __invoke(
        Request $request,
        string $registration,
        EffectiveAccessService $effectiveAccess,
        AuditLogger $auditLogger,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $permissions = $effectiveAccess->rolesAndPermissions($actor)['permissions'];
        $canCrossOrg = in_array('organizations.manage', $permissions, true);
        $canGrantAdmin = $canCrossOrg && in_array('roles.manage', $permissions, true);

        $validated = $request->validate([
            'role_code' => ['sometimes', 'required', 'string', 'in:researcher,environmental_specialist,drone_operator,system_administrator'],
            'department' => ['sometimes', 'required', 'string', 'max:120'],
        ], [
            'role_code.required' => 'This field is required.',
            'role_code.in' => 'Invalid role.',
            'department.required' => 'This field is required.',
        ]);

        $record = DB::transaction(function () use ($request, $registration, $actor, $canCrossOrg, $canGrantAdmin, $validated, $auditLogger): UserRegistrationRequest {
            $req = UserRegistrationRequest::query()
                ->lockForUpdate()
                ->findOrFail($registration);

            if (! $canCrossOrg && $req->organization_id !== $actor->organization_id) {
                abort(404);
            }

            $roleCode = trim((string) ($validated['role_code'] ?? $req->requested_role_code));
            $department = trim((string) ($validated['department'] ?? $req->requested_department));
            if ($roleCode === 'system_administrator' && ! $canGrantAdmin) {
                abort(403);
            }
            if ($req->status === 'approved' && $roleCode === $req->requested_role_code && $department === $req->requested_department) {
                return $req->load(['organization', 'reviewer']);
            }
            if ($req->status !== 'pending') {
                throw new WorkflowConflictException(
                    'Only pending user registrations can be approved.',
                    ['status' => $req->status],
                );
            }

            if (! Organization::query()->where('status', 'active')->sharedLock()->find($req->organization_id)) {
                throw new WorkflowConflictException('This organization is no longer accepting membership requests.');
            }

            if ($roleCode === '' || $department === '') {
                throw ValidationException::withMessages([
                    'role_code' => $roleCode === '' ? ['This field is required.'] : [],
                    'department' => $department === '' ? ['This field is required.'] : [],
                ]);
            }

            $role = Role::query()
                ->where('role_code', $roleCode)
                ->where(function ($query) use ($req): void {
                    $query
                        ->where('organization_id', $req->organization_id)
                        ->orWhereNull('organization_id');
                })
                ->orderByRaw('CASE WHEN organization_id IS NOT NULL THEN 0 ELSE 1 END')
                ->first();

            if (! $role instanceof Role) {
                throw ValidationException::withMessages([
                    'role_code' => ['Invalid role.'],
                ]);
            }

            $emailLower = Str::lower($req->email);
            $usernameLower = Str::lower($req->username);

            if (User::withTrashed()->whereRaw('LOWER(email) = ?', [$emailLower])->exists()) {
                throw new WorkflowConflictException('Email already registered.', ['email' => $req->email]);
            }
            if (User::withTrashed()->whereRaw('LOWER(username) = ?', [$usernameLower])->exists()) {
                throw new WorkflowConflictException('Username already exists.', ['username' => $req->username]);
            }

            $user = new User([
                'organization_id' => $req->organization_id,
                'first_name' => $req->first_name,
                'middle_name' => $req->middle_name,
                'last_name' => $req->last_name,
                'username' => $req->username,
                'position_title' => $req->position_title ?: $role->role_name,
                'department' => $department,
                'email' => $emailLower,
                'status' => 'active',
            ]);
            $user->password = $req->password;
            $user->email_verified_at = now();
            $user->save();

            $user->roles()->sync([$role->role_id]);

            $req->update([
                'requested_role_code' => $roleCode,
                'requested_department' => $department,
                'status' => 'approved',
                'reviewed_by' => $actor->user_id,
                'reviewed_at' => now('UTC'),
                'created_user_id' => $user->user_id,
            ]);

            $auditLogger->record(
                action: 'user.create',
                tableName: 'users',
                recordId: $user->user_id,
                userId: $actor->user_id,
                oldValues: null,
                newValues: [
                    'organization_id' => $user->organization_id,
                    'first_name' => $user->first_name,
                    'last_name' => $user->last_name,
                    'username' => $user->username,
                    'department' => $user->department,
                    'email' => $user->email,
                    'status' => 'active',
                    'source_registration_id' => $req->registration_id,
                ],
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
                requestId: $request->attributes->get('request_id'),
            );

            $auditLogger->record(
                action: 'role.assign',
                tableName: 'user_roles',
                recordId: $user->user_id,
                userId: $actor->user_id,
                oldValues: null,
                newValues: ['role_ids' => [$role->role_id]],
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
                requestId: $request->attributes->get('request_id'),
            );

            $auditLogger->record(
                action: 'user.registration.approve',
                tableName: 'user_registration_requests',
                recordId: $req->registration_id,
                userId: $actor->user_id,
                oldValues: ['status' => 'pending'],
                newValues: [
                    'status' => 'approved',
                    'created_user_id' => $user->user_id,
                    'role_code' => $roleCode,
                    'department' => $department,
                ],
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
                requestId: $request->attributes->get('request_id'),
            );

            return $req->refresh()->load(['organization', 'reviewer']);
        });

        return response()->json([
            'data' => (new UserRegistrationResource($record))->resolve($request),
            'meta' => [
                'request_id' => $request->attributes->get('request_id'),
            ],
        ]);
    }
}
