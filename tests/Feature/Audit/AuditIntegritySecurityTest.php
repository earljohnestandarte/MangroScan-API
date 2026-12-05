<?php

namespace Tests\Feature\Audit;

use App\Models\AuditLog;
use App\Models\TreeObservation;
use App\Models\User;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RbacSeedData;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class AuditIntegritySecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            OrganizationSeeder::class,
            PermissionSeeder::class,
            RoleSeeder::class,
            RolePermissionSeeder::class,
        ]);
    }

    public function test_audit_logs_expose_usernames_outcomes_search_and_immutability(): void
    {
        $admin = $this->makeUser('admin-aud@example.test', 'sysadmin_aud', 'system_administrator');
        $researcher = $this->makeUser('res-aud@example.test', 'researcher_aud', 'researcher');
        $operator = $this->makeUser('operator-aud@example.test', 'operator_aud', 'drone_operator');

        // Unauthorized Researcher attempts to view Audit Logs (AC-002d, SY-004)
        $resToken = $researcher->createToken('res')->plainTextToken;
        $this->withToken($resToken)->getJson('/api/v1/audit-logs')->assertForbidden();

        // Failed login attempt never records plaintext password (SY-004)
        $this->postJson('/api/v1/auth/login', [
            'email' => 'res-aud@example.test',
            'password' => 'WrongPass-999!',
        ])->assertUnauthorized();

        // Content validation is exercised with an authorized uploader (AC-003a, SY-004).
        Storage::fake('public');
        $this->app['auth']->forgetGuards();
        $operatorToken = $operator->createToken('operator')->plainTextToken;
        $tmpPdf = tmpfile();
        fwrite($tmpPdf, "%PDF-1.4\n%fake-pdf-payload");
        $meta = stream_get_meta_data($tmpPdf);
        $badPdf = new UploadedFile($meta['uri'], 'test.jpg', 'image/jpeg', null, true);
        $this->withToken($operatorToken)
            ->post('/api/v1/uploads/image', ['image' => $badPdf, 'type' => 'drone'], ['Accept' => 'application/json'])
            ->assertUnprocessable();
        fclose($tmpPdf);

        // Double extension blocked (AC-003b)
        $tmpExe = UploadedFile::fake()->create('image.exe.jpg', 50, 'image/jpeg');
        $this->withToken($operatorToken)
            ->postJson('/api/v1/uploads/image', ['image' => $tmpExe, 'type' => 'drone'])
            ->assertUnprocessable();

        // Admin queries enriched audit logs with include_actors=1 (SY-001, SY-002, SY-004)
        $this->app['auth']->forgetGuards();
        $adminToken = $admin->createToken('admin')->plainTextToken;

        $list = $this->withToken($adminToken)
            ->getJson('/api/v1/audit-logs?include_actors=1&search=researcher_aud')
            ->assertOk()
            ->json('data');

        $this->assertNotEmpty($list);
        $actions = array_column($list, 'action');
        $this->assertContains('access.denied', $actions);
        $uploadAudit = $this->getJson('/api/v1/audit-logs?include_actors=1&search=operator_aud')
            ->assertOk()->json('data');
        $this->assertContains('media.upload.failed', array_column($uploadAudit, 'action'));

        foreach ($list as $entry) {
            $this->assertStringNotContainsString('WrongPass-999!', json_encode($entry));
            $this->assertArrayHasKey('username', $entry);
            $this->assertArrayHasKey('action_label', $entry);
            $this->assertArrayHasKey('outcome', $entry);
        }

        // Verify auth.failed entry also exists cleanly without plaintext password
        $all = $this->withToken($adminToken)
            ->getJson('/api/v1/audit-logs?include_actors=1&action=auth.failed')
            ->assertOk()
            ->json('data');
        $this->assertCount(1, $all);
        $this->assertSame('Failed', $all[0]['outcome']);
        $this->assertStringNotContainsString('WrongPass-999!', json_encode($all[0]));

        // Immutability checks (SY-003d): HTTP PATCH/DELETE rejected + model mutation blocked
        $logId = $list[0]['audit_log_id'];
        $this->withToken($adminToken)->patchJson('/api/v1/audit-logs/'.$logId, ['action' => 'tampered'])
            ->assertStatus(405);
        $this->withToken($adminToken)->deleteJson('/api/v1/audit-logs/'.$logId)
            ->assertStatus(405);

        $logModel = AuditLog::query()->findOrFail($logId);
        $this->expectException(LogicException::class);
        $logModel->update(['action' => 'tampered']);
    }

    public function test_deleting_media_asset_cascades_to_linked_detections_without_orphans(): void
    {
        $admin = $this->makeUser('admin-di@example.test', 'admin_di', 'system_administrator');
        $researcher = $this->makeUser('res-di@example.test', 'res_di', 'researcher');

        $siteId = (string) Str::uuid();
        $missionId = (string) Str::uuid();
        $droneId = (string) Str::uuid();
        $flightId = (string) Str::uuid();
        $media1 = (string) Str::uuid();
        $media2 = (string) Str::uuid();

        DB::table('survey_sites')->insert([
            'site_id' => $siteId, 'organization_id' => RbacSeedData::ORGANIZATION_ID,
            'site_code' => 'SITE-DI-01', 'site_name' => 'DI Test Site',
            'province' => 'Bohol', 'city_municipality' => 'Calape',
            'environment_type' => 'estuarine', 'status' => 'active',
            'created_by' => $researcher->user_id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('survey_missions')->insert([
            'mission_id' => $missionId, 'site_id' => $siteId,
            'mission_code' => 'MSN-DI-01', 'mission_title' => 'DI Mission',
            'mission_objective' => 'Verify cascade integrity', 'mission_status' => 'completed',
            'created_by' => $researcher->user_id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('drones')->insert([
            'drone_id' => $droneId, 'organization_id' => RbacSeedData::ORGANIZATION_ID,
            'drone_name' => 'DI Drone', 'status' => 'available', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('flight_sessions')->insert([
            'flight_session_id' => $flightId, 'mission_id' => $missionId,
            'drone_id' => $droneId, 'pilot_user_id' => $researcher->user_id,
            'flight_code' => 'FLT-DI-01', 'flight_status' => 'completed',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('media_assets')->insert([
            [
                'media_asset_id' => $media1, 'flight_session_id' => $flightId,
                'uploaded_by_user_id' => $researcher->user_id, 'file_name' => 'img1.jpg',
                'file_type' => 'image', 'mime_type' => 'image/jpeg', 'file_size_bytes' => 1024,
                'storage_key' => 'missions/m1/img1.jpg', 'processing_status' => 'completed',
                'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'media_asset_id' => $media2, 'flight_session_id' => $flightId,
                'uploaded_by_user_id' => $researcher->user_id, 'file_name' => 'img2.jpg',
                'file_type' => 'image', 'mime_type' => 'image/jpeg', 'file_size_bytes' => 1024,
                'storage_key' => 'missions/m1/img2.jpg', 'processing_status' => 'completed',
                'created_at' => now(), 'updated_at' => now(),
            ],
        ]);

        // 2 detections tied to media1, 1 detection tied to media2
        DB::table('tree_observations')->insert([
            [
                'tree_observation_id' => (string) Str::uuid(), 'mission_id' => $missionId,
                'flight_session_id' => $flightId, 'source_media_id' => $media1,
                'tree_code' => 'DI-T1', 'tree_location' => json_encode(['type' => 'Point', 'coordinates' => [123.3, 9.3]]),
                'detection_confidence' => 0.9, 'validation_status' => 'unvalidated',
                'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'tree_observation_id' => (string) Str::uuid(), 'mission_id' => $missionId,
                'flight_session_id' => $flightId, 'source_media_id' => $media1,
                'tree_code' => 'DI-T2', 'tree_location' => json_encode(['type' => 'Point', 'coordinates' => [123.31, 9.31]]),
                'detection_confidence' => 0.88, 'validation_status' => 'unvalidated',
                'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'tree_observation_id' => (string) Str::uuid(), 'mission_id' => $missionId,
                'flight_session_id' => $flightId, 'source_media_id' => $media2,
                'tree_code' => 'DI-T3', 'tree_location' => json_encode(['type' => 'Point', 'coordinates' => [123.32, 9.32]]),
                'detection_confidence' => 0.91, 'validation_status' => 'unvalidated',
                'created_at' => now(), 'updated_at' => now(),
            ],
        ]);

        // Admin deletes media1 -> media1 + its 2 detections soft-deleted, media2 & DI-T3 remain intact
        $adminToken = $admin->createToken('admin')->plainTextToken;
        $this->withToken($adminToken)->deleteJson('/api/v1/media/'.$media1)->assertNoContent();

        $this->assertSame(1, TreeObservation::query()->where('mission_id', $missionId)->count());
        $this->assertSame(0, TreeObservation::query()->where('source_media_id', $media1)->count());
        $this->assertSame(1, TreeObservation::query()->where('source_media_id', $media2)->count());
    }

    public function test_truncated_jpeg_payload_is_rejected_by_private_object_inspector(): void
    {
        $operator = $this->makeUser('upload-sec@example.test', 'upload_sec', 'drone_operator');
        $siteId = (string) Str::uuid();
        $missionId = (string) Str::uuid();
        $droneId = (string) Str::uuid();
        $flightId = (string) Str::uuid();

        DB::table('survey_sites')->insert([
            'site_id' => $siteId, 'organization_id' => RbacSeedData::ORGANIZATION_ID,
            'site_code' => 'SITE-SEC-01', 'site_name' => 'Sec Site',
            'province' => 'Bohol', 'city_municipality' => 'Calape',
            'environment_type' => 'estuarine', 'status' => 'active',
            'created_by' => $operator->user_id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('survey_missions')->insert([
            'mission_id' => $missionId, 'site_id' => $siteId,
            'mission_code' => 'MSN-SEC-01', 'mission_title' => 'Sec Mission',
            'mission_objective' => 'Verify corrupt image guard', 'mission_status' => 'in_progress',
            'created_by' => $operator->user_id, 'approved_by' => $operator->user_id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('drones')->insert([
            'drone_id' => $droneId, 'organization_id' => RbacSeedData::ORGANIZATION_ID,
            'drone_name' => 'Sec Drone', 'status' => 'available', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('flight_sessions')->insert([
            'flight_session_id' => $flightId, 'mission_id' => $missionId,
            'drone_id' => $droneId, 'pilot_user_id' => $operator->user_id,
            'flight_code' => 'FLT-SEC-01', 'flight_status' => 'flying',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Create a >256-byte JPEG with valid SOF header but truncated scan body (missing EOI \xFF\xD9, AC-003e)
        $validHeaderJpg = base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=');
        $truncated = substr((string) $validHeaderJpg, 0, -2).str_repeat("\x11\x22\x33\x44", 64);

        Storage::fake('local');
        $operatorToken = $operator->createToken('operator')->plainTextToken;
        $init = $this->withToken($operatorToken)
            ->withHeader('Idempotency-Key', 'sec-corrupt-init')
            ->postJson('/api/v1/flights/'.$flightId.'/media/uploads', [
                'file_name' => 'corrupt.jpg',
                'file_type' => 'image',
                'mime_type' => 'image/jpeg',
                'file_size_bytes' => strlen($truncated),
                'checksum_sha256' => hash('sha256', $truncated),
            ])->assertCreated()->json('data');

        Storage::disk('local')->put($init['storage_key'], $truncated);

        $this->withToken($operatorToken)
            ->withHeader('Idempotency-Key', 'sec-corrupt-complete')
            ->postJson('/api/v1/media/uploads/'.$init['upload_id'].'/complete')
            ->assertUnprocessable()
            ->assertJsonPath('error.details.file.0', 'The image could not be read.');

        $this->assertDatabaseCount('media_assets', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'media.upload.failed']);
    }

    private function makeUser(string $email, string $username, string $roleCode): User
    {
        $roleId = DB::table('roles')
            ->where('organization_id', RbacSeedData::ORGANIZATION_ID)
            ->where('role_code', $roleCode)
            ->value('role_id');

        $user = User::query()->create([
            'organization_id' => RbacSeedData::ORGANIZATION_ID,
            'first_name' => 'QA',
            'last_name' => ucfirst($roleCode),
            'username' => $username,
            'department' => 'Environmental Compliance & Monitoring',
            'email' => $email,
            'password' => Hash::make('Secret-123!'),
            'status' => 'active',
        ]);
        $user->roles()->sync([$roleId]);

        return $user;
    }
}
