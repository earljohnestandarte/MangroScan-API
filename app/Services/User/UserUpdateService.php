<?php

namespace App\Services\User;

use App\Exceptions\WorkflowConflictException;
use App\Models\RefreshToken;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UserUpdateService
{
    /** @var list<string> */
    private const EDITABLE_FIELDS = [
        'first_name',
        'middle_name',
        'last_name',
        'username',
        'position_title',
        'department',
        'avatar_path',
        'email',
    ];

    /** @var list<string> */
    private const AUDIT_FIELDS = [
        'organization_id',
        'first_name',
        'middle_name',
        'last_name',
        'username',
        'position_title',
        'department',
        'avatar_path',
        'email',
        'status',
    ];

    public function __construct(private readonly AuditLogger $auditLogger) {}

    /** @param array<string, mixed> $data */
    public function update(
        User $actor,
        User $authorizedTarget,
        array $data,
        ?string $ipAddress,
        ?string $userAgent,
        ?string $requestId,
    ): User {
        return DB::transaction(function () use ($actor, $authorizedTarget, $data, $ipAddress, $userAgent, $requestId): User {
            $target = User::query()->lockForUpdate()->findOrFail($authorizedTarget->user_id);

            if (array_key_exists('email', $data)) {
                $this->reserveEmail($target->user_id, (string) $data['email']);
            }

            if (array_key_exists('username', $data) && $data['username'] !== null) {
                $this->reserveUsername($target->user_id, (string) $data['username']);
            }

            $rolesToSync = null;
            if (array_key_exists('roles', $data)) {
                $requestedRoleIds = array_values($data['roles']);
                $rolesToSync = Role::query()
                    ->whereIn('role_id', $requestedRoleIds)
                    ->where(function ($query) use ($target): void {
                        $query
                            ->whereNull('organization_id')
                            ->orWhere('organization_id', $target->organization_id);
                    })
                    ->orderBy('role_name')
                    ->get();

                if ($rolesToSync->count() !== count($requestedRoleIds)) {
                    throw ValidationException::withMessages([
                        'roles' => ['Invalid role.'],
                    ]);
                }
            }

            $oldValues = $target->only(self::AUDIT_FIELDS);
            $target->fill(Arr::only($data, self::EDITABLE_FIELDS));

            $passwordChanged = false;
            if (! empty($data['password']) && is_string($data['password'])) {
                $target->password = Hash::make($data['password']);
                $passwordChanged = true;
            }

            $target->save();
            $target->refresh();

            $this->auditLogger->record(
                action: 'user.update',
                tableName: 'users',
                recordId: $target->user_id,
                userId: $actor->user_id,
                oldValues: $oldValues,
                newValues: $target->only(self::AUDIT_FIELDS),
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                requestId: $requestId,
            );

            if ($rolesToSync !== null) {
                $oldRoleIds = $target->roles()->orderBy('roles.role_id')->pluck('roles.role_id')->all();
                $newRoleIds = $rolesToSync->pluck('role_id')->sort()->values()->all();
                $oldRoles = $target->roles()->get();
                $oldRoleCodes = $oldRoles->pluck('role_code')->sort()->values()->all();
                $newRoleCodes = $rolesToSync->pluck('role_code')->sort()->values()->all();
                $oldRoleNames = $oldRoles->pluck('role_name')->sort()->values()->all();
                $newRoleNames = $rolesToSync->pluck('role_name')->sort()->values()->all();

                $removesLastAdmin = in_array('system_administrator', $oldRoleCodes, true)
                    && ! in_array('system_administrator', $newRoleCodes, true)
                    && $target->status === 'active';
                if ($removesLastAdmin) {
                    if (DB::getDriverName() === 'pgsql') {
                        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['last-administrator']);
                    }
                    $otherAdminExists = User::query()
                        ->whereNull('deleted_at')
                        ->where('status', 'active')
                        ->where('user_id', '<>', $target->user_id)
                        ->whereHas('roles', fn ($query) => $query->where('role_code', 'system_administrator'))
                        ->exists();
                    if (! $otherAdminExists) {
                        throw ValidationException::withMessages([
                            'roles' => ['At least one administrator is required.'],
                        ]);
                    }
                }

                $target->roles()->sync($newRoleIds);

                if ($oldRoleIds !== $newRoleIds) {
                    $target->tokens()->delete();
                    RefreshToken::query()
                        ->where('user_id', $target->user_id)
                        ->whereNull('revoked_at')
                        ->update(['revoked_at' => now('UTC')]);
                }

                $this->auditLogger->record(
                    action: 'role.assign',
                    tableName: 'user_roles',
                    recordId: $target->user_id,
                    userId: $actor->user_id,
                    oldValues: [
                        'role_ids' => $oldRoleIds,
                        'role_codes' => $oldRoleCodes,
                        'role_names' => $oldRoleNames,
                    ],
                    newValues: [
                        'role_ids' => $newRoleIds,
                        'role_codes' => $newRoleCodes,
                        'role_names' => $newRoleNames,
                    ],
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                    requestId: $requestId,
                );
            } elseif ($passwordChanged) {
                $target->tokens()->where('id', '!=', $actor->currentAccessToken()?->getKey())->delete();
            }

            return $rolesToSync !== null ? $target->load('roles') : $target;
        });
    }

    private function reserveEmail(string $userId, string $email): void
    {
        $normalizedEmail = Str::lower($email);

        if (DB::getDriverName() === 'pgsql') {
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                [$normalizedEmail],
            );
        }

        if (User::withTrashed()
            ->where('user_id', '!=', $userId)
            ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
            ->exists()) {
            throw new WorkflowConflictException(
                'Email already registered.',
                ['email' => $email],
            );
        }
    }

    private function reserveUsername(string $userId, string $username): void
    {
        $normalizedUsername = Str::lower($username);

        if (User::withTrashed()
            ->where('user_id', '!=', $userId)
            ->whereRaw('LOWER(username) = ?', [$normalizedUsername])
            ->exists()) {
            throw new WorkflowConflictException(
                'Username already exists.',
                ['username' => $username],
            );
        }
    }
}
