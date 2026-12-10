<?php

namespace Tests\Feature\Organization;

use App\Models\AuditLog;
use App\Models\OrganizationRequest;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrganizationDeleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_soft_deletes_an_organization_with_audit_evidence(): void
    {
        $identity = $this->createIdentityGraph();

        $this->withToken($identity['token'])
            ->withHeader('X-Request-ID', 'req_org_05_delete')
            ->deleteJson('/api/v1/organizations/'.$identity['target_organization_id'])
            ->assertNoContent()
            ->assertHeader('X-Request-ID', 'req_org_05_delete');

        $this->assertSoftDeleted('organizations', [
            'organization_id' => $identity['target_organization_id'],
        ]);

        $audit = AuditLog::query()->sole();
        $this->assertSame('organization.delete', $audit->action);
        $this->assertSame('organizations', $audit->table_name);
        $this->assertSame($identity['target_organization_id'], $audit->record_id);
        $this->assertSame($identity['actor_id'], $audit->user_id);
        $this->assertNotNull($audit->new_values['deleted_at']);
    }

    public function test_it_prevents_self_organization_deletion(): void
    {
        $identity = $this->createIdentityGraph();

        $this->withToken($identity['token'])
            ->deleteJson('/api/v1/organizations/'.$identity['organization_id'])
            ->assertConflict()
            ->assertJsonPath('error.code', 'CONFLICT');

        $this->assertDatabaseHas('organizations', [
            'organization_id' => $identity['organization_id'],
            'deleted_at' => null,
        ]);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_it_enforces_authentication_and_permission(): void
    {
        $this->deleteJson('/api/v1/organizations/'.Str::uuid())->assertUnauthorized();

        $unauthorized = $this->createIdentityGraph(grantPermission: false);
        $this->withToken($unauthorized['token'])
            ->deleteJson('/api/v1/organizations/'.$unauthorized['target_organization_id'])
            ->assertForbidden()
            ->assertJsonPath('error.details.required_permission', 'organizations.manage');
    }

    public function test_it_returns_404_for_missing_organization(): void
    {
        $authorized = $this->createIdentityGraph();
        $this->withToken($authorized['token'])
            ->deleteJson('/api/v1/organizations/'.Str::uuid())
            ->assertNotFound();
    }

    public function test_deleting_an_organization_removes_its_approved_request_from_requests_index(): void
    {
        $identity = $this->createIdentityGraph();

        $approvedRequest = OrganizationRequest::create([
            'organization_name' => 'Target Delete Org',
            'organization_type' => 'academic',
            'contact_name' => 'Jane Doe',
            'contact_email' => 'jane@target.edu',
            'status' => 'approved',
            'created_organization_id' => $identity['target_organization_id'],
        ]);

        $pendingRequest = OrganizationRequest::create([
            'organization_name' => 'Pending Mangrove Org',
            'organization_type' => 'lgu',
            'contact_name' => 'Juan Cruz',
            'contact_email' => 'juan@pending.gov.ph',
            'status' => 'pending',
        ]);

        $this->withToken($identity['token'])
            ->deleteJson('/api/v1/organizations/'.$identity['target_organization_id'])
            ->assertNoContent();

        $rawReq = DB::table('organization_requests')->where('request_id', $approvedRequest->request_id)->first();
        $this->assertNotNull($rawReq?->deleted_at);

        $this->withToken($identity['token'])
            ->getJson('/api/v1/organization-requests')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.request_id', $pendingRequest->request_id);
    }

    /**
     * @return array{actor_id: string, organization_id: string, target_organization_id: string, token: string}
     */
    private function createIdentityGraph(bool $grantPermission = true): array
    {
        $organizationId = (string) Str::uuid();
        $targetOrganizationId = (string) Str::uuid();
        $actorId = (string) Str::uuid();
        $roleId = (string) Str::uuid();
        $permissionId = (string) Str::uuid();

        DB::table('organizations')->insert([
            [
                'organization_id' => $organizationId,
                'organization_name' => 'Admin Home Org',
                'organization_type' => 'research_group',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'organization_id' => $targetOrganizationId,
                'organization_name' => 'Target Delete Org',
                'organization_type' => 'academic',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        DB::table('users')->insert([
            'user_id' => $actorId,
            'organization_id' => $organizationId,
            'first_name' => 'Admin',
            'last_name' => 'User',
            'email' => Str::uuid().'@example.test',
            'password' => Hash::make('correct-password'),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('roles')->insert([
            'role_id' => $roleId,
            'organization_id' => $organizationId,
            'role_name' => 'Org Manager',
            'role_code' => 'org_manager_'.Str::lower(Str::random(8)),
            'is_system_role' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $permission = Permission::query()->firstOrCreate(
            ['permission_code' => 'organizations.manage'],
            ['permission_name' => 'Manage organizations'],
        );
        $permissionId = $permission->permission_id;
        if ($grantPermission) {
            DB::table('role_permissions')->insert([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('user_roles')->insert([
                'user_id' => $actorId,
                'role_id' => $roleId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        /** @var User $actor */
        $actor = User::query()->findOrFail($actorId);

        return [
            'actor_id' => $actorId,
            'organization_id' => $organizationId,
            'target_organization_id' => $targetOrganizationId,
            'token' => $actor->createToken('org-delete-test')->plainTextToken,
        ];
    }
}
