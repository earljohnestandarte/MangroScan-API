<?php

namespace App\Services\Site;

use App\Exceptions\WorkflowConflictException;
use App\Models\SurveyMission;
use App\Models\SurveySite;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

class SurveySiteDeleteService
{
    public function __construct(
        private readonly AuditLogger $auditLogger
    ) {}

    public function delete(
        SurveySite $site,
        User $actor,
        ?string $ip,
        ?string $agent,
        ?string $requestId
    ): void {
        // Enforce business invariant: Cannot delete site with active/planned survey missions
        $hasActiveMissions = SurveyMission::query()
            ->where('site_id', $site->site_id)
            ->whereIn('mission_status', ['planned', 'in_progress'])
            ->exists();

        if ($hasActiveMissions) {
            throw new WorkflowConflictException(
                'Cannot delete site with active or planned survey missions.',
                ['site_id' => $site->site_id]
            );
        }

        DB::transaction(function () use ($site, $actor, $ip, $agent, $requestId) {
            $oldValues = [
                'site_id' => $site->site_id,
                'organization_id' => $site->organization_id,
                'site_name' => $site->site_name,
                'site_code' => $site->site_code,
                'status' => $site->status,
                'area_hectares' => $site->area_hectares,
            ];

            $site->delete();

            $this->auditLogger->record(
                action: 'site.delete',
                tableName: 'survey_sites',
                recordId: $site->site_id,
                userId: $actor->user_id,
                oldValues: $oldValues,
                newValues: [
                    'is_deleted' => true,
                    'deleted_at' => (string) $site->deleted_at,
                ],
                ipAddress: $ip,
                userAgent: $agent,
                requestId: $requestId
            );
        });
    }
}
