<?php

namespace Tests\Feature\Share;

use App\Models\Organization;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ShareLinkTest extends TestCase
{
    use RefreshDatabase;

    private function createResearcher(): array
    {
        $org = Organization::factory()->create(['status' => 'active']);
        $permission = Permission::firstOrCreate(
            ['permission_code' => 'results.read'],
            ['permission_name' => 'Read Results', 'module' => 'results']
        );
        $role = Role::query()->create([
            'organization_id' => null,
            'role_name' => 'Researcher Role',
            'role_code' => 'RESEARCHER_' . uniqid(),
            'description' => 'Role for testing share links',
            'is_system_role' => true,
        ]);
        $role->permissions()->syncWithoutDetaching([$permission->permission_id]);
        /** @var User $user */
        $user = User::factory()->create([
            'organization_id' => $org->organization_id,
            'status' => 'active',
        ]);
        $user->roles()->syncWithoutDetaching([$role->role_id]);

        $siteId = (string) Str::uuid();
        DB::table('survey_sites')->insert([
            'site_id' => $siteId,
            'organization_id' => $org->organization_id,
            'site_name' => 'Share Test Site',
            'site_code' => 'SITE-' . uniqid(),
            'province' => 'Palawan',
            'city_municipality' => 'Puerto Princesa',
            'environment_type' => 'coastal',
            'status' => 'active',
            'created_by' => $user->user_id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $missionId = (string) Str::uuid();
        DB::table('survey_missions')->insert([
            'mission_id' => $missionId,
            'site_id' => $siteId,
            'mission_code' => 'MSN-' . uniqid(),
            'mission_title' => 'Share Test Mission',
            'mission_objective' => 'Objective for share test',
            'mission_status' => 'completed',
            'created_by' => $user->user_id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$user, $missionId];
    }

    public function test_it_creates_lists_and_resolves_public_share_link(): void
    {
        [$user, $missionId] = $this->createResearcher();
        Sanctum::actingAs($user);

        // 1. Create share link
        $createResponse = $this->postJson('/api/v1/share-links', [
            'mission_id' => $missionId,
            'title' => 'DENR Public Map Share',
            'description' => 'Regional assessment demonstration link',
        ]);

        $createResponse->assertCreated()
            ->assertJsonPath('data.title', 'DENR Public Map Share')
            ->assertJsonPath('data.is_active', true);

        $token = $createResponse->json('data.token');
        $shareLinkId = $createResponse->json('data.share_link_id');

        // 2. List share links
        $listResponse = $this->getJson('/api/v1/share-links');
        $listResponse->assertOk()
            ->assertJsonPath('data.0.share_link_id', $shareLinkId);

        // 3. Resolve public link (unauthenticated)
        $publicResponse = $this->getJson("/api/v1/public/share/{$token}");
        $publicResponse->assertOk()
            ->assertJsonPath('data.share_info.title', 'DENR Public Map Share')
            ->assertJsonPath('data.mission.mission_id', $missionId);

        $this->assertDatabaseHas('share_links', [
            'share_link_id' => $shareLinkId,
            'access_count' => 1,
        ]);

        // 4. Delete share link
        Sanctum::actingAs($user);
        $deleteResponse = $this->deleteJson("/api/v1/share-links/{$shareLinkId}");
        $deleteResponse->assertOk();

        // 5. Subsequent public access is not found
        $subsequentResponse = $this->getJson("/api/v1/public/share/{$token}");
        $subsequentResponse->assertNotFound();
    }
}
