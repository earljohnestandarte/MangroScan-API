<?php

namespace Tests\Feature\User;

use App\Models\User;
use Database\Seeders\RbacSeedData;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\OrganizationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            OrganizationSeeder::class,
            PermissionSeeder::class,
            RoleSeeder::class,
            RolePermissionSeeder::class,
        ]);
    }

    public function test_admin_can_soft_delete_user_and_audit_trail_and_attribution_persist(): void
    {
        $admin = $this->makeUser('admin-del@example.test', 'system_administrator');
        $target = $this->makeUser('victim@example.test', 'researcher');

        $token = $admin->createToken('test')->plainTextToken;
        $this->withToken($token)
            ->deleteJson('/api/v1/users/'.$target->user_id)
            ->assertNoContent();

        $this->assertSoftDeleted('users', ['user_id' => $target->user_id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.delete',
            'table_name' => 'users',
            'record_id' => $target->user_id,
            'user_id' => $admin->user_id,
        ]);

        // Deleted user cannot log in.
        $this->postJson('/api/v1/auth/login', [
            'email' => 'victim@example.test',
            'password' => 'Secret-123!',
        ])->assertUnauthorized();
    }

    public function test_last_administrator_cannot_be_deleted(): void
    {
        $onlyAdmin = $this->makeUser('only-admin@example.test', 'system_administrator');
        $token = $onlyAdmin->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->deleteJson('/api/v1/users/'.$onlyAdmin->user_id)
            ->assertConflict()
            ->assertJsonPath('error.message', 'At least one administrator is required.');

        $this->assertNotSoftDeleted('users', ['user_id' => $onlyAdmin->user_id]);
    }

    public function test_unauthorized_user_deletion_returns_403_and_records_access_denied_audit(): void
    {
        $researcher = $this->makeUser('res@example.test', 'researcher');
        $other = $this->makeUser('op@example.test', 'drone_operator');

        $this->withToken($researcher->createToken('test')->plainTextToken)
            ->deleteJson('/api/v1/users/'.$other->user_id)
            ->assertForbidden();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'access.denied',
            'user_id' => $researcher->user_id,
        ]);
    }

    private function makeUser(string $email, string $roleCode): User
    {
        $roleId = DB::table('roles')
            ->where('organization_id', RbacSeedData::ORGANIZATION_ID)
            ->where('role_code', $roleCode)
            ->value('role_id');

        $user = User::query()->create([
            'organization_id' => RbacSeedData::ORGANIZATION_ID,
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => $email,
            'password' => Hash::make('Secret-123!'),
            'status' => 'active',
        ]);
        $user->roles()->sync([$roleId]);

        return $user;
    }
}
