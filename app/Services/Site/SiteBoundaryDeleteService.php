<?php

namespace App\Services\Site;

use App\Models\SiteBoundary;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

class SiteBoundaryDeleteService
{
    public function __construct(
        private readonly AuditLogger $auditLogger
    ) {}

    public function delete(
        SiteBoundary $boundary,
        User $actor,
        ?string $ip,
        ?string $agent,
        ?string $requestId
    ): void {
        DB::transaction(function () use ($boundary, $actor, $ip, $agent, $requestId) {
            $oldValues = [
                'boundary_id' => $boundary->boundary_id,
                'site_id' => $boundary->site_id,
                'boundary_name' => $boundary->boundary_name,
                'boundary_type' => $boundary->boundary_type,
            ];

            $boundary->delete();

            $this->auditLogger->record(
                action: 'boundary.delete',
                tableName: 'site_boundaries',
                recordId: $boundary->boundary_id,
                userId: $actor->user_id,
                oldValues: $oldValues,
                newValues: [
                    'is_deleted' => true,
                    'deleted_at' => (string) $boundary->deleted_at,
                ],
                ipAddress: $ip,
                userAgent: $agent,
                requestId: $requestId
            );
        });
    }
}
