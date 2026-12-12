<?php

namespace App\Services\Mission;

use App\Exceptions\WorkflowConflictException;
use App\Models\SurveyMission;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Flight\FlightWaypointReplacementService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MissionUpdateService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly FlightWaypointReplacementService $waypoints,
    ) {}

    /** @param array<string,mixed> $data */
    public function update(SurveyMission $mission, User $actor, array $data, ?string $siteId, ?string $ip, ?string $agent, ?string $requestId): SurveyMission
    {
        if ($siteId !== null) {
            $data['site_id'] = $siteId;
        }
        return DB::transaction(function () use ($mission, $actor, $data, $ip, $agent, $requestId) {
            $mission = SurveyMission::query()->lockForUpdate()->findOrFail($mission->mission_id);
            if ($mission->mission_status !== 'planned') {
                throw new WorkflowConflictException('Only planned missions can be updated.', ['current_status' => $mission->mission_status]);
            }
            $start = array_key_exists('planned_start_at', $data) ? $data['planned_start_at'] : $mission->planned_start_at;
            $end = array_key_exists('planned_end_at', $data) ? $data['planned_end_at'] : $mission->planned_end_at;
            if ($start !== null && $end !== null && Carbon::parse($end)->lt(Carbon::parse($start))) {
                throw ValidationException::withMessages(['planned_end_at' => ['The planned end must be after or equal to the planned start.']]);
            }
            $coverage = $data['planned_coverage'] ?? $mission->planned_coverage;
            if ($coverage !== null && (isset($data['planned_coverage']) || isset($data['site_id']))) {
                $targetSite = $data['site_id'] ?? $mission->site_id;
                MissionCoverage::validate($targetSite, $coverage);
                foreach ($mission->flightSessions()->where('flight_mode', 'autonomous')->get() as $flight) {
                    $route = $this->waypoints->list($flight);
                    if ($route !== []) {
                        MissionCoverage::validateRoute($targetSite, $coverage, $route);
                    }
                }
            }
            $fields = ['site_id', 'mission_code', 'mission_title', 'mission_objective', 'planned_start_at', 'planned_end_at', 'coverage_target_hectares', 'planned_coverage'];
            $old = $mission->only($fields);
            $mission->fill($data)->save();
            $mission->refresh();
            $this->auditLogger->record('mission.update', 'survey_missions', $mission->mission_id, $actor->user_id, $old, $mission->only($fields), $ip, $agent, $requestId);

            return $mission;
        });
    }
}
