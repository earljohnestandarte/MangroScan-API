<?php

namespace Tests\Feature\Notification;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationDispatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_assigning_mission_team_dispatches_notifications_to_members(): void
    {
        $g = $this->createGraph();

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$g['token'],
            'X-Request-ID' => 'req_team_dispatch_01',
        ])->putJson('/api/v1/missions/'.$g['mission_id'].'/team', [
            'members' => [
                ['user_id' => $g['pilot_id'], 'team_role' => 'pilot'],
                ['user_id' => $g['validator_id'], 'team_role' => 'validator'],
            ],
        ]);

        $response->assertOk();

        // Pilot should have received mission_assigned notification
        $this->assertDatabaseHas('notification_logs', [
            'user_id' => $g['pilot_id'],
            'notification_type' => 'mission_assigned',
            'is_read' => false,
        ]);

        // Validator should have received mission_assigned notification
        $this->assertDatabaseHas('notification_logs', [
            'user_id' => $g['validator_id'],
            'notification_type' => 'mission_assigned',
            'is_read' => false,
        ]);

        // Pilot can query their unread count and see 1 unread notification
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $unreadResponse = $this->withToken($g['pilot_token'])
            ->getJson('/api/v1/notifications/unread-count');
        $unreadResponse->assertOk()->assertJsonPath('data.unread_count', 1);

        // Pilot can list their notifications and see the mission assignment
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $listResponse = $this->withToken($g['pilot_token'])
            ->getJson('/api/v1/notifications');
        $listResponse->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.notification_type', 'mission_assigned')
            ->assertJsonPath('data.0.is_read', false);
    }

    public function test_creating_flight_dispatches_notification_to_pilot(): void
    {
        $g = $this->createGraph();

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$g['token'],
            'X-Request-ID' => 'req_flt_dispatch_01',
        ])->postJson('/api/v1/missions/'.$g['mission_id'].'/flights', [
            'drone_id' => $g['drone_id'],
            'pilot_user_id' => $g['pilot_id'],
            'flight_code' => 'FLT-NOTIF-01',
            'flight_mode' => 'manual',
            'planned_altitude_meters' => 50.0,
            'notes' => 'Notification test flight',
        ]);

        $response->assertCreated();

        // Pilot should have received flight_assigned notification
        $this->assertDatabaseHas('notification_logs', [
            'user_id' => $g['pilot_id'],
            'notification_type' => 'flight_assigned',
            'is_read' => false,
        ]);

        // Pilot sees the notification in their list
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        $listResponse = $this->withToken($g['pilot_token'])
            ->getJson('/api/v1/notifications');
        $listResponse->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.notification_type', 'flight_assigned');
    }

    public function test_approving_mission_dispatches_notification_to_team(): void
    {
        $g = $this->createGraph();

        // Assign pilot to team
        $this->withToken($g['token'])->putJson('/api/v1/missions/'.$g['mission_id'].'/team', [
            'members' => [
                ['user_id' => $g['pilot_id'], 'team_role' => 'pilot'],
            ],
        ])->assertOk();

        // Approve mission
        $this->flushHeaders();
        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$g['approver_token'],
            'X-Request-ID' => 'req_appr_dispatch_01',
        ])->postJson('/api/v1/missions/'.$g['mission_id'].'/approve', [
            'decision' => 'approved',
            'notes' => 'Looks good',
        ]);

        $response->assertOk();

        // Both pilot and creator should have received mission_approved notification
        $this->assertDatabaseHas('notification_logs', [
            'user_id' => $g['pilot_id'],
            'notification_type' => 'mission_approved',
            'is_read' => false,
        ]);

        $this->assertDatabaseHas('notification_logs', [
            'user_id' => $g['actor_id'],
            'notification_type' => 'mission_approved',
            'is_read' => false,
        ]);
    }

    /** @return array<string, mixed> */
    private function createGraph(): array
    {
        $orgId = (string) Str::uuid();
        $siteId = (string) Str::uuid();
        $actorId = (string) Str::uuid();
        $pilotId = (string) Str::uuid();
        $validatorId = (string) Str::uuid();
        $approverId = (string) Str::uuid();
        $droneId = (string) Str::uuid();
        $missionId = (string) Str::uuid();

        DB::table('organizations')->insert([
            'organization_id' => $orgId,
            'organization_name' => 'Dispatch Org',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->createUser($actorId, $orgId, 'creator@example.test');
        $this->createUser($pilotId, $orgId, 'pilot@example.test');
        $this->createUser($validatorId, $orgId, 'validator@example.test');
        $this->createUser($approverId, $orgId, 'approver@example.test');

        // Roles & Permissions
        $roleId = (string) Str::uuid();
        DB::table('roles')->insert([
            'role_id' => $roleId,
            'organization_id' => $orgId,
            'role_name' => 'Manager',
            'role_code' => 'manager_'.Str::random(6),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $permissions = [
            'missions.create',
            'missions.read',
            'missions.update',
            'missions.approve',
            'mission_team.manage',
            'flights.create',
            'flights.read',
            'notifications.read',
        ];

        foreach ($permissions as $code) {
            $permId = DB::table('permissions')->where('permission_code', $code)->value('permission_id');
            if (! $permId) {
                $permId = (string) Str::uuid();
                DB::table('permissions')->insert([
                    'permission_id' => $permId,
                    'permission_code' => $code,
                    'permission_name' => Str::headline($code),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            DB::table('role_permissions')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $permId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('user_roles')->insert([
            ['user_id' => $actorId, 'role_id' => $roleId, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $pilotId, 'role_id' => $roleId, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $validatorId, 'role_id' => $roleId, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $approverId, 'role_id' => $roleId, 'created_at' => now(), 'updated_at' => now()],
        ]);

        // Survey Site
        DB::table('survey_sites')->insert([
            'site_id' => $siteId,
            'organization_id' => $orgId,
            'site_code' => 'STE-DISPATCH',
            'site_name' => 'Dispatch Site',
            'province' => 'Negros Oriental',
            'city_municipality' => 'Dumaguete',
            'environment_type' => 'estuarine',
            'created_by' => $actorId,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Drone
        DB::table('drones')->insert([
            'drone_id' => $droneId,
            'organization_id' => $orgId,
            'drone_name' => 'Dispatch Drone',
            'model' => 'Matrice 300',
            'serial_number' => 'SN-DISPATCH-'.Str::random(4),
            'status' => 'available',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Mission
        DB::table('survey_missions')->insert([
            'mission_id' => $missionId,
            'site_id' => $siteId,
            'mission_code' => 'MSN-DISP-01',
            'mission_title' => 'Dispatch Mission',
            'mission_objective' => 'Objective',
            'mission_status' => 'planned',
            'created_by' => $actorId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $token = $this->createToken($actorId, $orgId);
        $pilotToken = $this->createToken($pilotId, $orgId);
        $approverToken = $this->createToken($approverId, $orgId);

        return [
            'token' => $token,
            'pilot_token' => $pilotToken,
            'approver_token' => $approverToken,
            'mission_id' => $missionId,
            'actor_id' => $actorId,
            'pilot_id' => $pilotId,
            'validator_id' => $validatorId,
            'drone_id' => $droneId,
        ];
    }

    private function createUser(string $userId, string $orgId, string $email): void
    {
        DB::table('users')->insert([
            'user_id' => $userId,
            'organization_id' => $orgId,
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => $email,
            'password' => Hash::make('Secret123!'),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createToken(string $userId, string $orgId): string
    {
        /** @var User $user */
        $user = User::query()->findOrFail($userId);

        return $user->createToken('test', ['*'], now()->addHour())->plainTextToken;
    }
}
