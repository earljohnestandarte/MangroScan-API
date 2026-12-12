<?php

namespace Tests\Feature\Rbac;

use App\Models\User;
use App\Services\Auth\EffectiveAccessService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DeveloperUserSeeder;
use Database\Seeders\RbacSeedData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BuildsApiIdentity;
use Tests\TestCase;

class RbacSeederTest extends TestCase
{
    use BuildsApiIdentity, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mangroscan.seed_user_password' => 'password']);
    }

    public function test_seeders_create_the_deterministic_rbac_graph_idempotently(): void
    {
        $this->seed(DatabaseSeeder::class);

        $ids = [
            'organizations' => DB::table('organizations')->pluck('organization_id')->all(),
            'roles' => DB::table('roles')->orderBy('role_code')->pluck('role_id')->all(),
            'users' => DB::table('users')->orderBy('email')->pluck('user_id')->all(),
        ];
        $hashes = DB::table('users')->orderBy('email')->pluck('password')->all();

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('organizations', 1);
        $this->assertDatabaseCount('permissions', count(RbacSeedData::PERMISSIONS));
        $this->assertDatabaseCount('roles', count(RbacSeedData::ROLES));
        $this->assertDatabaseCount('role_permissions', array_sum(array_map('count', RbacSeedData::ROLE_PERMISSIONS)));
        $this->assertDatabaseCount('users', count(RbacSeedData::USERS));
        $this->assertDatabaseCount('user_roles', count(RbacSeedData::USERS));
        $this->assertSame($ids['organizations'], DB::table('organizations')->pluck('organization_id')->all());
        $this->assertSame($ids['roles'], DB::table('roles')->orderBy('role_code')->pluck('role_id')->all());
        $this->assertSame($ids['users'], DB::table('users')->orderBy('email')->pluck('user_id')->all());
        $this->assertSame($hashes, DB::table('users')->orderBy('email')->pluck('password')->all());

        foreach (RbacSeedData::USERS as $email => $definition) {
            $user = User::query()->where('email', $email)->firstOrFail();
            $this->assertSame(RbacSeedData::ORGANIZATION_ID, $user->organization_id);
            $this->assertSame('active', $user->status);
            $this->assertNotNull($user->email_verified_at);
            $this->assertTrue(Hash::check('password', $user->password));
            $this->assertSame([$definition['role']], $user->roles()->pluck('role_code')->all());
        }
    }

    public function test_seeded_users_receive_the_exact_effective_permission_matrix(): void
    {
        $this->seed(DatabaseSeeder::class);
        $service = app(EffectiveAccessService::class);

        foreach (RbacSeedData::USERS as $email => $definition) {
            $access = $service->rolesAndPermissions(User::query()->where('email', $email)->firstOrFail());
            $expected = RbacSeedData::ROLE_PERMISSIONS[$definition['role']];
            sort($expected);

            $this->assertSame([RbacSeedData::ROLES[$definition['role']]['name']], $access['roles']);
            $this->assertSame($expected, $access['permissions']);
        }
    }

    public function test_seeded_researcher_can_archive_a_planned_mission_and_keep_its_history(): void
    {
        $this->seed(DatabaseSeeder::class);
        $researcher = User::query()->where('email', 'researcher@mangroscan.test')->firstOrFail();
        $mission = $this->missionLineage($researcher->organization_id, $researcher->user_id, 'RBAC-ARCHIVE');
        $path = '/api/v1/missions/'.$mission['mission_id'];
        $token = $this->login($researcher->email);

        $this->app['auth']->forgetGuards();
        $permissions = $this->withToken($token)->getJson('/api/v1/auth/permissions')
            ->assertOk()->json('data.permissions');
        $this->assertContains('missions.delete', $permissions);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->deleteJson($path)->assertConflict();
        $this->assertDatabaseHas('survey_missions', ['mission_id' => $mission['mission_id'], 'deleted_at' => null]);

        DB::table('survey_missions')->where('mission_id', $mission['mission_id'])->update([
            'mission_status' => 'planned',
            'approved_by' => $researcher->user_id,
        ]);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->deleteJson($path)->assertNoContent();

        $this->assertSoftDeleted('survey_missions', ['mission_id' => $mission['mission_id']]);
        $this->assertDatabaseHas('flight_sessions', ['flight_session_id' => $mission['flight_id']]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'mission.delete',
            'record_id' => $mission['mission_id'],
            'user_id' => $researcher->user_id,
        ]);
        $this->assertNotContains($mission['mission_id'], array_column(
            $this->withToken($token)->getJson('/api/v1/missions')->assertOk()->json('data'),
            'mission_id',
        ));
    }

    public function test_ac002_researcher_denials_preserve_records_and_audit_each_attempt(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('public');
        $researcher = User::query()->where('email', 'researcher@mangroscan.test')->firstOrFail();
        $mission = $this->missionLineage($researcher->organization_id, $researcher->user_id, 'QA-AC02');
        $admin = RbacSeedData::USERS['admin@mangroscan.test']['id'];
        $session = (string) Str::uuid();
        $detection = (string) Str::uuid();
        DB::table('validation_sessions')->insert([
            'validation_session_id' => $session,
            'mission_id' => $mission['mission_id'], 'site_id' => $mission['site_id'],
            'validated_by' => RbacSeedData::USERS['specialist@mangroscan.test']['id'],
            'validation_date' => now()->toDateString(), 'method' => 'ground_survey', 'status' => 'open',
        ]);
        DB::table('tree_observations')->insert([
            'tree_observation_id' => $detection,
            'mission_id' => $mission['mission_id'], 'flight_session_id' => $mission['flight_id'],
            'tree_code' => 'QA-AC02-001', 'validation_status' => 'unvalidated', 'detection_confidence' => 0.85,
            'tree_location' => DB::getDriverName() === 'pgsql'
                ? DB::raw('ST_SetSRID(ST_MakePoint(123.2, 9.1), 4326)')
                : json_encode(['type' => 'Point', 'coordinates' => [123.2, 9.1]]),
        ]);
        $token = $this->login($researcher->email);
        $requests = [
            ['GET', '/api/v1/users', 'users.manage'],
            ['POST', '/api/v1/flights/'.$mission['flight_id'].'/media/uploads', 'media.upload'],
            ['POST', '/api/v1/uploads/image', 'media.upload'],
            ['POST', '/api/v1/processing-jobs', 'processing_jobs.create'],
            ['POST', '/api/v1/validation-sessions/'.$session.'/decisions', 'validation.decide'],
            ['GET', '/api/v1/audit-logs', 'audit.read'],
            ['DELETE', '/api/v1/users/'.$admin, 'users.manage'],
        ];

        foreach ($requests as $index => [$method, $url, $permission]) {
            $requestId = 'qa-researcher-denial-'.$index;
            $this->app['auth']->forgetGuards();
            $this->withToken($token)->withHeader('X-Request-ID', $requestId)->json($method, $url)
                ->assertForbidden()->assertJsonPath('error.details.required_permission', $permission);
            $this->assertDatabaseHas('audit_logs', [
                'action' => 'access.denied', 'user_id' => $researcher->user_id, 'request_id' => $requestId,
            ]);
        }

        $this->assertSame(count($requests), DB::table('audit_logs')
            ->where('action', 'access.denied')->where('user_id', $researcher->user_id)->count());
        $this->assertDatabaseHas('users', ['user_id' => $admin, 'deleted_at' => null]);
        $this->assertDatabaseHas('survey_missions', [
            'mission_id' => $mission['mission_id'], 'mission_title' => 'QA-AC02 Mission',
        ]);
        $this->assertDatabaseCount('survey_missions', 1);
        $this->assertDatabaseCount('upload_sessions', 0);
        $this->assertDatabaseCount('media_assets', 0);
        $this->assertDatabaseCount('processing_jobs', 0);
        $this->assertDatabaseCount('validation_matches', 0);
        $this->assertDatabaseHas('tree_observations', [
            'tree_observation_id' => $detection, 'validation_status' => 'unvalidated', 'final_species_id' => null,
        ]);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    // [UM-003c] The last active administrator cannot be demoted or deactivated.
    public function test_last_administrator_cannot_be_demoted_or_deactivated(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::query()->where('email', 'admin@mangroscan.test')->firstOrFail();
        $researcherRoleId = DB::table('roles')
            ->where('role_code', 'researcher')
            ->value('role_id');
        $token = $this->login($admin->email);

        $this->withToken($token)
            ->putJson('/api/v1/users/'.$admin->user_id.'/roles', ['role_ids' => [$researcherRoleId]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role_ids'], 'error.details');
        $this->assertDatabaseHas('user_roles', [
            'user_id' => $admin->user_id,
            'role_id' => RbacSeedData::ROLES['system_administrator']['id'],
        ]);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->postJson('/api/v1/users/'.$admin->user_id.'/activation', [
                'is_active' => false,
                'reason' => 'Administrator protection check',
            ])
            ->assertConflict()
            ->assertJsonPath('error.message', 'You cannot deactivate your own account.');
        $this->assertDatabaseHas('users', [
            'user_id' => $admin->user_id,
            'status' => 'active',
        ]);
    }

    public function test_qa_and_restoration_migrations_enforce_researcher_permissions_correctly(): void
    {
        $this->seed(DatabaseSeeder::class);
        $researcher = User::query()->where('email', 'researcher@mangroscan.test')->firstOrFail();
        $role = $researcher->roles()->firstOrFail();
        $deniedGrant = DB::table('permissions')->where('permission_code', 'validation.decide')->value('permission_id');
        $role->permissions()->attach($deniedGrant);

        $qaMigration = require database_path('migrations/2026_12_02_000004_enforce_researcher_qa_permission_denials.php');
        $qaMigration->up();
        $this->assertDatabaseMissing('role_permissions', ['role_id' => $role->role_id, 'permission_id' => $deniedGrant]);

        $restoreMigration = require database_path('migrations/2026_12_12_000003_restore_researcher_mission_planning_permissions.php');
        $restoreMigration->up();

        $access = app(EffectiveAccessService::class)->rolesAndPermissions($researcher);
        $this->assertContains('reports.generate', $access['permissions']);
        $this->assertContains('missions.create', $access['permissions']);
        $this->assertContains('missions.update', $access['permissions']);
        $this->assertContains('missions.complete', $access['permissions']);
        $this->assertNotContains('validation.decide', $access['permissions']);
        $this->assertNotContains('media.upload', $access['permissions']);
        $operator = User::query()->where('email', 'operator@mangroscan.test')->firstOrFail();
        $this->assertContains('media.upload', app(EffectiveAccessService::class)->rolesAndPermissions($operator)['permissions']);
    }

    // [AUTH-01, AUTH-02, AUTH-08] Every seeded role can authenticate and refresh its effective access.
    public function test_all_seeded_roles_can_login_and_read_their_effective_access(): void
    {
        $this->seed(DatabaseSeeder::class);

        foreach (RbacSeedData::USERS as $email => $definition) {
            $login = $this->postJson('/api/v1/auth/login', [
                'email' => $email,
                'password' => 'password',
                'device_name' => 'RBAC seeder test',
            ])->assertOk()
                ->assertJsonPath('data.user.email', $email)
                ->assertJsonPath('data.roles.0', RbacSeedData::ROLES[$definition['role']]['name']);

            $token = $login->json('data.access_token');
            $this->app['auth']->forgetGuards();
            $this->withToken($token)->getJson('/api/v1/auth/me')
                ->assertOk()
                ->assertJsonPath('data.user.email', $email)
                ->assertJsonPath('data.roles.0', RbacSeedData::ROLES[$definition['role']]['name']);
            $this->app['auth']->forgetGuards();
            $this->withToken($token)->getJson('/api/v1/auth/permissions')
                ->assertOk()
                ->assertJsonPath('data.roles.0', RbacSeedData::ROLES[$definition['role']]['name']);
        }
    }

    // [AUD-01, SITE-01, RPT-01] Seeded roles pass representative positive and negative checks.
    public function test_seeded_roles_enforce_representative_endpoint_authorization(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = $this->login('admin@mangroscan.test');
        $researcher = $this->login('researcher@mangroscan.test');
        $specialist = $this->login('specialist@mangroscan.test');

        $this->app['auth']->forgetGuards();
        $this->withToken($admin)->getJson('/api/v1/audit-logs')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($admin)->postJson('/api/v1/drones', [
            'drone_name' => 'Seeded Administrator Drone',
            'status' => 'available',
        ])->assertCreated();
        $this->app['auth']->forgetGuards();
        $this->withToken($researcher)->getJson('/api/v1/sites')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($researcher)->getJson('/api/v1/drones')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($specialist)->getJson('/api/v1/reports')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($researcher)->getJson('/api/v1/audit-logs')
            ->assertForbidden()->assertJsonPath('error.details.required_permission', 'audit.read');
        $this->app['auth']->forgetGuards();
        $this->withToken($specialist)->getJson('/api/v1/users')
            ->assertForbidden()->assertJsonPath('error.details.required_permission', 'users.manage');
        $this->app['auth']->forgetGuards();
        $this->withToken($specialist)->getJson('/api/v1/drones')
            ->assertForbidden()->assertJsonPath('error.details.required_permission', 'drones.read');
        $this->app['auth']->forgetGuards();
        $this->withToken($researcher)->postJson('/api/v1/drones', [
            'drone_name' => 'Unauthorized Researcher Drone',
            'status' => 'available',
        ])->assertForbidden()->assertJsonPath('error.details.required_permission', 'drones.manage');
        $this->app['auth']->forgetGuards();
        $this->withToken($admin)->getJson('/api/v1/missions')
            ->assertForbidden()->assertJsonPath('error.details.required_permission', 'missions.read');
    }

    // [SITE-03] A seeded Researcher cannot enumerate a foreign organization's site.
    public function test_seeded_researcher_cannot_read_a_foreign_organization_site(): void
    {
        $this->seed(DatabaseSeeder::class);
        $foreignOrganizationId = (string) Str::uuid();
        $foreignSiteId = (string) Str::uuid();

        DB::table('organizations')->insert([
            'organization_id' => $foreignOrganizationId,
            'organization_name' => 'Foreign RBAC Organization',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('survey_sites')->insert([
            'site_id' => $foreignSiteId,
            'organization_id' => $foreignOrganizationId,
            'site_name' => 'Foreign Site',
            'site_code' => 'RBAC-FOREIGN-SITE',
            'province' => 'Palawan',
            'city_municipality' => 'Puerto Princesa',
            'environment_type' => 'mangrove',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $token = $this->login('researcher@mangroscan.test');
        $this->app['auth']->forgetGuards();
        $this->withToken($token)
            ->getJson('/api/v1/sites/'.$foreignSiteId)
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_database_seeding_never_creates_developer_users_in_production(): void
    {
        $this->seed(DatabaseSeeder::class);
        DB::table('user_roles')->delete();
        DB::table('users')->delete();
        $originalEnvironment = app()->environment();

        try {
            app()->detectEnvironment(fn (): string => 'production');
            app(DeveloperUserSeeder::class)->run();
            $this->assertDatabaseCount('users', 0);
            $this->assertDatabaseCount('roles', 4);
            $this->assertDatabaseCount('permissions', count(RbacSeedData::PERMISSIONS));
        } finally {
            app()->detectEnvironment(fn (): string => $originalEnvironment);
        }
    }

    private function login(string $email): string
    {
        $this->app['auth']->forgetGuards();

        return (string) $this->postJson('/api/v1/auth/login', [
            'email' => $email,
            'password' => 'password',
            'device_name' => 'RBAC endpoint test',
        ])->assertOk()->json('data.access_token');
    }
}
