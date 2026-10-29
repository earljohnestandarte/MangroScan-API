<?php

namespace Tests\Feature\Lookup;

use App\Models\Battery;
use App\Models\Drone;
use App\Models\SurveySite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class LookupIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_consolidated_lookups_scoped_to_tenant(): void
    {
        $orgId = (string) Str::uuid();
        DB::table('organizations')->insert([
            'organization_id' => $orgId,
            'organization_name' => 'Mangrove Research Org',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::factory()->create([
            'organization_id' => $orgId,
            'status' => 'active',
            'password' => Hash::make('Password-1234!'),
        ]);
        $token = $user->createToken('test')->plainTextToken;

        // Create site
        $siteId = (string) Str::uuid();
        DB::table('survey_sites')->insert([
            'site_id' => $siteId,
            'organization_id' => $orgId,
            'site_code' => 'SITE-TEST-01',
            'site_name' => 'Katunggan Site',
            'province' => 'Bohol',
            'city_municipality' => 'Tubigon',
            'barangay' => 'Macaas',
            'environment_type' => 'coastal_mangrove',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Create drone
        $droneId = (string) Str::uuid();
        DB::table('drones')->insert([
            'drone_id' => $droneId,
            'organization_id' => $orgId,
            'drone_name' => 'Matrice 300 RTK',
            'model' => 'M300',
            'serial_number' => 'DJI-M300-001',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Create battery
        $batteryId = (string) Str::uuid();
        DB::table('batteries')->insert([
            'battery_id' => $batteryId,
            'organization_id' => $orgId,
            'battery_code' => 'BAT-01',
            'battery_type' => 'TB60',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->withToken($token)->getJson('/api/v1/lookups');

        $response->assertOk()
            ->assertHeader('ETag')
            ->assertJsonStructure([
                'data' => [
                    'sites',
                    'drones',
                    'sensors',
                    'batteries',
                    'ai_models',
                    'team_candidates',
                ],
                'meta' => ['request_id'],
            ]);

        $this->assertCount(1, $response->json('data.sites'));
        $this->assertSame('Katunggan Site', $response->json('data.sites.0.site_name'));
        $this->assertCount(1, $response->json('data.drones'));
        $this->assertSame('Matrice 300 RTK', $response->json('data.drones.0.drone_name'));
        $this->assertCount(1, $response->json('data.batteries'));
        $this->assertSame('BAT-01', $response->json('data.batteries.0.battery_code'));
    }

    public function test_it_filters_lookup_types_by_include_param(): void
    {
        $orgId = (string) Str::uuid();
        DB::table('organizations')->insert([
            'organization_id' => $orgId,
            'organization_name' => 'Mangrove Research Org',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::factory()->create([
            'organization_id' => $orgId,
            'status' => 'active',
            'password' => Hash::make('Password-1234!'),
        ]);
        $token = $user->createToken('test')->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/v1/lookups?include=sites,drones');

        $response->assertOk();
        $this->assertTrue($response->json('data.sites') !== null);
        $this->assertTrue($response->json('data.drones') !== null);
        $this->assertArrayNotHasKey('batteries', $response->json('data'));
        $this->assertArrayNotHasKey('ai_models', $response->json('data'));
    }

    public function test_it_returns_304_when_if_none_match_matches_etag(): void
    {
        $orgId = (string) Str::uuid();
        DB::table('organizations')->insert([
            'organization_id' => $orgId,
            'organization_name' => 'Mangrove Research Org',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::factory()->create([
            'organization_id' => $orgId,
            'status' => 'active',
            'password' => Hash::make('Password-1234!'),
        ]);
        $token = $user->createToken('test')->plainTextToken;

        $first = $this->withToken($token)->getJson('/api/v1/lookups');
        $first->assertOk();
        $etag = $first->headers->get('ETag');
        $this->assertNotNull($etag);

        $second = $this->withToken($token)
            ->withHeader('If-None-Match', $etag)
            ->getJson('/api/v1/lookups');
        $second->assertStatus(304);
    }

    public function test_it_requires_authentication(): void
    {
        $this->getJson('/api/v1/lookups')->assertUnauthorized();
    }
}
