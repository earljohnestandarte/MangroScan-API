<?php

namespace Tests\Feature\Battery;

use App\Models\AuditLog;
use App\Models\Battery;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BatteryCrudTest extends TestCase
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

    public function test_it_fetches_battery_details(): void
    {
        $user = $this->createActorWithPermissions(['batteries.read']);

        $battery = Battery::query()->create([
            'battery_id' => (string) Str::uuid(),
            'organization_id' => $user->organization_id,
            'battery_code' => 'BAT-GET-01',
            'battery_type' => 'li-ion',
            'capacity_mah' => 3000,
            'voltage' => 11.1,
            'status' => 'available',
        ]);

        $response = $this->getJson('/api/v1/batteries/'.$battery->battery_id);
        $response->assertOk()
            ->assertJsonPath('data.battery_id', $battery->battery_id)
            ->assertJsonPath('data.battery_code', 'BAT-GET-01');
    }

    public function test_it_updates_battery_details(): void
    {
        $user = $this->createActorWithPermissions(['batteries.manage', 'batteries.read']);

        $battery = Battery::query()->create([
            'battery_id' => (string) Str::uuid(),
            'organization_id' => $user->organization_id,
            'battery_code' => 'BAT-UPD-01',
            'battery_type' => 'lipo',
            'capacity_mah' => 4500,
            'voltage' => 15.2,
            'status' => 'available',
        ]);

        $response = $this->putJson('/api/v1/batteries/'.$battery->battery_id, [
            'battery_code' => 'BAT-UPD-01-RENAMED',
            'battery_type' => 'lipo',
            'capacity_mah' => 4800,
            'voltage' => 15.2,
            'status' => 'maintenance',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.battery_code', 'BAT-UPD-01-RENAMED')
            ->assertJsonPath('data.status', 'maintenance');

        $audit = AuditLog::query()
            ->where('table_name', 'batteries')
            ->where('record_id', $battery->battery_id)
            ->where('action', 'battery.update')
            ->first();

        $this->assertNotNull($audit);
    }

    public function test_it_soft_deletes_battery(): void
    {
        $user = $this->createActorWithPermissions(['batteries.manage', 'batteries.read']);

        $battery = Battery::query()->create([
            'battery_id' => (string) Str::uuid(),
            'organization_id' => $user->organization_id,
            'battery_code' => 'BAT-DEL-01',
            'battery_type' => 'lipo',
            'status' => 'available',
        ]);

        $response = $this->deleteJson('/api/v1/batteries/'.$battery->battery_id);
        $response->assertNoContent();

        $raw = DB::table('batteries')->where('battery_id', $battery->battery_id)->first();
        $this->assertNotNull($raw);
        $this->assertTrue((bool) $raw->is_deleted);
        $this->assertNotNull($raw->deleted_at);

        $this->getJson('/api/v1/batteries/'.$battery->battery_id)->assertNotFound();
    }
}
