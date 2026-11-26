<?php

namespace App\Services\Organization;

use App\Exceptions\WorkflowConflictException;
use App\Models\Organization;
use App\Models\OrganizationRequest;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

class OrganizationDeleteService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function delete(
        User $actor,
        string $organizationId,
        ?string $ipAddress,
        ?string $userAgent,
        ?string $requestId,
    ): void {
        DB::transaction(function () use (
            $actor,
            $organizationId,
            $ipAddress,
            $userAgent,
            $requestId,
        ): void {
            $organization = Organization::query()
                ->lockForUpdate()
                ->findOrFail($organizationId);

            if ($organization->organization_id === $actor->organization_id) {
                throw new WorkflowConflictException(
                    'You cannot delete your own organization.',
                    ['organization_id' => $organization->organization_id],
                );
            }

            $oldValues = [
                'organization_id' => $organization->organization_id,
                'organization_name' => $organization->organization_name,
                'organization_type' => $organization->organization_type,
                'status' => $organization->status,
            ];

            $organization->delete();

            OrganizationRequest::query()
                ->where('created_organization_id', $organization->organization_id)
                ->update(['is_deleted' => true]);

            $this->auditLogger->record(
                action: 'organization.delete',
                tableName: 'organizations',
                recordId: $organization->organization_id,
                userId: $actor->user_id,
                oldValues: $oldValues,
                newValues: [
                    'is_deleted' => true,
                    'deleted_at' => (string) $organization->deleted_at,
                ],
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                requestId: $requestId,
            );
        });
    }
}
