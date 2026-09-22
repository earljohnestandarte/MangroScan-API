<?php

namespace Tests\Feature\Organization;

use App\Models\Organization;
use App\Models\OrganizationRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrganizationRequestTest extends TestCase
{
    use RefreshDatabase;
    private function createAdmin(): User
    {
        $org = Organization::factory()->create(['status' => 'active']);
        $permission = Permission::firstOrCreate(
            ['permission_code' => 'organizations.manage'],
            ['permission_name' => 'Manage Organizations', 'module' => 'organizations']
        );
        $role = Role::query()->create([
            'organization_id' => null,
            'role_name' => 'Org Admin Role',
            'role_code' => 'ORG_ADMIN_' . uniqid(),
            'description' => 'Role for testing org requests',
            'is_system_role' => true,
        ]);
        $role->permissions()->syncWithoutDetaching([$permission->permission_id]);
        /** @var User $admin */
        $admin = User::factory()->create([
            'organization_id' => $org->organization_id,
            'status' => 'active',
        ]);
        $admin->roles()->syncWithoutDetaching([$role->role_id]);

        return $admin;
    }

    public function test_it_submits_public_organization_request(): void
    {
        $payload = [
            'organization_name' => 'Mangrove Conservation Society',
            'organization_type' => 'ngo',
            'contact_name' => 'Dr. Maria Santos',
            'contact_email' => 'maria@mangrove-ngo.org',
            'contact_phone' => '+639171234567',
            'justification' => 'Autonomous drone surveys for coastal biodiversity tracking.',
        ];

        $response = $this->postJson('/api/v1/organization-requests', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.organization_name', 'Mangrove Conservation Society')
            ->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseHas('organization_requests', [
            'organization_name' => 'Mangrove Conservation Society',
            'status' => 'pending',
        ]);
    }

    public function test_admin_can_list_and_approve_organization_request(): void
    {
        $admin = $this->createAdmin();
        Sanctum::actingAs($admin);

        /** @var OrganizationRequest $req */
        $req = OrganizationRequest::create([
            'organization_name' => 'Palawan Coastal Watch',
            'organization_type' => 'lgu',
            'contact_name' => 'Juan Dela Cruz',
            'contact_email' => 'juan@palawan.gov.ph',
            'status' => 'pending',
        ]);

        $listResponse = $this->getJson('/api/v1/organization-requests');
        $listResponse->assertOk()
            ->assertJsonPath('data.0.organization_name', 'Palawan Coastal Watch');

        $approveResponse = $this->postJson("/api/v1/organization-requests/{$req->request_id}/approve");
        $approveResponse->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertDatabaseHas('organizations', [
            'organization_name' => 'Palawan Coastal Watch',
            'status' => 'active',
        ]);
    }
}
