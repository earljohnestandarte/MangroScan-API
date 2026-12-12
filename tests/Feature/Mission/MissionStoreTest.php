<?php

namespace Tests\Feature\Mission;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class MissionStoreTest extends TestCase
{
    use RefreshDatabase;

    // [MSN-02] Creation persists one normalized planned mission and immutable audit.
    public function test_it_creates_a_planned_mission(): void
    {
        $g = $this->graph();
        $response = $this->withHeaders(['Authorization' => 'Bearer '.$g['token'], 'X-Request-ID' => 'req_msn_02', 'User-Agent' => 'Mission Test'])
            ->postJson('/api/v1/missions', $this->payload($g));
        $response->assertCreated()->assertJsonPath('data.site_id', $g['site_id'])
            ->assertJsonPath('data.mission_code', 'MSN-NEW')->assertJsonPath('data.status', 'planned')
            ->assertJsonPath('data.coverage_target_hectares', '12.5000')->assertJsonPath('meta.request_id', 'req_msn_02');
        $id = $response->json('data.mission_id');
        $this->assertDatabaseHas('survey_missions', ['mission_id' => $id, 'created_by' => $g['actor_id'], 'mission_status' => 'planned']);
        $audit = AuditLog::query()->sole();
        $this->assertSame('mission.create', $audit->action);
        $this->assertSame($id, $audit->record_id);
        $this->assertSame('MSN-NEW', $audit->new_values['mission_code']);
        $this->assertSame('req_msn_02', $audit->request_id);
    }

    // [MSN-02] Required fields, unique code, planning order, and numeric scale are validated.
    public function test_it_validates_mission_creation(): void
    {
        $g = $this->graph();
        $this->withToken($g['token'])->postJson('/api/v1/missions', $this->payload($g))->assertCreated();
        $this->withToken($g['token'])->postJson('/api/v1/missions', [
            'site_id' => 'invalid', 'mission_code' => ' msn-new ', 'mission_title' => ' ',
            'mission_objective' => '', 'planned_start_at' => '2026-08-12T10:00:00Z',
            'planned_end_at' => '2026-08-12T09:00:00Z', 'coverage_target_hectares' => '1.23456',
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'site_id', 'mission_code', 'mission_title', 'mission_objective', 'planned_end_at', 'coverage_target_hectares',
        ], 'error.details');
        $this->assertDatabaseCount('survey_missions', 1);
    }

    public function test_it_persists_valid_coverage_and_rejects_a_crossing_polygon(): void
    {
        $g = $this->graph();
        $coverage = ['type' => 'Polygon', 'coordinates' => [[[123, 9], [124, 9], [124, 10], [123, 10], [123, 9]]]];
        $invalid = ['type' => 'Polygon', 'coordinates' => [[[123, 9], [124, 10], [124, 9], [123, 10], [123, 9]]]];
        $this->withToken($g['token'])->postJson('/api/v1/missions', $this->payload($g) + ['planned_coverage' => $invalid])
            ->assertUnprocessable()->assertJsonValidationErrors('planned_coverage', 'error.details');
        $mission = $this->postJson('/api/v1/missions', $this->payload($g) + ['planned_coverage' => $coverage])
            ->assertCreated()->assertJsonPath('data.planned_coverage.coordinates', $coverage['coordinates'])->json('data');
        $persisted = DB::table('survey_missions')->where('mission_id', $mission['mission_id'])->value('planned_coverage');
        $this->assertEquals($coverage, json_decode($persisted, true, flags: JSON_THROW_ON_ERROR));
    }

    // [MSN-02] Foreign and missing site UUIDs are hidden.
    public function test_it_hides_unavailable_sites(): void
    {
        $g = $this->graph();
        foreach ([$g['foreign_site_id'], (string) Str::uuid()] as $id) {
            $p = $this->payload($g);
            $p['site_id'] = $id;
            $this->withToken($g['token'])->postJson('/api/v1/missions', $p)->assertNotFound();
        }
        $this->assertDatabaseCount('survey_missions', 0);
    }

    // [MSN-02] Audit failure rolls creation back.
    public function test_it_rolls_back_when_audit_fails(): void
    {
        $g = $this->graph();
        $audit = Mockery::mock(AuditLogger::class);
        $audit->shouldReceive('record')->once()->andThrow(new RuntimeException('down'));
        $this->app->instance(AuditLogger::class, $audit);
        $this->withToken($g['token'])->postJson('/api/v1/missions', $this->payload($g))->assertInternalServerError();
        $this->assertDatabaseCount('survey_missions', 0);
    }

