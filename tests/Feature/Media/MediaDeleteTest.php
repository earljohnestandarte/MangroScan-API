<?php

namespace Tests\Feature\Media;

use App\Models\AuditLog;
use App\Models\MediaAsset;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MediaDeleteTest extends TestCase
{
    use RefreshDatabase;

    private function createActorWithPermissions(array $permissionCodes): array
    {
        $orgId = (string) Str::uuid();
        DB::table('organizations')->insert([
            'organization_id' => $orgId,
            'organization_name' => 'Media Org '.Str::random(4),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roleId = (string) Str::uuid();
        DB::table('roles')->insert([
            'role_id' => $roleId,
            'organization_id' => $orgId,
            'role_name' => 'Media Role',
            'role_code' => 'MEDIA_ROLE_'.Str::upper(Str::random(6)),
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
            'first_name' => 'Media',
            'last_name' => 'Manager',
            'email' => 'media-'.Str::random(6).'@mangroscan.test',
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

        // Set up site, mission, drone, and flight
        $siteId = (string) Str::uuid();
        DB::table('survey_sites')->insert([
            'site_id' => $siteId,
            'organization_id' => $orgId,
            'site_name' => 'Media Test Site',
            'site_code' => 'SITE-'.Str::random(4),
            'province' => 'Palawan',
            'city_municipality' => 'Coron',
            'environment_type' => 'coastal',
            'created_by' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $missionId = (string) Str::uuid();
        DB::table('survey_missions')->insert([
            'mission_id' => $missionId,
            'site_id' => $siteId,
            'mission_code' => 'MSN-'.Str::random(4),
            'mission_title' => 'Media Mission',
            'mission_objective' => 'Capture aerial imagery',
            'mission_status' => 'completed',
            'created_by' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $droneId = (string) Str::uuid();
        DB::table('drones')->insert([
            'drone_id' => $droneId,
            'organization_id' => $orgId,
            'drone_name' => 'Drone Alpha',
            'serial_number' => 'DRN-'.Str::random(6),
            'status' => 'available',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $flightId = (string) Str::uuid();
        DB::table('flight_sessions')->insert([
            'flight_session_id' => $flightId,
            'mission_id' => $missionId,
            'drone_id' => $droneId,
            'pilot_user_id' => $userId,
            'flight_code' => 'FLT-'.Str::random(4),
            'flight_status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'user' => $user,
            'flight_id' => $flightId,
        ];
    }

    public function test_it_soft_deletes_media_asset_and_records_audit(): void
    {
        $context = $this->createActorWithPermissions(['media.delete', 'media.read']);

        $mediaId = (string) Str::uuid();
        DB::table('media_assets')->insert([
            'media_asset_id' => $mediaId,
            'flight_session_id' => $context['flight_id'],
            'uploaded_by_user_id' => $context['user']->user_id,
            'file_name' => 'mangrove_01.jpg',
            'file_type' => 'image',
            'mime_type' => 'image/jpeg',
            'file_size_bytes' => 2048,
            'storage_key' => 'media/'.$mediaId.'/mangrove_01.jpg',
            'processing_status' => 'completed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->deleteJson('/api/v1/media/'.$mediaId);
        $response->assertNoContent();

        $raw = DB::table('media_assets')->where('media_asset_id', $mediaId)->first();
        $this->assertNotNull($raw);
        $this->assertTrue((bool) $raw->is_deleted);
        $this->assertNotNull($raw->deleted_at);

        // Eloquent query excludes soft-deleted media asset
        $this->assertNull(MediaAsset::query()->find($mediaId));

        // GET endpoint returns 404
        $this->getJson('/api/v1/media/'.$mediaId)->assertNotFound();

        // Audit log assertion
        $audit = AuditLog::query()
            ->where('table_name', 'media_assets')
            ->where('record_id', $mediaId)
            ->where('action', 'media.delete')
            ->first();

        $this->assertNotNull($audit);
    }

    public function test_it_prevents_deleting_media_in_processing_state(): void
    {
        $context = $this->createActorWithPermissions(['media.delete', 'media.read']);

        $mediaId = (string) Str::uuid();
        DB::table('media_assets')->insert([
            'media_asset_id' => $mediaId,
            'flight_session_id' => $context['flight_id'],
            'uploaded_by_user_id' => $context['user']->user_id,
            'file_name' => 'processing.jpg',
            'file_type' => 'image',
            'mime_type' => 'image/jpeg',
            'file_size_bytes' => 1024,
            'storage_key' => 'media/'.$mediaId.'/processing.jpg',
            'processing_status' => 'processing',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->deleteJson('/api/v1/media/'.$mediaId);
        $response->assertStatus(409);

        $raw = DB::table('media_assets')->where('media_asset_id', $mediaId)->first();
        $this->assertFalse((bool) $raw->is_deleted);
        $this->assertNull($raw->deleted_at);
    }
}
