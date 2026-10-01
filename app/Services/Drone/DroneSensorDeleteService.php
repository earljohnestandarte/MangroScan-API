<?php

namespace App\Services\Drone;

use App\Exceptions\WorkflowConflictException;
use App\Models\DroneSensor;
use App\Models\FlightSession;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

class DroneSensorDeleteService
{
    public function __construct(
        private readonly AuditLogger $auditLogger
    ) {}

    public function delete(
        DroneSensor $sensor,
        User $actor,
        ?string $ip,
        ?string $agent,
        ?string $requestId
    ): void {
        $hasActiveFlight = FlightSession::query()
            ->where('drone_id', $sensor->drone_id)
            ->whereIn('flight_status', ['pending', 'in_flight'])
            ->exists();

        if ($hasActiveFlight) {
            throw new WorkflowConflictException(
                'Cannot delete sensor attached to a drone with active or pending flights.',
                ['sensor_id' => $sensor->sensor_id]
            );
        }

        DB::transaction(function () use ($sensor, $actor, $ip, $agent, $requestId) {
            $oldValues = [
                'sensor_id' => $sensor->sensor_id,
                'drone_id' => $sensor->drone_id,
                'sensor_name' => $sensor->sensor_name,
                'sensor_type' => $sensor->sensor_type,
                'status' => $sensor->status,
            ];

            $sensor->delete();

            $this->auditLogger->record(
                action: 'sensor.delete',
                tableName: 'drone_sensors',
                recordId: $sensor->sensor_id,
                userId: $actor->user_id,
                oldValues: $oldValues,
                newValues: [
                    'is_deleted' => true,
                    'deleted_at' => (string) $sensor->deleted_at,
                ],
                ipAddress: $ip,
                userAgent: $agent,
                requestId: $requestId
            );
        });
    }
}
