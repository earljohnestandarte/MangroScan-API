<?php

namespace App\Services\User;

use App\Exceptions\WorkflowConflictException;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class UserDeleteService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function delete(
        User $actor,
        User $authorizedTarget,
        ?string $ipAddress,
        ?string $userAgent,
        ?string $requestId,
    ): void {
        DB::transaction(function () use (
            $actor,
            $authorizedTarget,
            $ipAddress,
            $userAgent,
            $requestId,
        ): void {
            $target = User::query()
                ->with('roles')
                ->lockForUpdate()
                ->findOrFail($authorizedTarget->user_id);

            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['last-administrator']);
            }

            if ($target->user_id === $actor->user_id) {
                $isAdmin = $target->roles->contains(fn ($role): bool => $role->role_code === 'system_administrator');
                if ($isAdmin) {
                    $otherAdminExists = User::query()
                        ->whereNull('deleted_at')
                        ->where('status', 'active')
                        ->where('user_id', '<>', $target->user_id)
                        ->whereHas('roles', fn (Builder $q) => $q->where('role_code', 'system_administrator'))
                        ->exists();

                    if (! $otherAdminExists) {
                        throw new WorkflowConflictException(
                            'At least one administrator is required.',
                            ['user_id' => $target->user_id],
                        );
                    }
                }

                throw new WorkflowConflictException(
                    'You cannot delete your own account.',
                    ['user_id' => $target->user_id],
                );
            }

            $isTargetAdmin = $target->roles->contains(fn ($role): bool => $role->role_code === 'system_administrator');
            if ($isTargetAdmin) {
                $otherAdminExists = User::query()
                    ->whereNull('deleted_at')
                    ->where('status', 'active')
                    ->where('user_id', '<>', $target->user_id)
                    ->whereHas('roles', fn (Builder $q) => $q->where('role_code', 'system_administrator'))
                    ->exists();

                if (! $otherAdminExists) {
                    throw new WorkflowConflictException(
                        'At least one administrator is required.',
                        ['user_id' => $target->user_id],
                    );
                }
            }

            $oldValues = [
                'user_id' => $target->user_id,
                'organization_id' => $target->organization_id,
                'email' => $target->email,
                'status' => $target->status,
            ];

            $target->tokens()->delete();
            RefreshToken::query()
                ->where('user_id', $target->user_id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now('UTC')]);
            $target->delete();

            $this->auditLogger->record(
                action: 'user.delete',
                tableName: 'users',
                recordId: $target->user_id,
                userId: $actor->user_id,
                oldValues: $oldValues,
                newValues: [
                    'deleted_at' => (string) $target->deleted_at,
                ],
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                requestId: $requestId,
            );
        });
    }
}
