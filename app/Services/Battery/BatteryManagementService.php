<?php

namespace App\Services\Battery;

use App\Exceptions\WorkflowConflictException;
use App\Models\Battery;
use App\Models\BatteryUsage;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BatteryManagementService
{
    private const FILLABLE_FIELDS = [
        'battery_code',
        'battery_type',
        'capacity_mah',
        'voltage',
        'status',
    ];

    public function __construct(
        private readonly AuditLogger $auditLogger
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(
        User $actor,
        array $data,
        ?string $ip,
        ?string $agent,
        ?string $requestId
    ): Battery {
        return DB::transaction(function () use ($actor, $data, $ip, $agent, $requestId): Battery {
            $battery = new Battery;
            $battery->battery_id = (string) Str::uuid();
            $battery->organization_id = $actor->organization_id;
            $battery->fill(Arr::only($data, self::FILLABLE_FIELDS));

            if (! isset($data['status'])) {
                $battery->status = 'available';
            }

            $battery->save();

            $this->auditLogger->record(
                action: 'battery.create',
                tableName: 'batteries',
                recordId: $battery->battery_id,
                userId: $actor->user_id,
                oldValues: null,
                newValues: [
                    'battery_id' => $battery->battery_id,
                    'battery_code' => $battery->battery_code,
                    'battery_type' => $battery->battery_type,
                    'status' => $battery->status,
                ],
                ipAddress: $ip,
                userAgent: $agent,
                requestId: $requestId
            );

            return $battery;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        User $actor,
        Battery $battery,
        array $data,
        ?string $ip,
        ?string $agent,
        ?string $requestId
    ): Battery {
        return DB::transaction(function () use ($actor, $battery, $data, $ip, $agent, $requestId): Battery {
            $locked = Battery::query()->lockForUpdate()->findOrFail($battery->battery_id);

            $oldValues = [
                'battery_id' => $locked->battery_id,
                'battery_code' => $locked->battery_code,
                'battery_type' => $locked->battery_type,
                'capacity_mah' => $locked->capacity_mah,
                'voltage' => $locked->voltage,
                'status' => $locked->status,
            ];

            $locked->fill(Arr::only($data, self::FILLABLE_FIELDS))->save();

            $this->auditLogger->record(
                action: 'battery.update',
                tableName: 'batteries',
                recordId: $locked->battery_id,
                userId: $actor->user_id,
                oldValues: $oldValues,
                newValues: [
                    'battery_id' => $locked->battery_id,
                    'battery_code' => $locked->battery_code,
                    'battery_type' => $locked->battery_type,
                    'capacity_mah' => $locked->capacity_mah,
                    'voltage' => $locked->voltage,
                    'status' => $locked->status,
                ],
                ipAddress: $ip,
                userAgent: $agent,
                requestId: $requestId
            );

            return $locked;
        });
    }

    public function delete(
        Battery $battery,
        User $actor,
        ?string $ip,
        ?string $agent,
        ?string $requestId
    ): void {
        if ($battery->status === 'in_use') {
            throw new WorkflowConflictException(
                'Cannot delete a battery that is currently in use.',
                ['battery_id' => $battery->battery_id, 'status' => $battery->status]
            );
        }

        $hasActiveFlight = BatteryUsage::query()
            ->where('battery_id', $battery->battery_id)
            ->whereHas('flight', function ($query) {
                $query->whereIn('flight_status', ['pending', 'in_flight']);
            })
            ->exists();

        if ($hasActiveFlight) {
            throw new WorkflowConflictException(
                'Cannot delete battery linked to an active or pending flight session.',
                ['battery_id' => $battery->battery_id]
            );
        }

        DB::transaction(function () use ($battery, $actor, $ip, $agent, $requestId) {
            $oldValues = [
                'battery_id' => $battery->battery_id,
                'battery_code' => $battery->battery_code,
                'status' => $battery->status,
            ];

            $battery->delete();

            $this->auditLogger->record(
                action: 'battery.delete',
                tableName: 'batteries',
                recordId: $battery->battery_id,
                userId: $actor->user_id,
                oldValues: $oldValues,
                newValues: [
                    'is_deleted' => true,
                    'deleted_at' => (string) $battery->deleted_at,
                ],
                ipAddress: $ip,
                userAgent: $agent,
                requestId: $requestId
            );
        });
    }
}
