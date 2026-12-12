<?php

namespace App\Services\Flight;

use App\Exceptions\WorkflowConflictException;
use App\Models\Drone;
use App\Models\FlightSession;
use App\Models\SurveyMission;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Mission\MissionCoverage;
use App\Services\Notification\NotificationDispatcherService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FlightCreationService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly NotificationDispatcherService $notifications,
        private readonly FlightWaypointReplacementService $waypoints,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(
        User $actor,
        SurveyMission $mission,
        array $data,
        ?string $ipAddress,
        ?string $userAgent,
        ?string $requestId,
    ): FlightSession {
        return DB::transaction(function () use (
            $actor,
            $mission,
            $data,
            $ipAddress,
            $userAgent,
            $requestId,
        ): FlightSession {
            $currentMission = SurveyMission::query()
                ->lockForUpdate()
                ->findOrFail($mission->mission_id);

            if ($currentMission->mission_status !== 'planned') {
                throw new WorkflowConflictException(
                    'Flights can only be staged for a planned mission. Approval is required before the mission starts.',
                    [
                        'current_status' => $currentMission->mission_status,
                        'approved' => $currentMission->approved_by !== null,
                    ],
                );
            }

            $mode = $data['flight_mode'] ?? 'autonomous';
            $route = $data['waypoints'] ?? [];
            if ($mode === 'manual' && $route !== []) {
                throw ValidationException::withMessages(['waypoints' => ['Submit ordered waypoints only for an autonomous plan.']]);
            }
            if ($mode === 'autonomous' && ($currentMission->planned_coverage !== null || isset($data['waypoints']))) {
                MissionCoverage::validateRoute($currentMission->site_id, $currentMission->planned_coverage, $route);
            }

            $drone = Drone::query()
                ->where('organization_id', $actor->organization_id)
                ->lockForUpdate()
                ->find($data['drone_id']);

            if (! $drone instanceof Drone) {
                throw (new ModelNotFoundException)->setModel(Drone::class, [$data['drone_id']]);
            }

            if ($drone->status !== 'available') {
                throw new WorkflowConflictException(
                    'The selected drone is not available for flight planning.',
                    ['drone_id' => $drone->drone_id, 'current_status' => $drone->status],
                );
            }

            $pilot = User::query()
                ->where('organization_id', $actor->organization_id)
                ->lockForUpdate()
                ->find($data['pilot_user_id']);

            if (! $pilot instanceof User) {
                throw (new ModelNotFoundException)->setModel(User::class, [$data['pilot_user_id']]);
            }

            if (! $pilot->isActive()) {
                throw new WorkflowConflictException(
                    'The selected pilot is not active.',
                    ['pilot_user_id' => $pilot->user_id],
                );
            }

            $flight = FlightSession::query()->create([
                'mission_id' => $currentMission->mission_id,
                'drone_id' => $drone->drone_id,
                'pilot_user_id' => $pilot->user_id,
                'flight_code' => $data['flight_code'],
                'flight_mode' => $mode,
                'planned_altitude_meters' => $data['planned_altitude_meters'] ?? null,
                'notes' => $data['notes'] ?? null,
                'flight_status' => 'planned',
                'quality_status' => 'pending',
            ]);

            if ($route !== []) {
                $this->waypoints->replace($actor, $flight, $route, $ipAddress, $userAgent, $requestId);
            }

            $this->auditLogger->record(
                action: 'flight.create',
                tableName: 'flight_sessions',
                recordId: $flight->flight_session_id,
                userId: $actor->user_id,
                oldValues: null,
                newValues: $flight->only([
                    'flight_session_id',
                    'mission_id',
                    'drone_id',
                    'pilot_user_id',
                    'flight_code',
                    'flight_mode',
                    'planned_altitude_meters',
                    'flight_status',
                    'quality_status',
                    'notes',
                ]),
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                requestId: $requestId,
            );

            $this->notifications->notify(
                userId: $pilot->user_id,
                type: 'flight_assigned',
                title: "Assigned to flight {$flight->flight_code}",
                message: "You have been assigned as pilot for flight {$flight->flight_code} in mission {$currentMission->mission_code} ({$currentMission->mission_title}).",
            );

            return $flight->refresh();
        });
    }
}
