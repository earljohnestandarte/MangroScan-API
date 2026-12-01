<?php

namespace Tests\Feature\Media;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class MediaLocationUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_updates_capture_coordinates_including_zero_point_and_audits(): void
    {
        $graph = $this->createGraph();

        $this->withToken($graph['token'])
            ->patchJson('/api/v1/media/'.$graph['media_id'], [
                'capture_location' => ['type' => 'Point', 'coordinates' => [123.2, 9.1]],
                'location_source' => 'manual',
            ])
            ->assertOk()
            ->assertJsonPath('data.media_asset_id', $graph['media_id'])
            ->assertJsonPath('data.capture_location.type', 'Point')
            ->assertJsonPath('data.capture_location.coordinates.0', 123.2)
            ->assertJsonPath('data.capture_location.coordinates.1', 9.1)
            ->assertJsonPath('data.metadata.location_source', 'manual')
            ->assertJsonPath('data.metadata.camera', 'wide');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'media.location.update',
            'table_name' => 'media_assets',
            'record_id' => $graph['media_id'],
            'user_id' => $graph['actor_id'],
        ]);

        // Verify explicit 0,0 coordinates are preserved as numeric coordinates, not null.
        $this->withToken($graph['token'])
            ->patchJson('/api/v1/media/'.$graph['media_id'], [
                'capture_location' => ['type' => 'Point', 'coordinates' => [0, 0]],
            ])
            ->assertOk()
            ->assertJsonPath('data.capture_location.coordinates.0', 0)
            ->assertJsonPath('data.capture_location.coordinates.1', 0);
    }

    public function test_it_rejects_invalid_coordinates_unauthenticated_and_foreign_scope(): void
    {
        $graph = $this->createGraph();

        $this->patchJson('/api/v1/media/'.$graph['media_id'], [
            'capture_location' => ['type' => 'Point', 'coordinates' => [123.2, 9.1]],
        ])->assertUnauthorized();

        $invalid = $this->withToken($graph['token'])
            ->patchJson('/api/v1/media/'.$graph['media_id'], [
                'capture_location' => ['type' => 'Point', 'coordinates' => [200, 95]],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
        $this->assertSame('Invalid GPS coordinates.', $invalid->json('error.details')['capture_location.coordinates.1'][0] ?? null);

        $this->withToken($graph['token'])
            ->patchJson('/api/v1/media/'.$graph['foreign_media_id'], [
                'capture_location' => ['type' => 'Point', 'coordinates' => [123.2, 9.1]],
            ])
            ->assertNotFound();

        $this->app['auth']->forgetGuards();
        $viewer = $this->createGraph(prefix: 'viewer-', grantUpload: false);
        $this->withToken($viewer['token'])
            ->patchJson('/api/v1/media/'.$viewer['media_id'], [
                'capture_location' => ['type' => 'Point', 'coordinates' => [123.2, 9.1]],
            ])
            ->assertForbidden();
    }

    /** @return array<string, string> */
    private function createGraph(string $prefix = '', bool $grantUpload = true): array
    {
        $org = (string) Str::uuid();
        $foreignOrg = (string) Str::uuid();
        $actor = (string) Str::uuid();
        $foreignActor = (string) Str::uuid();

        DB::table('organizations')->insert([
            ['organization_id' => $org, 'organization_name' => $prefix.'Loc Org', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $foreignOrg, 'organization_name' => $prefix.'Foreign Loc Org', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('users')->insert([
            ['user_id' => $actor, 'organization_id' => $org, 'first_name' => 'Loc', 'last_name' => 'Tester', 'email' => $prefix.'loc@example.test', 'password' => Hash::make('password'), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $foreignActor, 'organization_id' => $foreignOrg, 'first_name' => 'Foreign', 'last_name' => 'Tester', 'email' => $prefix.'foreign-loc@example.test', 'password' => Hash::make('password'), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
        ]);

        if ($grantUpload) {
            $role = (string) Str::uuid();
            DB::table('roles')->insert(['role_id' => $role, 'organization_id' => $org, 'role_name' => $prefix.'Uploader', 'role_code' => $prefix.'uploader', 'created_at' => now(), 'updated_at' => now()]);
            $perm = DB::table('permissions')->where('permission_code', 'media.upload')->value('permission_id') ?? (string) Str::uuid();
            DB::table('permissions')->insertOrIgnore(['permission_id' => $perm, 'permission_code' => 'media.upload', 'permission_name' => 'Upload media', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('role_permissions')->insert(['role_id' => $role, 'permission_id' => $perm, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('user_roles')->insert(['user_id' => $actor, 'role_id' => $role, 'created_at' => now(), 'updated_at' => now()]);
        }

        $localMedia = $this->seedMedia($org, $actor, $prefix.'LOC');
        $foreignMedia = $this->seedMedia($foreignOrg, $foreignActor, $prefix.'FOR');

        return [
            'actor_id' => $actor,
            'media_id' => $localMedia,
            'foreign_media_id' => $foreignMedia,
            'token' => User::findOrFail($actor)->createToken($prefix.'loc')->plainTextToken,
        ];
    }

    private function seedMedia(string $org, string $actor, string $code): string
    {
        $site = (string) Str::uuid();
        $mission = (string) Str::uuid();
        $drone = (string) Str::uuid();
        $flight = (string) Str::uuid();
        $media = (string) Str::uuid();

        DB::table('survey_sites')->insert(['site_id' => $site, 'organization_id' => $org, 'site_name' => $code, 'site_code' => $code.'-SITE', 'province' => 'Negros Oriental', 'city_municipality' => 'Dumaguete City', 'environment_type' => 'estuarine', 'status' => 'active', 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('survey_missions')->insert(['mission_id' => $mission, 'site_id' => $site, 'mission_code' => $code.'-MSN', 'mission_title' => $code, 'mission_objective' => 'Manual location test.', 'mission_status' => 'planned', 'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('drones')->insert(['drone_id' => $drone, 'organization_id' => $org, 'drone_name' => $code, 'model' => 'Test', 'serial_number' => $code.'-DRONE', 'status' => 'available', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('flight_sessions')->insert(['flight_session_id' => $flight, 'mission_id' => $mission, 'drone_id' => $drone, 'pilot_user_id' => $actor, 'flight_code' => $code.'-FLT', 'flight_status' => 'completed', 'quality_status' => 'acceptable', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('media_assets')->insert([
            'media_asset_id' => $media,
            'flight_session_id' => $flight,
            'uploaded_by_user_id' => $actor,
            'file_name' => 'manual_test.png',
            'file_type' => 'image',
            'mime_type' => 'image/png',
            'file_size_bytes' => 128,
            'storage_key' => 'missions/'.$mission.'/flights/'.$flight.'/media/'.$media.'.png',
            'checksum_sha256' => str_repeat('b', 64),
            'capture_location' => null,
            'metadata' => json_encode(['camera' => 'wide'], JSON_THROW_ON_ERROR),
            'quality_status' => 'pending',
            'processing_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $media;
    }
}
