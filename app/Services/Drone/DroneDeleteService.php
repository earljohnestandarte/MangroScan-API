<?php

namespace App\Services\Drone;

use App\Exceptions\WorkflowConflictException;
use App\Models\Drone;
use App\Models\FlightSession;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

class DroneDeleteService
{
    public function __construct(
        private readonly AuditLogger $auditLogger
    ) {}

    public function delete(
        Drone $drone,
        User $actor,
        ?string $ip,
        ?string $agent,
        ?string $requestId
    ): void {
        $hasActiveFlights = FlightSession::query()
            ->where('drone_id', $drone->drone_id)
            ->whereIn('flight_status', ['pending', 'in_flight'])
            ->exists();

        if ($hasActiveFlights) {
            throw new WorkflowConflictException(
                'Cannot delete drone with active or pending flight sessions.',
                ['drone_id' => $drone->drone_id]
            );
        }

        DB::transaction(function () use ($drone, $actor, $ip, $agent, $requestId) {
            $oldValues = [
                'drone_id' => $drone->drone_id,
                'drone_name' => $drone->drone_name,
                'model' => $drone->model,
                'serial_number' => $drone->serial_number,
                'status' => $drone->status,
            ];

            $drone->delete();

            $this->auditLogger->record(
                action: 'drone.delete',
                tableName: 'drones',
                recordId: $drone->drone_id,
                userId: $actor->user_id,
                oldValues: $oldValues,
                newValues: [
                    'is_deleted' => true,
                    'deleted_at' => (string) $drone->deleted_at,
                ],
                ipAddress: $ip,
                userAgent: $agent,
                requestId: $requestId
            );
        });
    }
}
