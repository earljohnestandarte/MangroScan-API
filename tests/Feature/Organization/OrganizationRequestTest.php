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

    public function test_public_submission_blocks_duplicate_pending_applications_without_provisioning(): void
    {
        $payload = [
            'organization_name' => 'Coastal Research Institute',
            'organization_type' => 'academic',
            'contact_name' => 'Test Applicant',
            'contact_email' => 'applicant@example.test',
        ];

        $this->postJson('/api/v1/organizations/register', $payload)->assertCreated();
        $this->postJson('/api/v1/organization-requests', [
            ...$payload,
            'organization_name' => '  COASTAL Research institute  ',
            'contact_email' => 'different@example.test',
        ])->assertConflict()->assertJsonPath('error.code', 'CONFLICT');

        $this->assertDatabaseCount('organization_requests', 1);
        $this->assertDatabaseMissing('organizations', ['organization_name' => $payload['organization_name']]);
        $this->assertDatabaseMissing('users', ['email' => $payload['contact_email']]);

        OrganizationRequest::query()->where('organization_name', $payload['organization_name'])->update(['status' => 'rejected']);
        $this->postJson('/api/v1/organization-requests', $payload)->assertCreated();
        $this->assertDatabaseCount('organization_requests', 2);
    }

    public function test_it_submits_organization_request_with_long_rich_text_and_sanitizes_unsafe_content(): void
    {
        $longBackground = "## Institutional Overview\n\n"
            . "Established in 2018, the **Visayas Coastal Research Institute** conducts drone monitoring.\n\n"
            . "- Focus 1: *Avicennia marina* canopy health\n"
            . "- Focus 2: [National Seagrass & Mangrove Portal](https://coastal.org.ph)\n\n"
            . str_repeat("Detailed historical field notes spanning multi-year surveys across Negros Oriental. ", 40)
            . "<script>alert('xss')</script>";

        $longReason = "### Proposed Research Justification\n\n"
            . "1. High-precision photogrammetry transects\n"
            . "2. Biomass assessment for LGU coastal protection ordinance\n\n"
            . str_repeat("Quarterly autonomous UAV survey protocol. ", 40);

        $payload = [
            'organization_name' => 'Visayas Marine Institute',
            'organization_type' => 'academic',
            'contact_name' => 'Dr. Elena Ramos',
            'contact_email' => 'elena@visayas-marine.edu.ph',
            'institutional_background' => $longBackground,
            'registration_reason' => $longReason,
            'justification' => 'Primary justification for access.',
        ];

        $response = $this->postJson('/api/v1/organization-requests', $payload);

        $response->assertCreated();

        $saved = OrganizationRequest::where('organization_name', 'Visayas Marine Institute')->firstOrFail();

        // Ensure script tag was sanitized
        $this->assertStringNotContainsString('<script>', $saved->institutional_background);
        // Ensure standard markdown formatting is preserved
        $this->assertStringContainsString('## Institutional Overview', $saved->institutional_background);
        $this->assertStringContainsString('**Visayas Coastal Research Institute**', $saved->institutional_background);
        $this->assertStringContainsString('### Proposed Research Justification', $saved->registration_reason);
        // Ensure long character count is accepted
        $this->assertGreaterThan(2500, strlen($saved->institutional_background));
    }

    public function test_admin_can_reject_organization_request_with_rich_text_reason(): void
    {
        $admin = $this->createAdmin();
        Sanctum::actingAs($admin);

        /** @var OrganizationRequest $req */
        $req = OrganizationRequest::create([
            'organization_name' => 'Unverified Group',
            'organization_type' => 'ngo',
            'contact_name' => 'Pending User',
            'contact_email' => 'unverified@example.org',
            'status' => 'pending',
        ]);

        $richRejectionReason = "## Application Review Findings\n\n"
            . "Thank you for your interest in MangroScan. Regrettably, this request requires revisions:\n\n"
            . "- **Reason 1**: Missing required CAAP drone operator certificate.\n"
            . "- **Reason 2**: LGU coastal jurisdiction clearance incomplete.\n\n"
            . "Please review [Compliance Requirements](https://mangroscan.gov.ph/compliance) before reapplying."
            . "<script>alert('hack')</script>";

        $response = $this->postJson("/api/v1/organization-requests/{$req->request_id}/reject", [
            'rejection_reason' => $richRejectionReason,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        $req->refresh();
        $this->assertSame('rejected', $req->status);
        $this->assertStringNotContainsString('<script>', $req->rejection_reason);
        $this->assertStringContainsString('## Application Review Findings', $req->rejection_reason);
        $this->assertStringContainsString('**Reason 1**', $req->rejection_reason);
    }
}
