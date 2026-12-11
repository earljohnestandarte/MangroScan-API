<?php

namespace Tests\Feature\User;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRegistrationRequest;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RbacSeedData;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementAndRegistrationTest extends TestCase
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

    public function test_public_user_self_registration_requires_department_and_role_and_awaits_admin_approval(): void
    {
        $admin = $this->makeUser('admin-reg@example.test', 'system_administrator');
        $adminToken = $admin->createToken('test')->plainTextToken;

        $this->getJson('/api/v1/registration/options')
            ->assertOk()
            ->assertJsonPath('data.organizations.0.organization_id', RbacSeedData::ORGANIZATION_ID);

        // Missing role & department rejected
        $this->postJson('/api/v1/auth/register', [
            'organization_id' => RbacSeedData::ORGANIZATION_ID,
            'first_name' => 'Elena',
            'last_name' => 'Reyes',
            'username' => 'elena.reyes',
            'email' => 'elena.reyes@example.test',
            'password' => 'StrongPass-2026!',
            'password_confirmation' => 'StrongPass-2026!',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['department', 'role_code'], 'error.details');

        // Valid self-registration creates pending request
        $reg = $this->postJson('/api/v1/auth/register', [
            'organization_id' => RbacSeedData::ORGANIZATION_ID,
            'first_name' => 'Elena',
            'last_name' => 'Reyes',
            'username' => 'elena.reyes',
            'email' => 'elena.reyes@example.test',
            'department' => 'Coastal Resource Management',
            'role_code' => 'researcher',
            'password' => 'StrongPass-2026!',
            'password_confirmation' => 'StrongPass-2026!',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.requested_department', 'Coastal Resource Management')
            ->assertJsonPath('data.requested_role_code', 'researcher')
            ->json('data');

        // Duplicate username/email blocked while pending
        $this->postJson('/api/v1/auth/register', [
            'organization_id' => RbacSeedData::ORGANIZATION_ID,
            'first_name' => 'Other',
            'last_name' => 'User',
            'username' => 'ELENA.REYES',
            'email' => 'other@example.test',
            'department' => 'Coastal Resource Management',
            'role_code' => 'drone_operator',
            'password' => 'StrongPass-2026!',
            'password_confirmation' => 'StrongPass-2026!',
        ])->assertUnprocessable()
            ->assertJsonPath('error.details.username.0', 'Username already exists.');

        // Pending applicant cannot log in yet
        $this->postJson('/api/v1/auth/login', [
            'email' => 'elena.reyes@example.test',
            'password' => 'StrongPass-2026!',
        ])->assertUnauthorized()
            ->assertJsonPath('error.code', 'REGISTRATION_PENDING');

        // Admin views queue and approves (can confirm/update department & role)
        $this->withToken($adminToken)
            ->getJson('/api/v1/user-registrations')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->withToken($adminToken)->getJson('/api/v1/user-registrations?status=pending&q=Elena%20Reyes')
            ->assertOk()->assertJsonPath('data.0.registration_id', $reg['registration_id']);
        $this->withToken($adminToken)->getJson('/api/v1/user-registrations?status=rejected&q=Elena')
            ->assertOk()->assertJsonCount(0, 'data');

        $this->withToken($adminToken)
            ->postJson('/api/v1/user-registrations/'.$reg['registration_id'].'/approve', [
                'role_code' => 'environmental_specialist',
                'department' => 'Marine Ecology & Forestry',
            ])->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.requested_role_code', 'environmental_specialist')
            ->assertJsonPath('data.requested_department', 'Marine Ecology & Forestry');

        $this->withToken($adminToken)->postJson('/api/v1/user-registrations/'.$reg['registration_id'].'/approve', [
            'role_code' => 'environmental_specialist',
            'department' => 'Marine Ecology & Forestry',
        ])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertSame(1, User::query()->where('email', 'elena.reyes@example.test')->count());

        // Approved user can log in immediately with their chosen password & receives approved role
        $this->postJson('/api/v1/auth/login', [
            'email' => 'elena.reyes@example.test',
            'password' => 'StrongPass-2026!',
        ])->assertOk()
            ->assertJsonPath('data.roles.0', 'Environmental Specialist');

        $this->assertDatabaseHas('users', [
            'email' => 'elena.reyes@example.test',
            'username' => 'elena.reyes',
            'department' => 'Marine Ecology & Forestry',
            'status' => 'active',
        ]);
    }

    public function test_public_organization_search_returns_only_eligible_minimal_records(): void
    {
        $active = Organization::factory()->create(['status' => 'active', 'organization_name' => 'Tidal Research 100% Group']);
        Organization::factory()->create(['status' => 'active', 'organization_name' => 'Tidal Research 1000 Group']);
        Organization::factory()->create(['status' => 'inactive', 'organization_name' => 'Closed Tidal Research 100% Group']);
        $deleted = Organization::factory()->create(['status' => 'active', 'organization_name' => 'Former Tidal Research 100% Group']);
        $deleted->delete();

        $this->getJson('/api/v1/registration/options?q=tidal%20research%20100%25')
            ->assertOk()->assertJsonCount(1, 'data.organizations')
            ->assertJsonPath('data.organizations.0.organization_id', $active->organization_id)
            ->assertJsonMissingPath('data.organizations.0.contact_email')
            ->assertJsonMissingPath('data.organizations.0.address');

        $this->postJson('/api/v1/auth/register', ['organization_id' => $deleted->organization_id])
            ->assertUnprocessable()->assertJsonValidationErrors(['organization_id'], 'error.details');
    }

    public function test_membership_review_respects_tenant_scope_and_privileged_role_permissions(): void
    {
        $reviewer = $this->makeUser('membership-reviewer@example.test', 'researcher');
        $reviewRole = Role::query()->create([
            'organization_id' => $reviewer->organization_id,
            'role_name' => 'Membership reviewer',
            'role_code' => 'membership_reviewer',
        ]);
        $reviewRole->permissions()->sync([Permission::query()->where('permission_code', 'users.manage')->value('permission_id')]);
        $reviewer->roles()->sync([$reviewRole->role_id]);
        $other = Organization::factory()->create(['status' => 'active']);
        $requestFor = static fn (string $org, string $name) => UserRegistrationRequest::query()->create([
            'organization_id' => $org, 'first_name' => 'Test', 'last_name' => $name,
            'username' => $name, 'email' => $name.'@example.test', 'password' => Hash::make('ExamplePass42!'),
            'requested_role_code' => 'researcher', 'requested_department' => 'Field research', 'status' => 'pending',
        ]);
        $local = $requestFor($reviewer->organization_id, 'local-member');
        $foreign = $requestFor($other->organization_id, 'foreign-member');
        $this->withToken($reviewer->createToken('test')->plainTextToken);

        $this->getJson('/api/v1/user-registrations?q=foreign-member')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/user-registrations/'.$foreign->registration_id.'/approve')->assertNotFound();
        $this->postJson('/api/v1/user-registrations/'.$local->registration_id.'/approve', ['role_code' => 'system_administrator'])->assertForbidden();
        $this->postJson('/api/v1/user-registrations/'.$local->registration_id.'/reject', ['rejection_reason' => ' '])
            ->assertUnprocessable()->assertJsonValidationErrors(['rejection_reason'], 'error.details');
        $this->postJson('/api/v1/user-registrations/'.$local->registration_id.'/reject', ['rejection_reason' => 'Membership could not be confirmed.'])
            ->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->assertDatabaseMissing('users', ['email' => $local->email]);
        $this->assertSame('pending', $foreign->refresh()->status);
    }

    public function test_role_change_revokes_active_tokens_and_deactivated_user_receives_clear_message(): void
    {
        $admin = $this->makeUser('admin-um@example.test', 'system_administrator');
        $target = $this->makeUser('target-um@example.test', 'researcher');
        $specialistRoleId = DB::table('roles')
            ->where('organization_id', RbacSeedData::ORGANIZATION_ID)
            ->where('role_code', 'environmental_specialist')
            ->value('role_id');

        $adminToken = $admin->createToken('admin')->plainTextToken;

        // Target logs in
        $loginData = $this->postJson('/api/v1/auth/login', [
            'email' => 'target-um@example.test',
            'password' => 'Secret-123!',
        ])->assertOk()->json('data');
        $targetToken = $loginData['access_token'];

        // Verify token works initially
        $this->withToken($targetToken)->getJson('/api/v1/auth/me')->assertOk();

        // Admin changes target role via PATCH /users/{id} with department + roles
        $this->app['auth']->forgetGuards();
        $this->withToken($adminToken)
            ->patchJson('/api/v1/users/'.$target->user_id, [
                'department' => 'Environmental Compliance & Monitoring',
                'roles' => [$specialistRoleId],
            ])->assertOk();

        // UM-002a: old token is revoked immediately after role change
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $target->user_id]);

        // UM-004: unauthorized user attempting role escalation receives 403 and Denied audit entry
        $nonAdmin = $this->makeUser('res-escalate@example.test', 'researcher');
        $nonAdminToken = $nonAdmin->createToken('res')->plainTextToken;
        $adminRoleId = DB::table('roles')
            ->where('organization_id', RbacSeedData::ORGANIZATION_ID)
            ->where('role_code', 'system_administrator')
            ->value('role_id');

        $this->app['auth']->forgetGuards();
        $this->withToken($nonAdminToken)
            ->patchJson('/api/v1/users/'.$nonAdmin->user_id, [
                'roles' => [$adminRoleId],
            ])->assertForbidden();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'access.denied',
            'user_id' => $nonAdmin->user_id,
        ]);

        // UM-003d: deactivated user with valid credentials gets "Account is deactivated."
        $this->app['auth']->forgetGuards();
        $this->withToken($adminToken)
            ->postJson('/api/v1/users/'.$target->user_id.'/activation', ['is_active' => false])
            ->assertOk();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'target-um@example.test',
            'password' => 'Secret-123!',
        ])->assertUnauthorized()
            ->assertJsonPath('error.code', 'INVALID_CREDENTIALS')
            ->assertJsonPath('error.message', 'Account is deactivated.');

        // Rejected registration check
        $rejected = UserRegistrationRequest::query()->create([
            'organization_id' => RbacSeedData::ORGANIZATION_ID,
            'first_name' => 'Declined',
            'last_name' => 'Applicant',
            'username' => 'declined.user',
            'email' => 'declined@example.test',
            'password' => Hash::make('StrongPass-2026!'),
            'requested_role_code' => 'drone_operator',
            'requested_department' => 'Drone Operations',
            'status' => 'pending',
        ]);
        $this->withToken($adminToken)
            ->postJson('/api/v1/user-registrations/'.$rejected->registration_id.'/reject', [
                'rejection_reason' => 'Unverified affiliation.',
            ])->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        $this->assertGreaterThan(0, AuditLog::query()->count());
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
            'last_name' => ucfirst($roleCode),
            'username' => str_replace(['@', '.'], '_', $email),
            'department' => 'Marine Ecology',
            'email' => $email,
            'password' => Hash::make('Secret-123!'),
            'status' => 'active',
        ]);
        $user->roles()->sync([$roleId]);

        return $user;
    }
}
