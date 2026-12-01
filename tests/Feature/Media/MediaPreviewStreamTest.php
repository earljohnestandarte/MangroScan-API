<?php

namespace Tests\Feature\Media;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class MediaPreviewStreamTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_user_with_media_read_can_issue_preview_and_stream_media(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $orgId = (string) Str::uuid();
        $foreignOrgId = (string) Str::uuid();
        $userId = (string) Str::uuid();
        $foreignUserId = (string) Str::uuid();
        $roleId = (string) Str::uuid();
        $permId = (string) Str::uuid();
        $siteId = (string) Str::uuid();
        $missionId = (string) Str::uuid();
        $droneId = (string) Str::uuid();
        $flightId = (string) Str::uuid();
        $mediaId = (string) Str::uuid();
        $now = now('UTC');

        DB::table('organizations')->insert([
            ['organization_id' => $orgId, 'organization_name' => 'Org Preview', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now],
            ['organization_id' => $foreignOrgId, 'organization_name' => 'Foreign Org Preview', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('users')->insert([
            [
                'user_id' => $userId,
                'organization_id' => $orgId,
                'first_name' => 'Spec',
                'last_name' => 'List',
                'email' => 'spec@preview.test',
                'password' => Hash::make('secret'),
                'status' => 'active',
                'email_verified_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'user_id' => $foreignUserId,
                'organization_id' => $foreignOrgId,
                'first_name' => 'Foreign',
                'last_name' => 'User',
                'email' => 'foreign@preview.test',
                'password' => Hash::make('secret'),
                'status' => 'active',
                'email_verified_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
        DB::table('roles')->insert([
            'role_id' => $roleId,
            'organization_id' => $orgId,
            'role_code' => 'environmental_specialist',
            'role_name' => 'Environmental Specialist',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('permissions')->insert([
            'permission_id' => $permId,
            'permission_code' => 'media.read',
            'permission_name' => 'Read media',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permId]);
        DB::table('user_roles')->insert(['user_id' => $userId, 'role_id' => $roleId]);

        DB::table('survey_sites')->insert([
            'site_id' => $siteId,
            'organization_id' => $orgId,
            'site_name' => 'Calape Site',
            'site_code' => 'CAL-01',
            'province' => 'Bohol',
            'city_municipality' => 'Calape',
            'environment_type' => 'estuarine',
            'status' => 'active',
            'created_by' => $userId,
            'is_deleted' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('survey_missions')->insert([
            'mission_id' => $missionId,
            'site_id' => $siteId,
            'mission_code' => 'MSN-PRV',
            'mission_title' => 'Preview Mission',
            'mission_objective' => 'Test preview',
            'mission_status' => 'completed',
            'created_by' => $userId,
            'is_deleted' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('drones')->insert([
            'drone_id' => $droneId,
            'organization_id' => $orgId,
            'drone_name' => 'Mavic 3',
            'serial_number' => 'SN-001',
            'status' => 'available',
            'is_deleted' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('flight_sessions')->insert([
            'flight_session_id' => $flightId,
            'mission_id' => $missionId,
            'drone_id' => $droneId,
            'pilot_user_id' => $userId,
            'flight_code' => 'FLT-01',
            'flight_status' => 'completed',
            'quality_status' => 'acceptable',
            'is_deleted' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $storageKey = 'missions/'.$missionId.'/flights/'.$flightId.'/media/test-frame.png';
        Storage::disk('local')->put($storageKey, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

        DB::table('media_assets')->insert([
            'media_asset_id' => $mediaId,
            'flight_session_id' => $flightId,
            'uploaded_by_user_id' => $userId,
            'file_name' => 'test-frame.png',
            'file_type' => 'image',
            'mime_type' => 'image/png',
            'file_size_bytes' => 68,
            'storage_key' => $storageKey,
            'checksum_sha256' => str_repeat('a', 64),
            'quality_status' => 'acceptable',
            'processing_status' => 'completed',
            'is_deleted' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $token = User::query()->findOrFail($userId)->createToken('test')->plainTextToken;
        $foreignToken = User::query()->findOrFail($foreignUserId)->createToken('foreign')->plainTextToken;

        $preview = $this->withToken($token)->getJson('/api/v1/media/'.$mediaId.'/preview');
        $preview->assertOk()
            ->assertJsonPath('data.media_asset_id', $mediaId)
            ->assertJsonPath('data.source_available', true);

        $streamUrl = $preview->json('data.stream_url');
        $parsed = parse_url($streamUrl);
        $relative = ($parsed['path'] ?? '').'?'.($parsed['query'] ?? '');

        $this->get($relative)->assertOk();
        $this->get('/api/v1/media/'.$mediaId.'/stream?expires=9999999999&signature=tampered')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withToken($foreignToken)->getJson('/api/v1/media/'.$mediaId.'/preview')->assertForbidden();
    }
}
