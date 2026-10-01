<?php

namespace App\Services\Battery;

use App\Models\Battery;
use App\Models\User;

class ScopedBatteryService
{
    public function find(User $actor, string $batteryId): Battery
    {
        return Battery::query()
            ->where('organization_id', $actor->organization_id)
            ->findOrFail($batteryId);
    }
}
