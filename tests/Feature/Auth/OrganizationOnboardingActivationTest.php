<?php

namespace Tests\Feature\Auth;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\OrganizationRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Notifications\OrganizationMemberActivationNotification;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\OrganizationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrganizationOnboardingActivationTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        $this->seed([
            OrganizationSeeder::class,
            PermissionSeeder::class,
            RoleSeeder::class,
            RolePermissionSeeder::class,
        ]);

        $org = Organization::factory()->create(['status' => 'active']);
        $orgPerm = Permission::where('permission_code', 'organizations.manage')->firstOrFail();
        $userPerm = Permission::where('permission_code', 'users.manage')->firstOrFail();

        $role = Role::query()->create([
            'organization_id' => null,
            'role_name' => 'Org Onboarding Admin',
            'role_code' => 'org_onboarding_admin_'.uniqid(),
            'is_system_role' => true,
        ]);
        $role->permissions()->sync([$orgPerm->permission_id, $userPerm->permission_id]);

        /** @var User $admin */
        $admin = User::factory()->create([
            'organization_id' => $org->organization_id,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $admin->roles()->sync([$role->role_id]);

        return $admin;
    }

    public function test_approving_request_provisions_users_sends_activation_emails_and_allows_password_setup(): void
    {
        Notification::fake();
        $admin = $this->createAdmin();

        $this->postJson('/api/v1/organization-requests', [
            'organization_name' => 'Bais Bay Marine Office',
            'organization_type' => 'lgu',
            'contact_name' => 'Maria Santos',
            'contact_email' => 'maria@bais.gov.ph',
            'personnel' => [
                ['role' => 'environmental_specialist', 'name' => 'Dr. Elena Cruz', 'email' => 'ELENA@BAIS.GOV.PH'],
                ['role' => 'researcher', 'name' => 'Carlos Reyes', 'email' => 'carlos@bais.gov.ph'],
                ['role' => 'drone_operator', 'name' => 'Miguel Tan', 'email' => 'miguel@bais.gov.ph'],
            ],
            'caap_compliance_acknowledged' => true,
            'data_sharing_agreed' => true,
        ])->assertCreated();

        $orgRequest = OrganizationRequest::where('organization_name', 'Bais Bay Marine Office')->firstOrFail();

        Sanctum::actingAs($admin);
        $approveResponse = $this->postJson("/api/v1/organization-requests/{$orgRequest->request_id}/approve");
        $approveResponse->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonCount(3, 'meta.provisioned_users');

        $org = Organization::where('organization_name', 'Bais Bay Marine Office')->firstOrFail();

        $specialist = User::where('email', 'elena@bais.gov.ph')->firstOrFail();
        $researcher = User::where('email', 'carlos@bais.gov.ph')->firstOrFail();
        $operator = User::where('email', 'miguel@bais.gov.ph')->firstOrFail();

        foreach ([$specialist, $researcher, $operator] as $member) {
            $this->assertSame($org->organization_id, $member->organization_id);
            $this->assertSame('inactive', $member->status);
            $this->assertNull($member->email_verified_at);
        }
        $this->assertSame('Dr. Elena', $specialist->first_name);
        $this->assertSame('Cruz', $specialist->last_name);
        $this->assertSame(['environmental_specialist'], $specialist->roles()->pluck('role_code')->all());
        $this->assertSame(['researcher'], $researcher->roles()->pluck('role_code')->all());
        $this->assertSame(['drone_operator'], $operator->roles()->pluck('role_code')->all());

        // Cannot log in before confirming email & creating password.
        $this->postJson('/api/v1/auth/login', [
            'email' => 'elena@bais.gov.ph',
            'password' => 'NewSecurePass123!',
        ])->assertUnauthorized();

        $capturedToken = null;
        Notification::assertSentTo(
            $specialist,
            OrganizationMemberActivationNotification::class,
            function (OrganizationMemberActivationNotification $notification) use (&$capturedToken, $specialist): bool {
                $capturedToken = $notification->token;
                $mail = $notification->toMail($specialist);
                $this->assertStringContainsString('/activate-account?token=', $mail->actionUrl);
                $this->assertStringContainsString('email=elena%40bais.gov.ph', $mail->actionUrl);

                return true;
            },
        );
        Notification::assertSentTo($researcher, OrganizationMemberActivationNotification::class);
        Notification::assertSentTo($operator, OrganizationMemberActivationNotification::class);
        $this->assertNotNull($capturedToken);

        // Activate account with confirmed token & new password.
        $this->postJson('/api/v1/auth/activate', [
            'token' => $capturedToken,
            'email' => 'elena@bais.gov.ph',
            'password' => 'NewSecurePass123!',
            'password_confirmation' => 'NewSecurePass123!',
        ])->assertNoContent();

        $specialist->refresh();
        $this->assertSame('active', $specialist->status);
        $this->assertNotNull($specialist->email_verified_at);
        $this->assertTrue(Hash::check('NewSecurePass123!', $specialist->password));

        // Login succeeds and returns effective role & permissions for the new organization.
        $loginResponse = $this->postJson('/api/v1/auth/login', [
            'email' => 'elena@bais.gov.ph',
            'password' => 'NewSecurePass123!',
        ]);
        $loginResponse->assertOk()
            ->assertJsonPath('data.user.email', 'elena@bais.gov.ph')
            ->assertJsonPath('data.roles.0', 'Environmental Specialist');
        $this->assertNotEmpty($loginResponse->json('data.permissions'));

        // Reusing the same token is rejected.
        $this->postJson('/api/v1/auth/activate', [
            'token' => $capturedToken,
            'email' => 'elena@bais.gov.ph',
            'password' => 'AnotherPass123!',
            'password_confirmation' => 'AnotherPass123!',
        ])->assertConflict();

        $this->assertTrue(
            AuditLog::query()->where('action', 'auth.account.activated')->where('record_id', $specialist->user_id)->exists(),
        );
    }

    public function test_it_rejects_duplicate_or_existing_emails_and_allows_admin_resend(): void
    {
        Notification::fake();
        $admin = $this->createAdmin();

        // Duplicate emails within submission fail validation.
        $this->postJson('/api/v1/organization-requests', [
            'organization_name' => 'Duplicate Personnel Org',
            'organization_type' => 'ngo',
            'contact_name' => 'Test Contact',
            'contact_email' => 'contact@dup.org',
            'personnel' => [
                ['role' => 'environmental_specialist', 'name' => 'One User', 'email' => 'same@dup.org'],
                ['role' => 'researcher', 'name' => 'Two User', 'email' => 'SAME@DUP.ORG'],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['personnel.0.email', 'personnel.1.email'], 'error.details');

        // Existing user email in submission fails validation.
        $this->postJson('/api/v1/organization-requests', [
            'organization_name' => 'Existing User Org',
            'organization_type' => 'ngo',
            'contact_name' => 'Test Contact',
            'contact_email' => 'contact@existing.org',
            'personnel' => [
                ['role' => 'researcher', 'name' => 'Admin Clone', 'email' => $admin->email],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['personnel.0.email'], 'error.details');

        // Resend activation email for a pending user works after throttle window.
        $org = Organization::factory()->create(['status' => 'active']);
        $pendingUser = User::factory()->create([
            'organization_id' => $org->organization_id,
            'status' => 'inactive',
            'email_verified_at' => null,
            'email' => 'pending.'.Str::random(6).'@example.test',
        ]);

        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/users/{$pendingUser->user_id}/activation/resend")
            ->assertStatus(202)
            ->assertJsonPath('data.user_id', $pendingUser->user_id);

        Notification::assertSentTo($pendingUser, OrganizationMemberActivationNotification::class);

        // Immediate resend hits 409 throttle conflict.
        $this->postJson("/api/v1/users/{$pendingUser->user_id}/activation/resend")
            ->assertConflict();
    }
}
