<?php

namespace Tests\Feature\Site;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SurveyMission;
use App\Models\SurveySite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SiteDeleteTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  list<string>  $permissionCodes
     */
    private function createActorWithPermissions(array $permissionCodes): User
    {
        $org = Organization::query()->create([
            'organization_id' => (string) Str::uuid(),
            'organization_name' => 'Mangrove Org '.Str::random(4),
            'status' => 'active',
        ]);

        $role = Role::query()->create([
            'role_id' => (string) Str::uuid(),
            'organization_id' => $org->organization_id,
            'role_name' => 'Test Manager '.Str::random(4),
            'role_code' => 'TEST_ROLE_'.Str::upper(Str::random(6)),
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
            'first_name' => 'Site',
            'last_name' => 'Architect',
            'email' => 'site-arch-'.Str::random(6).'@mangroscan.test',
            'password' => bcrypt('secret123'),
            'status' => 'active',
        ]);

        $user->roles()->attach($role->role_id);
        Sanctum::actingAs($user, ['*']);

        return $user;
    }

    public function test_it_soft_deletes_survey_site_and_records_audit(): void
    {
        $user = $this->createActorWithPermissions(['sites.manage', 'sites.read']);

        $site = SurveySite::query()->create([
            'site_id' => (string) Str::uuid(),
            'organization_id' => $user->organization_id,
            'site_name' => 'Coastal Zone Alpha',
            'site_code' => 'ZONE-ALPHA-'.Str::random(4),
            'province' => 'Palawan',
            'city_municipality' => 'Puerto Princesa',
            'environment_type' => 'coastal',
            'created_by' => $user->user_id,
        ]);

        $response = $this->deleteJson('/api/v1/sites/'.$site->site_id);
        $response->assertNoContent();

        // Database assertions: verify both deleted_at and is_deleted
        $rawSite = DB::table('survey_sites')->where('site_id', $site->site_id)->first();
        $this->assertNotNull($rawSite);
        $this->assertNotNull($rawSite->deleted_at);
        $this->assertTrue((bool) $rawSite->is_deleted);

        // Eloquent query with HasIsDeleted scope should now exclude it
        $this->assertNull(SurveySite::query()->find($site->site_id));

        // GET endpoint returns 404
        $this->getJson('/api/v1/sites/'.$site->site_id)->assertNotFound();

        // Audit log assertion
        $audit = AuditLog::query()
            ->where('table_name', 'survey_sites')
            ->where('record_id', $site->site_id)
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame('site.delete', $audit->action);
        $this->assertSame($user->user_id, $audit->user_id);
    }

    public function test_it_prevents_deleting_site_with_active_missions(): void
    {
        $user = $this->createActorWithPermissions(['sites.manage', 'sites.read']);

        $site = SurveySite::query()->create([
            'site_id' => (string) Str::uuid(),
            'organization_id' => $user->organization_id,
            'site_name' => 'Protected Delta Beta',
            'site_code' => 'DELTA-BETA-'.Str::random(4),
            'province' => 'Palawan',
            'city_municipality' => 'Coron',
            'environment_type' => 'estuarine',
            'created_by' => $user->user_id,
        ]);

        SurveyMission::query()->create([
            'mission_id' => (string) Str::uuid(),
            'site_id' => $site->site_id,
            'mission_code' => 'MSN-ACTIVE-'.Str::random(4),
            'mission_title' => 'Active Survey',
            'mission_objective' => 'Assess canopy cover',
            'mission_status' => 'planned',
            'planned_start_date' => now()->toDateString(),
            'created_by' => $user->user_id,
        ]);

        $response = $this->deleteJson('/api/v1/sites/'.$site->site_id);
        $response->assertStatus(409);

        // Verify site was NOT deleted
        $rawSite = DB::table('survey_sites')->where('site_id', $site->site_id)->first();
        $this->assertFalse((bool) $rawSite->is_deleted);
        $this->assertNull($rawSite->deleted_at);
    }

    public function test_it_enforces_tenant_scoping_on_delete(): void
    {
        $user = $this->createActorWithPermissions(['sites.manage', 'sites.read']);

        $otherOrg = Organization::query()->create([
            'organization_id' => (string) Str::uuid(),
            'organization_name' => 'Other Org '.Str::random(4),
            'status' => 'active',
        ]);

        $otherUser = User::query()->create([
            'user_id' => (string) Str::uuid(),
            'organization_id' => $otherOrg->organization_id,
            'first_name' => 'Other',
            'last_name' => 'User',
            'email' => 'other-user-'.Str::random(6).'@mangroscan.test',
            'password' => bcrypt('secret123'),
            'status' => 'active',
        ]);

        $otherSite = SurveySite::query()->create([
            'site_id' => (string) Str::uuid(),
            'organization_id' => $otherOrg->organization_id,
            'site_name' => 'Foreign Site',
            'site_code' => 'FOREIGN-'.Str::random(4),
            'province' => 'Cebu',
            'city_municipality' => 'Cebu City',
            'environment_type' => 'coastal',
            'created_by' => $otherUser->user_id,
        ]);

        $this->deleteJson('/api/v1/sites/'.$otherSite->site_id)->assertNotFound();
    }
}
