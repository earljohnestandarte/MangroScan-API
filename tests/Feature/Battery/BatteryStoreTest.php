<?php

namespace Tests\Feature\Battery;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BatteryStoreTest extends TestCase
{
    use RefreshDatabase;

    private function createActorWithPermissions(array $permissionCodes): User
    {
        $org = Organization::query()->create([
            'organization_id' => (string) Str::uuid(),
            'organization_name' => 'Battery Test Org '.Str::random(4),
            'status' => 'active',
        ]);

        $role = Role::query()->create([
            'role_id' => (string) Str::uuid(),
            'organization_id' => $org->organization_id,
            'role_name' => 'Battery Manager '.Str::random(4),
            'role_code' => 'BAT_ROLE_'.Str::upper(Str::random(6)),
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
            'first_name' => 'Battery',
            'last_name' => 'Tech',
            'email' => 'bat-tech-'.Str::random(6).'@mangroscan.test',
            'password' => bcrypt('secret123'),
            'status' => 'active',
        ]);

        $user->roles()->attach($role->role_id);
        Sanctum::actingAs($user, ['*']);

        return $user;
    }

    public function test_it_registers_new_battery_and_records_audit(): void
    {
        $user = $this->createActorWithPermissions(['batteries.manage', 'batteries.read']);

        $payload = [
            'battery_code' => 'BAT-LIPO-4S-01',
            'battery_type' => 'lipo',
            'capacity_mah' => 5000.00,
            'voltage' => 14.80,
            'status' => 'available',
        ];

        $response = $this->postJson('/api/v1/batteries', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.battery_code', 'BAT-LIPO-4S-01')
            ->assertJsonPath('data.battery_type', 'lipo')
            ->assertJsonPath('data.organization_id', $user->organization_id)
            ->assertJsonPath('data.status', 'available');

        $batteryId = $response->json('data.battery_id');
        $this->assertNotNull($batteryId);

        $this->assertDatabaseHas('batteries', [
            'battery_id' => $batteryId,
            'organization_id' => $user->organization_id,
            'battery_code' => 'BAT-LIPO-4S-01',
            'is_deleted' => false,
        ]);

        $audit = AuditLog::query()
            ->where('table_name', 'batteries')
            ->where('record_id', $batteryId)
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame('battery.create', $audit->action);
    }

    public function test_it_validates_battery_type_and_status(): void
    {
        $this->createActorWithPermissions(['batteries.manage', 'batteries.read']);

        $response = $this->postJson('/api/v1/batteries', [
            'battery_code' => 'INVALID-BAT',
            'battery_type' => 'lead-acid', // invalid type
            'status' => 'exploded', // invalid status
        ]);

        $response->assertStatus(422);
    }
}
