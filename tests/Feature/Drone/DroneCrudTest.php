<?php

namespace Tests\Feature\Drone;

use App\Models\Drone;
use App\Models\DroneSensor;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DroneCrudTest extends TestCase
{
    use RefreshDatabase;

    private function createActorWithPermissions(array $permissionCodes): User
    {
        $org = Organization::query()->create([
            'organization_id' => (string) Str::uuid(),
            'organization_name' => 'Drone Org '.Str::random(4),
            'status' => 'active',
        ]);

        $role = Role::query()->create([
            'role_id' => (string) Str::uuid(),
            'organization_id' => $org->organization_id,
            'role_name' => 'Drone Manager '.Str::random(4),
            'role_code' => 'DRONE_ROLE_'.Str::upper(Str::random(6)),
            'is_system_role' => false,
        ]);

        foreach ($permissionCodes as $code) {
            $permission = Permission::query()->firstOrCreate(
                ['permission_code' => $code],
                ['permission_name' => ucwords(str_replace('.', ' ', $code)), 'description' => 'Test permission']
            );
            $role->permissions()->attach($permission->permission_id);
        }

        $user = User::query()->create([
            'user_id' => (string) Str::uuid(),
            'organization_id' => $org->organization_id,
            'first_name' => 'Drone',
            'last_name' => 'Operator',
            'email' => 'drone-op-'.Str::random(6).'@mangroscan.test',
            'password' => bcrypt('secret123'),
            'status' => 'active',
        ]);

        $user->roles()->attach($role->role_id);
        Sanctum::actingAs($user, ['*']);

        return $user;
    }

    public function test_it_replaces_drone_record(): void
    {
        $user = $this->createActorWithPermissions(['drones.manage', 'drones.read']);

        $drone = Drone::query()->create([
            'drone_id' => (string) Str::uuid(),
            'organization_id' => $user->organization_id,
            'drone_name' => 'Matrice 300 RTK',
            'model' => 'M300',
            'serial_number' => 'SN-M300-001',
            'status' => 'available',
        ]);

        $response = $this->putJson('/api/v1/drones/'.$drone->drone_id, [
            'drone_name' => 'Matrice 350 RTK',
            'model' => 'M350',
            'serial_number' => 'SN-M350-001',
            'status' => 'maintenance',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.drone_name', 'Matrice 350 RTK')
            ->assertJsonPath('data.model', 'M350')
            ->assertJsonPath('data.status', 'maintenance');
    }

    public function test_it_soft_deletes_drone_record(): void
    {
        $user = $this->createActorWithPermissions(['drones.manage', 'drones.read']);

        $drone = Drone::query()->create([
            'drone_id' => (string) Str::uuid(),
            'organization_id' => $user->organization_id,
            'drone_name' => 'Mavic 3M',
            'serial_number' => 'SN-M3M-001',
            'status' => 'available',
        ]);

        $response = $this->deleteJson('/api/v1/drones/'.$drone->drone_id);
        $response->assertNoContent();

        $raw = DB::table('drones')->where('drone_id', $drone->drone_id)->first();
        $this->assertNotNull($raw);
        $this->assertTrue((bool) $raw->is_deleted);
        $this->assertNotNull($raw->deleted_at);

        $this->getJson('/api/v1/drones/'.$drone->drone_id)->assertNotFound();
    }

    public function test_it_manages_sensor_lifecycle(): void
    {
        $user = $this->createActorWithPermissions(['drones.read', 'sensors.manage']);

        $drone = Drone::query()->create([
            'drone_id' => (string) Str::uuid(),
            'organization_id' => $user->organization_id,
            'drone_name' => 'Matrice 300 RTK',
            'serial_number' => 'SN-M300-SNS',
            'status' => 'available',
        ]);

        $sensor = DroneSensor::query()->create([
            'sensor_id' => (string) Str::uuid(),
            'drone_id' => $drone->drone_id,
            'sensor_name' => 'Zenmuse P1',
            'sensor_type' => 'rgb_camera',
            'calibration_required' => false,
            'status' => 'active',
        ]);

        // SENSOR-03: List attached sensors
        $listRes = $this->getJson('/api/v1/drones/'.$drone->drone_id.'/sensors');
        $listRes->assertOk()->assertJsonCount(1, 'data');

        // SENSOR-04: Show sensor
        $showRes = $this->getJson('/api/v1/sensors/'.$sensor->sensor_id);
        $showRes->assertOk()->assertJsonPath('data.sensor_name', 'Zenmuse P1');

        // SENSOR-05: Replace sensor
        $putRes = $this->putJson('/api/v1/sensors/'.$sensor->sensor_id, [
            'sensor_name' => 'Zenmuse P1 Calibrated',
            'sensor_type' => 'rgb_camera',
            'calibration_required' => true,
            'status' => 'active',
        ]);
        $putRes->assertOk()->assertJsonPath('data.sensor_name', 'Zenmuse P1 Calibrated');

        // SENSOR-06: Delete sensor
        $delRes = $this->deleteJson('/api/v1/sensors/'.$sensor->sensor_id);
        $delRes->assertNoContent();

        $raw = DB::table('drone_sensors')->where('sensor_id', $sensor->sensor_id)->first();
        $this->assertNotNull($raw);
        $this->assertTrue((bool) $raw->is_deleted);

        $this->getJson('/api/v1/sensors/'.$sensor->sensor_id)->assertNotFound();
    }
}
