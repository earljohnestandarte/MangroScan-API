<?php

namespace Tests\Feature\Site;

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BoundaryPlotCrudTest extends TestCase
{
    use RefreshDatabase;

    private function createActorWithPermissions(array $permissionCodes): array
    {
        $orgId = (string) Str::uuid();
        DB::table('organizations')->insert([
            'organization_id' => $orgId,
            'organization_name' => 'Site Org '.Str::random(4),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = (string) Str::uuid();
        DB::table('roles')->insert([
            'role_id' => $roleId,
            'organization_id' => $orgId,
            'role_name' => 'Site Role',
            'role_code' => 'SITE_ROLE_'.Str::upper(Str::random(6)),
            'is_system_role' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($permissionCodes as $code) {
            $perm = Permission::query()->firstOrCreate(
                ['permission_code' => $code],
                ['permission_name' => ucwords(str_replace('.', ' ', $code)), 'description' => 'Test']
            );
            DB::table('role_permissions')->insert([
                'role_id' => $roleId,
                'permission_id' => $perm->permission_id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $userId = (string) Str::uuid();
        DB::table('users')->insert([
            'user_id' => $userId,
            'organization_id' => $orgId,
            'first_name' => 'Site',
            'last_name' => 'Admin',
            'email' => 'site-admin-'.Str::random(6).'@mangroscan.test',
            'password' => bcrypt('secret123'),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('user_roles')->insert([
            'user_id' => $userId,
            'role_id' => $roleId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::query()->findOrFail($userId);
        Sanctum::actingAs($user, ['*']);

        $siteId = (string) Str::uuid();
        DB::table('survey_sites')->insert([
            'site_id' => $siteId,
            'organization_id' => $orgId,
            'site_name' => 'Initial Site',
            'site_code' => 'SITE-INIT-'.Str::random(4),
            'province' => 'Palawan',
            'city_municipality' => 'Puerto Princesa',
            'environment_type' => 'coastal',
            'created_by' => $userId,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'user' => $user,
            'site_id' => $siteId,
        ];
    }

    public function test_it_replaces_site_via_put(): void
    {
        $ctx = $this->createActorWithPermissions(['sites.manage', 'sites.read']);

        $response = $this->putJson('/api/v1/sites/'.$ctx['site_id'], [
            'site_name' => 'Fully Replaced Site',
            'site_code' => 'SITE-REPLACED-01',
            'province' => 'Bohol',
            'city_municipality' => 'Tagbilaran',
            'barangay' => 'San Isidro',
            'environment_type' => 'riverine',
            'area_hectares' => 25.5,
            'status' => 'active',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.site_name', 'Fully Replaced Site')
            ->assertJsonPath('data.site_code', 'SITE-REPLACED-01')
            ->assertJsonPath('data.province', 'Bohol')
            ->assertJsonPath('data.environment_type', 'riverine');
    }

    public function test_it_manages_boundary_lifecycle(): void
    {
        $ctx = $this->createActorWithPermissions(['sites.read', 'boundaries.manage']);

        $boundaryId = (string) Str::uuid();
        $polygonCoords = [
            [
                [123.0, 10.0],
                [123.1, 10.0],
                [123.1, 10.1],
                [123.0, 10.1],
                [123.0, 10.0],
            ],
        ];

        DB::table('site_boundaries')->insert([
            'boundary_id' => $boundaryId,
            'site_id' => $ctx['site_id'],
            'boundary_name' => 'Core Conservation Zone',
            'boundary_type' => 'survey_area',
            'boundary_geom' => json_encode(['type' => 'Polygon', 'coordinates' => $polygonCoords]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // BOUND-04: Show boundary
        $showRes = $this->getJson('/api/v1/boundaries/'.$boundaryId);
        $showRes->assertOk()->assertJsonPath('data.boundary_name', 'Core Conservation Zone');

        // BOUND-05: Replace boundary
        $putRes = $this->putJson('/api/v1/boundaries/'.$boundaryId, [
            'boundary_name' => 'Updated Conservation Zone',
            'boundary_type' => 'restoration_area',
            'boundary_geom' => ['type' => 'Polygon', 'coordinates' => $polygonCoords],
        ]);
        $putRes->assertOk()
            ->assertJsonPath('data.boundary_name', 'Updated Conservation Zone')
            ->assertJsonPath('data.boundary_type', 'restoration_area');

        // BOUND-06: Delete boundary
        $delRes = $this->deleteJson('/api/v1/boundaries/'.$boundaryId);
        $delRes->assertNoContent();

        $raw = DB::table('site_boundaries')->where('boundary_id', $boundaryId)->first();
        $this->assertNotNull($raw);
        $this->assertTrue((bool) $raw->is_deleted);

        $this->getJson('/api/v1/boundaries/'.$boundaryId)->assertNotFound();
    }

    public function test_it_manages_plot_lifecycle(): void
    {
        $ctx = $this->createActorWithPermissions(['sites.read', 'plots.manage']);

        $plotId = (string) Str::uuid();
        $polygonCoords = [
            [
                [123.05, 10.05],
                [123.06, 10.05],
                [123.06, 10.06],
                [123.05, 10.06],
                [123.05, 10.05],
            ],
        ];

        DB::table('monitoring_plots')->insert([
            'plot_id' => $plotId,
            'site_id' => $ctx['site_id'],
            'plot_code' => 'PLOT-ALPHA-01',
            'plot_name' => 'Plot Alpha',
            'plot_geom' => json_encode(['type' => 'Polygon', 'coordinates' => $polygonCoords]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // PLOT-04: Show plot
        $showRes = $this->getJson('/api/v1/plots/'.$plotId);
        $showRes->assertOk()->assertJsonPath('data.plot_code', 'PLOT-ALPHA-01');

        // PLOT-05: Replace plot
        $putRes = $this->putJson('/api/v1/plots/'.$plotId, [
            'plot_code' => 'PLOT-ALPHA-01-RENAMED',
            'plot_name' => 'Plot Alpha Updated',
            'plot_geom' => ['type' => 'Polygon', 'coordinates' => $polygonCoords],
            'area_square_meters' => 500.0,
        ]);
        $putRes->assertOk()->assertJsonPath('data.plot_code', 'PLOT-ALPHA-01-RENAMED');

        // PLOT-06: Delete plot
        $delRes = $this->deleteJson('/api/v1/plots/'.$plotId);
        $delRes->assertNoContent();

        $raw = DB::table('monitoring_plots')->where('plot_id', $plotId)->first();
        $this->assertNotNull($raw);
        $this->assertTrue((bool) $raw->is_deleted);

        $this->getJson('/api/v1/plots/'.$plotId)->assertNotFound();
    }
}