    // [MSN-02] Authentication and current-tenant missions.create are mandatory.
    public function test_it_enforces_authentication_and_permission(): void
    {
        $this->postJson('/api/v1/missions', [])->assertUnauthorized();
        $g = $this->graph(local: false);
        $this->withToken($g['token'])->postJson('/api/v1/missions', $this->payload($g))->assertForbidden()
            ->assertJsonPath('error.details.required_permission', 'missions.create');
    }

    // [MSN-02] A foreign role cannot authorize creation.
    public function test_it_rejects_a_foreign_role_grant(): void
    {
        $g = $this->graph(local: false, foreign: true);
        $this->withToken($g['token'])->postJson('/api/v1/missions', $this->payload($g))->assertForbidden();
    }

    // [MSN-02] Throttling prevents a second mission and audit.
    public function test_it_rate_limits_creation(): void
    {
        config(['mangroscan.auth.authenticated_requests_per_minute' => 1]);
        $g = $this->graph();
        $this->withToken($g['token'])->postJson('/api/v1/missions', $this->payload($g))->assertCreated();
        $p = $this->payload($g);
        $p['mission_code'] = 'MSN-SECOND';
        $this->withToken($g['token'])->postJson('/api/v1/missions', $p)->assertTooManyRequests();
        $this->assertDatabaseCount('survey_missions', 1);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_seeded_researcher_can_create_manual_and_autonomous_missions_while_operator_is_denied(): void
    {
        config(['mangroscan.seed_user_password' => 'password']);
        $this->seed(\Database\Seeders\DatabaseSeeder::class);

        $researcher = User::query()->where('email', 'researcher@mangroscan.test')->firstOrFail();
        $operator = User::query()->where('email', 'operator@mangroscan.test')->firstOrFail();
        $specialist = User::query()->where('email', 'specialist@mangroscan.test')->firstOrFail();

        $siteId = (string) Str::uuid();
        $foreignOrgId = (string) Str::uuid();
        $foreignSiteId = (string) Str::uuid();
        $droneId = (string) Str::uuid();
        $coverage = ['type' => 'Polygon', 'coordinates' => [[[123.30, 9.30], [123.31, 9.30], [123.31, 9.31], [123.30, 9.31], [123.30, 9.30]]]];

        DB::table('survey_sites')->insert([
            'site_id' => $siteId,
            'organization_id' => $researcher->organization_id,
            'site_name' => 'Researcher Seeded Site',
            'site_code' => 'RES-SITE-01',
            'province' => 'Negros Oriental',
            'city_municipality' => 'Bais',
            'environment_type' => 'estuarine',
            'status' => 'active',
            'created_by' => $researcher->user_id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('organizations')->insert([
            'organization_id' => $foreignOrgId,
            'organization_name' => 'Foreign Org',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $foreignUserId = (string) Str::uuid();
        $this->user($foreignUserId, $foreignOrgId, 'foreign-user@example.test');
        $this->site($foreignSiteId, $foreignOrgId, $foreignUserId, 'FOREIGN-RES-SITE');

        DB::table('drones')->insert([
            'drone_id' => $droneId,
            'organization_id' => $researcher->organization_id,
            'drone_name' => 'Survey Drone 1',
            'serial_number' => 'SN-RES-01',
            'model' => 'Matrice 350',
            'status' => 'available',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $researcherToken = $researcher->createToken('Researcher test', ['*'], now()->addHour())->plainTextToken;
        $operatorToken = $operator->createToken('Operator test', ['*'], now()->addHour())->plainTextToken;
        $specialistToken = $specialist->createToken('Specialist test', ['*'], now()->addHour())->plainTextToken;

        $mission = $this->withToken($researcherToken)->postJson('/api/v1/missions', [
            'site_id' => $siteId,
            'mission_code' => 'RES-MSN-001',
            'mission_title' => 'Researcher Authorized Mission',
            'mission_objective' => 'Manual and autonomous flight verification',
            'planned_start_at' => '2026-08-12T08:00:00Z',
            'planned_end_at' => '2026-08-12T10:00:00Z',
            'coverage_target_hectares' => '8.5000',
            'planned_coverage' => $coverage,
        ])->assertCreated()->json('data');

        // Manual flight does not require waypoints.
        $this->withToken($researcherToken)->postJson('/api/v1/missions/'.$mission['mission_id'].'/flights', [
            'drone_id' => $droneId,
            'pilot_user_id' => $operator->user_id,
            'flight_code' => 'FLT-MAN-01',
            'flight_mode' => 'manual',
            'planned_altitude_meters' => 45,
        ])->assertCreated();

        // Autonomous flight with waypoints succeeds.
        $this->withToken($researcherToken)->postJson('/api/v1/missions/'.$mission['mission_id'].'/flights', [
            'drone_id' => $droneId,
            'pilot_user_id' => $operator->user_id,
            'flight_code' => 'FLT-AUTO-01',
            'flight_mode' => 'autonomous',
            'planned_altitude_meters' => 60,
            'waypoints' => [
                ['sequence_no' => 0, 'location' => ['type' => 'Point', 'coordinates' => [123.301, 9.301]], 'altitude_meters' => 60, 'speed_mps' => 5, 'action' => 'capture'],
                ['sequence_no' => 1, 'location' => ['type' => 'Point', 'coordinates' => [123.302, 9.302]], 'altitude_meters' => 60, 'speed_mps' => 5, 'action' => 'capture'],
            ],
        ])->assertCreated();

        // Foreign org site remains blocked for Researcher.
        $this->withToken($researcherToken)->postJson('/api/v1/missions', [
            'site_id' => $foreignSiteId,
            'mission_code' => 'RES-MSN-FOREIGN',
            'mission_title' => 'Unauthorized Org Mission',
            'mission_objective' => 'Should be hidden',
        ])->assertNotFound();

        // Operator and Specialist remain restricted from creating missions.
        foreach ([$operatorToken, $specialistToken] as $restrictedToken) {
            $this->app['auth']->forgetGuards();
            $this->withToken($restrictedToken)->postJson('/api/v1/missions', [
                'site_id' => $siteId,
                'mission_code' => 'RES-MSN-DENIED',
                'mission_title' => 'Denied Mission',
                'mission_objective' => 'Unauthorized role',
            ])->assertForbidden()->assertJsonPath('error.details.required_permission', 'missions.create');
        }
    }

    /** @param array<string,string> $g @return array<string,mixed> */
    private function payload(array $g): array
    {
        return ['site_id' => $g['site_id'], 'mission_code' => ' msn-new ', 'mission_title' => ' Coastal Survey ',
            'mission_objective' => ' Map mangrove growth ', 'planned_start_at' => '2026-08-12T08:00:00Z',
            'planned_end_at' => '2026-08-12T10:00:00Z', 'coverage_target_hectares' => '12.5000'];
    }

    /** @return array{actor_id:string,site_id:string,foreign_site_id:string,token:string} */
    private function graph(bool $local = true, bool $foreign = false): array
    {
        $org = (string) Str::uuid();
        $foreignOrg = (string) Str::uuid();
        $actor = (string) Str::uuid();
        $foreignUser = (string) Str::uuid();
        $role = (string) Str::uuid();
        $foreignRole = (string) Str::uuid();
        $permission = (string) Str::uuid();
        $site = (string) Str::uuid();
        $foreignSite = (string) Str::uuid();
        DB::table('organizations')->insert([
            ['organization_id' => $org, 'organization_name' => 'Current', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $foreignOrg, 'organization_name' => 'Foreign', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]]);
        $this->user($actor, $org, 'mission-create@example.test');
        $this->user($foreignUser, $foreignOrg, 'foreign-mission-create@example.test');
        DB::table('roles')->insert([
            ['role_id' => $role, 'organization_id' => $org, 'role_name' => 'Creator', 'role_code' => 'creator', 'created_at' => now(), 'updated_at' => now()],
            ['role_id' => $foreignRole, 'organization_id' => $foreignOrg, 'role_name' => 'Foreign Creator', 'role_code' => 'foreign_creator', 'created_at' => now(), 'updated_at' => now()]]);
        DB::table('permissions')->insert(['permission_id' => $permission, 'permission_code' => 'missions.create', 'permission_name' => 'Create missions', 'created_at' => now(), 'updated_at' => now()]);
        if ($local || $foreign) {
            $assigned = $foreign ? $foreignRole : $role;
            DB::table('role_permissions')->insert(['role_id' => $assigned, 'permission_id' => $permission, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('user_roles')->insert(['user_id' => $actor, 'role_id' => $assigned, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->site($site, $org, $actor, 'CREATE-SITE');
        $this->site($foreignSite, $foreignOrg, $foreignUser, 'FOREIGN-CREATE-SITE');

        return ['actor_id' => $actor, 'site_id' => $site, 'foreign_site_id' => $foreignSite, 'token' => User::query()->findOrFail($actor)->createToken('Mission create test', ['*'], now()->addHour())->plainTextToken];
    }

    private function user(string $id, string $org, string $email): void
    {
        DB::table('users')->insert(['user_id' => $id, 'organization_id' => $org, 'first_name' => 'Mission', 'last_name' => 'Creator', 'email' => $email, 'password' => Hash::make('password'), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function site(string $id, string $org, string $creator, string $code): void
    {
        DB::table('survey_sites')->insert(['site_id' => $id, 'organization_id' => $org, 'site_name' => $code, 'site_code' => $code, 'province' => 'Negros Oriental', 'city_municipality' => 'Dumaguete', 'environment_type' => 'estuarine', 'status' => 'active', 'created_by' => $creator, 'created_at' => now(), 'updated_at' => now()]);
    }
}
