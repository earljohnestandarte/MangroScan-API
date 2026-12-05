<?php

namespace App\Services\Rbac;

use App\Models\RefreshToken;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserRoleReplacementService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  list<string>  $roleIds
     * @return Collection<int, Role>
     *
     * @throws ValidationException
     */
    public function replace(
        User $actor,
        User $target,
        array $roleIds,
        ?string $ipAddress,
        ?string $userAgent,
        ?string $requestId,
    ): Collection {
        $roles = Role::query()
            ->whereIn('role_id', $roleIds)
            ->where(function ($query) use ($target): void {
                $query
                    ->whereNull('organization_id')
                    ->orWhere('organization_id', $target->organization_id);
            })
            ->orderBy('role_name')
            ->orderBy('role_id')
            ->get();

        if ($roles->count() !== count($roleIds)) {
            throw ValidationException::withMessages([
                'role_ids' => ['One or more roles are unavailable for the target user.'],
            ]);
        }

        return DB::transaction(function () use (
            $actor,
            $target,
            $roles,
            $ipAddress,
            $userAgent,
            $requestId,
        ): Collection {
            $oldRoleIds = $target->roles()
                ->orderBy('roles.role_id')
                ->pluck('roles.role_id')
                ->all();
            $newRoleIds = $roles->pluck('role_id')->sort()->values()->all();
            $oldRoles = $target->roles()->get();
            $oldRoleCodes = $oldRoles->pluck('role_code')->sort()->values()->all();
            $newRoleCodes = $roles->pluck('role_code')->sort()->values()->all();
            $oldRoleNames = $oldRoles->pluck('role_name')->sort()->values()->all();
            $newRoleNames = $roles->pluck('role_name')->sort()->values()->all();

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
                        'role_ids' => ['At least one administrator is required.'],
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

            return $roles;
        });
    }
}
