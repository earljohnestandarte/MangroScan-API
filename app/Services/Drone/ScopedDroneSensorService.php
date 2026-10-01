<?php

namespace App\Services\Drone;

use App\Models\DroneSensor;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class ScopedDroneSensorService
{
    public function find(User $actor, string $sensorId): DroneSensor
    {
        return DroneSensor::query()
            ->whereHas('drone', function ($query) use ($actor): void {
                $query->where('organization_id', $actor->organization_id);
            })
            ->findOrFail($sensorId);
    }

    /**
     * @return Collection<int, DroneSensor>
     */
    public function listForDrone(User $actor, string $droneId): Collection
    {
        return DroneSensor::query()
            ->where('drone_id', $droneId)
            ->whereHas('drone', function ($query) use ($actor): void {
                $query->where('organization_id', $actor->organization_id);
            })
            ->orderBy('sensor_name')
            ->get();
    }
}
