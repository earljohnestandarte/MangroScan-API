<?php

namespace App\Services\User;

use App\Models\Role;
use App\Models\User;
use App\Models\UserRegistrationRequest;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UserCreationService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function create(
        User $actor,
        string $organizationId,
        array $data,
        ?string $ipAddress,
        ?string $userAgent,
        ?string $requestId,
    ): User {
        $roles = Role::query()
            ->whereIn('role_id', $data['roles'])
            ->where(function ($query) use ($organizationId): void {
                $query
                    ->whereNull('organization_id')
                    ->orWhere('organization_id', $organizationId);
            })
            ->orderBy('role_name')
            ->get();

        if ($roles->count() !== count($data['roles'])) {
            throw ValidationException::withMessages([
                'roles' => ['Invalid role.'],
            ]);
        }

        $normalizedEmail = Str::lower((string) $data['email']);
        if (User::withTrashed()->whereRaw('LOWER(email) = ?', [$normalizedEmail])->exists()
            || UserRegistrationRequest::query()
                ->where('status', 'pending')
                ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                ->exists()) {
            throw ValidationException::withMessages([
                'email' => ['Email already registered.'],
            ]);
        }

        $requestedUsername = isset($data['username']) && is_string($data['username']) && trim($data['username']) !== ''
            ? trim($data['username'])
            : null;

        if ($requestedUsername !== null) {
            $lowerUsername = Str::lower($requestedUsername);
            if (User::withTrashed()->whereRaw('LOWER(username) = ?', [$lowerUsername])->exists()
                || UserRegistrationRequest::query()
                    ->where('status', 'pending')
                    ->whereRaw('LOWER(username) = ?', [$lowerUsername])
                    ->exists()) {
                throw ValidationException::withMessages([
                    'username' => ['Username already exists.'],
                ]);
            }
            $username = $requestedUsername;
        } else {
            $base = Str::slug(Str::before($normalizedEmail, '@'), '_') ?: 'user';
            $base = substr($base, 0, 60);
            $candidate = $base;
            $suffix = 1;
            while (User::withTrashed()->whereRaw('LOWER(username) = ?', [Str::lower($candidate)])->exists()) {
                $candidate = $base.'_'.$suffix++;
            }
            $username = $candidate;
        }

        $plainPassword = isset($data['password']) && is_string($data['password']) && $data['password'] !== ''
            ? $data['password']
            : null;

        return DB::transaction(function () use (
            $actor,
            $organizationId,
            $data,
            $username,
            $plainPassword,
            $roles,
            $ipAddress,
            $userAgent,
            $requestId,
        ): User {
            $user = User::query()->create([
                'organization_id' => $organizationId,
                'first_name' => $data['first_name'],
                'middle_name' => $data['middle_name'] ?? null,
                'last_name' => $data['last_name'],
                'username' => $username,
                'position_title' => $data['position_title'] ?? null,
                'department' => $data['department'],
                'email' => $data['email'],
                'password' => $plainPassword !== null ? Hash::make($plainPassword) : Str::password(64),
                'status' => 'active',
            ]);
            if ($plainPassword !== null) {
                $user->email_verified_at = now();
                $user->save();
            }

            $roleIds = $roles->pluck('role_id')->all();
            $user->roles()->sync($roleIds);

            $this->auditLogger->record(
                action: 'user.create',
                tableName: 'users',
                recordId: $user->user_id,
                userId: $actor->user_id,
                oldValues: null,
                newValues: [
                    'organization_id' => $organizationId,
                    'first_name' => $user->first_name,
                    'last_name' => $user->last_name,
                    'username' => $user->username,
                    'position_title' => $user->position_title,
                    'department' => $user->department,
                    'email' => $user->email,
                    'status' => $user->status,
                ],
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                requestId: $requestId,
            );
            $this->auditLogger->record(
                action: 'role.assign',
                tableName: 'user_roles',
                recordId: $user->user_id,
                userId: $actor->user_id,
                oldValues: null,
                newValues: ['role_ids' => $roleIds],
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                requestId: $requestId,
            );

            return $user->refresh()->load('roles');
        });
    }
}
