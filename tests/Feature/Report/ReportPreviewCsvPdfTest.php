<?php

namespace Tests\Feature\Report;

use App\Models\User;
use Database\Seeders\OrganizationSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RbacSeedData;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReportPreviewCsvPdfTest extends TestCase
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

    public function test_researcher_can_preview_report_export_rfc4180_csv_and_download_multipage_pdf(): void
    {
        $researcher = $this->makeUser('researcher-rp@example.test', 'researcher');
        $specialist = $this->makeUser('specialist-rp@example.test', 'environmental_specialist');
        $operator = $this->makeUser('operator-rp@example.test', 'drone_operator');

        $siteId = (string) Str::uuid();
        $missionId = (string) Str::uuid();
        $droneId = (string) Str::uuid();
        $flightId = (string) Str::uuid();
        $reportId = (string) Str::uuid();
        $speciesId = (string) Str::uuid();

        DB::table('survey_sites')->insert([
            'site_id' => $siteId,
            'organization_id' => RbacSeedData::ORGANIZATION_ID,
            'site_code' => 'SITE-RP-01',
            'site_name' => 'Taklong Mangrove Reserve',
            'city_municipality' => 'Nueva Valencia',
            'province' => 'Guimaras',
            'environment_type' => 'estuarine',
            'status' => 'active',
            'created_by' => $researcher->user_id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('survey_missions')->insert([
            'mission_id' => $missionId,
            'site_id' => $siteId,
            'mission_code' => 'MSN-RP-01',
            'mission_title' => 'Taklong Q4 Baseline',
            'mission_objective' => 'Verify report export fidelity.',
            'mission_status' => 'completed',
            'actual_start_at' => '2026-11-15 08:00:00',
            'created_by' => $researcher->user_id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('drones')->insert([
            'drone_id' => $droneId,
            'organization_id' => RbacSeedData::ORGANIZATION_ID,
            'drone_name' => 'RP Test Drone',
            'status' => 'available',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('flight_sessions')->insert([
            'flight_session_id' => $flightId,
            'mission_id' => $missionId,
            'drone_id' => $droneId,
            'pilot_user_id' => $operator->user_id,
            'flight_code' => 'FLT-RP-01',
            'flight_status' => 'completed',
            'quality_status' => 'acceptable',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('mangrove_species')->insert([
            'species_id' => $speciesId,
            'scientific_name' => 'Rhizophora apiculata',
            'common_name' => 'Bakhaw Lalaki',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $specialNote = "=SUM(1,2), \"tidal\" edge\nZone José";

        $tree1 = (string) Str::uuid();
        $tree2 = (string) Str::uuid();

        DB::table('tree_observations')->insert([
            [
                'tree_observation_id' => $tree1,
                'mission_id' => $missionId,
                'flight_session_id' => $flightId,
                'tree_code' => 'T-001',
                'tree_location' => json_encode(['type' => 'Point', 'coordinates' => [122.523456, 10.412345]]),
                'detection_confidence' => 0.9412,
                'final_species_id' => $speciesId,
                'final_height_meters' => 6.4,
                'final_estimated_age_years' => 11.5,
                'validation_status' => 'validated',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tree_observation_id' => $tree2,
                'mission_id' => $missionId,
                'flight_session_id' => $flightId,
                'tree_code' => 'T-002',
                'tree_location' => json_encode(['type' => 'Point', 'coordinates' => [0.0, 0.0]]),
                'detection_confidence' => 0.8150,
                'final_species_id' => $speciesId,
                'final_height_meters' => null,
                'final_estimated_age_years' => null,
                'validation_status' => 'unvalidated',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $sessionId = (string) Str::uuid();
        DB::table('validation_sessions')->insert([
            'validation_session_id' => $sessionId,
            'mission_id' => $missionId,
            'site_id' => $siteId,
            'validated_by' => $specialist->user_id,
            'validation_date' => '2026-11-16',
            'method' => 'ground_survey',
            'status' => 'completed',
            'notes' => 'Field ground truth cross-check completed.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $gtId = (string) Str::uuid();
        DB::table('ground_truth_tree_records')->insert([
            'ground_truth_id' => $gtId,
            'validation_session_id' => $sessionId,
            'species_id' => $speciesId,
            'ground_location' => DB::getDriverName() === 'pgsql'
                ? DB::raw("ST_SetSRID(ST_MakePoint(122.5, 10.5), 4326)")
                : json_encode(['type' => 'Point', 'coordinates' => [122.5, 10.5]]),
            'health_status' => 'healthy',
            'created_at' => now(),
        ]);

        DB::table('validation_matches')->insert([
            'validation_match_id' => (string) Str::uuid(),
            'validation_session_id' => $sessionId,
            'ground_truth_id' => $gtId,
            'tree_observation_id' => $tree1,
            'match_status' => 'matched',
            'notes' => $specialNote,
            'validated_by' => $specialist->user_id,
            'validated_at' => now(),
        ]);

        DB::table('reports')->insert([
            'report_id' => $reportId,
            'mission_id' => $missionId,
            'site_id' => $siteId,
            'report_title' => 'Taklong Q4 Report',
            'report_type' => 'monitoring_summary',
            'report_status' => 'draft',
            'formats' => json_encode(['pdf', 'csv']),
            'generated_by' => null,
            'approved_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $token = $researcher->createToken('test')->plainTextToken;

        // Preview contract checks RP-001..RP-001d
        $preview = $this->withToken($token)
            ->getJson('/api/v1/reports/'.$reportId.'/preview')
            ->assertOk()
            ->assertJsonPath('data.mission.mission_code', 'MSN-RP-01')
            ->assertJsonPath('data.mission.location', 'Nueva Valencia, Guimaras')
            ->assertJsonPath('data.totals.total_detections', 2)
            ->assertJsonPath('data.totals.manually_verified', 1)
            ->assertJsonPath('data.totals.ai_generated', 1)
            ->json('data');

        $this->assertNotEmpty($preview['limitations']);
        $this->assertNotEmpty($preview['generated_at']);
        $this->assertCount(1, $preview['map_geojson']['features']);

        // CSV export checks RP-002..RP-002c
        $csvResponse = $this->withToken($token)
            ->get('/api/v1/reports/'.$reportId.'/export-csv')
            ->assertOk();

        $csvBody = $csvResponse->getContent();
        $this->assertIsString($csvBody);

        $tmp = fopen('php://temp', 'r+b');
        fwrite($tmp, $csvBody);
        rewind($tmp);
        $rows = [];
        while (($line = fgetcsv($tmp, 0, ',', '"', '')) !== false) {
            $rows[] = $line;
        }
        fclose($tmp);

        $this->assertCount(3, $rows);
        $this->assertSame([
            'Mission ID',
            'Image',
            'Detection ID',
            'Category',
            'Confidence',
            'Verification Status',
            'Latitude',
            'Longitude',
            'Age Estimate',
            'Notes',
        ], $rows[0]);

        $this->assertSame('MSN-RP-01', $rows[1][0]);
        $this->assertSame('T-001', $rows[1][2]);
        $this->assertSame('Manually verified', $rows[1][5]);
        $this->assertSame('10.412345', $rows[1][6]);
        $this->assertSame('122.523456', $rows[1][7]);
        $this->assertSame('11.5', $rows[1][8]);
        $this->assertSame("'".$specialNote, $rows[1][9]);

        // Missing values in row 2 appear as empty strings "", never "null" or "0"
        $this->assertSame('AI-generated', $rows[2][5]);
        $this->assertSame('', $rows[2][1]);
        $this->assertSame('', $rows[2][6]);
        $this->assertSame('', $rows[2][7]);
        $this->assertSame('', $rows[2][8]);
        $this->assertSame('', $rows[2][9]);

        // PDF download checks RP-003..RP-004
        $pdfResponse = $this->withToken($token)
            ->get('/api/v1/reports/'.$reportId.'/download')
            ->assertOk();
        $pdf = $pdfResponse->getContent();
        $this->assertStringStartsWith('%PDF-', (string) $pdf);
        $this->assertStringContainsString('/Title', (string) $pdf);
        $this->assertStringContainsString('/CreationDate', (string) $pdf);

        // Unauthorized role (Drone Operator) gets 403 RP-005
        $this->app['auth']->forgetGuards();
        $opToken = $operator->createToken('test')->plainTextToken;
        $this->withToken($opToken)
            ->getJson('/api/v1/reports/'.$reportId.'/export-csv')
            ->assertForbidden();
        $this->withToken($opToken)
            ->getJson('/api/v1/reports/'.$reportId.'/preview')
            ->assertForbidden();
    }

    private function makeUser(string $email, string $roleCode): User
    {
        $roleId = DB::table('roles')
            ->where('organization_id', RbacSeedData::ORGANIZATION_ID)
            ->where('role_code', $roleCode)
            ->value('role_id');

        $user = User::query()->create([
            'organization_id' => RbacSeedData::ORGANIZATION_ID,
            'first_name' => 'QA',
            'last_name' => ucfirst($roleCode),
            'username' => str_replace(['@', '.'], '_', $email),
            'department' => 'Marine Ecology',
            'email' => $email,
            'password' => Hash::make('Secret-123!'),
            'status' => 'active',
        ]);
        $user->roles()->sync([$roleId]);

        return $user;
    }
}
