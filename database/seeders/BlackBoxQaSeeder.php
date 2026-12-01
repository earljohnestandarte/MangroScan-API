<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Non-destructive, idempotent QA fixture seeder for repeatable black-box testing.
 * Adds operator2@mangroscan.test and deterministic QA survey/tree/validation/report fixtures
 * without mutating existing development sites or missions.
 */
class BlackBoxQaSeeder extends Seeder
{
    public const OPERATOR2_ID = '30000000-0000-4000-8000-000000000005';
    public const QA_SITE_ID = 'aa100000-0000-4000-8000-000000000002';
    public const QA_PLOT_ID = 'aa200000-0000-4000-8000-000000000001';
    public const QA_MISSION_OP_ID = 'aa300000-0000-4000-8000-000000000001';
    public const QA_MISSION_DONE_ID = 'aa300000-0000-4000-8000-000000000002';
    public const QA_FLIGHT_OP_ID = 'aa400000-0000-4000-8000-000000000001';
    public const QA_FLIGHT_DONE_ID = 'aa400000-0000-4000-8000-000000000002';
    public const QA_VALIDATION_ID = 'aa500000-0000-4000-8000-000000000001';
    public const QA_REPORT_ID = 'aa600000-0000-4000-8000-000000000001';
    public const QA_SPECIES_1_ID = 'aa700000-0000-4000-8000-000000000001';
    public const QA_SPECIES_2_ID = 'aa700000-0000-4000-8000-000000000002';

    public function run(): void
    {
        if (app()->environment('production')) {
            return;
        }

        $password = (string) config('mangroscan.seed_user_password', 'MangroScan-Dev-2026!');
        if ($password === '') {
            $password = 'MangroScan-Dev-2026!';
        }

        $operatorRoleId = Role::query()
            ->where('organization_id', RbacSeedData::ORGANIZATION_ID)
            ->where('role_code', 'drone_operator')
            ->value('role_id')
            ?? throw new RuntimeException('Seed role [drone_operator] does not exist.');

        $researcherId = RbacSeedData::USERS['researcher@mangroscan.test']['id'];
        $specialistId = RbacSeedData::USERS['specialist@mangroscan.test']['id'];
        $operator1Id = RbacSeedData::USERS['operator@mangroscan.test']['id'];

        $droneId = DB::table('drones')
            ->where('organization_id', RbacSeedData::ORGANIZATION_ID)
            ->value('drone_id')
            ?? throw new RuntimeException('At least one drone is required before seeding QA fixtures.');

        $modelRunId = DB::table('model_runs')->value('model_run_id');
        $sourceMediaId = DB::table('media_assets')->value('media_asset_id');
        $now = now('UTC');

        // 1. Second Drone Operator for SEC-004 cross-operator boundary verification.
        $op2 = User::withTrashed()->where('email', 'operator2@mangroscan.test')->first() ?? new User;
        if (! $op2->exists) {
            $op2->user_id = self::OPERATOR2_ID;
        }
        $op2->fill([
            'organization_id' => RbacSeedData::ORGANIZATION_ID,
            'first_name' => 'Second',
            'middle_name' => null,
            'last_name' => 'Drone Operator',
            'position_title' => 'Field Drone Operator',
            'email' => 'operator2@mangroscan.test',
            'status' => 'active',
        ]);
        $op2->email_verified_at = $op2->email_verified_at ?? $now;
        $op2->deleted_at = null;
        if (! $op2->exists || ! Hash::check($password, (string) $op2->password)) {
            $op2->password = Hash::make($password);
        }
        $op2->save();
        $op2->roles()->sync([$operatorRoleId]);

        // 2. Species reference entries (safe upsert).
        foreach ([
            [self::QA_SPECIES_1_ID, 'Rhizophora mucronata', 'Red Mangrove', 'Bakhaw Babae', '28.50'],
            [self::QA_SPECIES_2_ID, 'Avicennia marina', 'Grey Mangrove', 'Piapi', '22.00'],
        ] as [$spId, $sci, $common, $local, $rate]) {
            DB::table('mangrove_species')->updateOrInsert(
                ['species_id' => $spId],
                [
                    'scientific_name' => $sci,
                    'common_name' => $common,
                    'local_name' => $local,
                    'description' => 'QA reference mangrove species.',
                    'typical_growth_rate_cm_per_year' => $rate,
                    'is_active' => true,
                    'is_deleted' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            );
        }

        // 3. Second Survey Site & Plot.
        DB::table('survey_sites')->updateOrInsert(
            ['site_id' => self::QA_SITE_ID],
            [
                'organization_id' => RbacSeedData::ORGANIZATION_ID,
                'site_name' => 'QA Calape Mangrove Sanctuary',
                'site_code' => 'QA-SITE-02',
                'province' => 'Bohol',
                'city_municipality' => 'Calape',
                'environment_type' => 'estuarine',
                'status' => 'active',
                'created_by' => $researcherId,
                'is_deleted' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'UPDATE survey_sites SET center_point = ST_SetSRID(ST_MakePoint(?, ?), 4326) WHERE site_id = ?',
                [123.8800, 9.8900, self::QA_SITE_ID],
            );
        }

        $plotRow = [
            'site_id' => self::QA_SITE_ID,
            'plot_code' => 'QA-PLT-01',
            'plot_name' => 'QA Validation Plot',
            'area_square_meters' => '2500.00',
            'description' => 'Deterministic QA monitoring plot.',
            'is_deleted' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        if (DB::getDriverName() === 'pgsql') {
            $plotRow['plot_geom'] = DB::raw("ST_GeomFromText('POLYGON((123.8800 9.8900, 123.8805 9.8900, 123.8805 9.8905, 123.8800 9.8905, 123.8800 9.8900))', 4326)");
        }
        DB::table('monitoring_plots')->updateOrInsert(
            ['plot_id' => self::QA_PLOT_ID],
            $plotRow,
        );

        // 4. QA Missions & Flights.
        DB::table('survey_missions')->updateOrInsert(
            ['mission_id' => self::QA_MISSION_OP_ID],
            [
                'site_id' => self::QA_SITE_ID,
                'mission_code' => 'QA-MSN-01',
                'mission_title' => 'QA Operator Assigned Mission',
                'mission_objective' => 'Verify SEC-004 cross-operator mission isolation.',
                'mission_status' => 'planned',
                'planned_start_at' => $now->copy()->addDays(1),
                'planned_end_at' => $now->copy()->addDays(2),
                'created_by' => $researcherId,
                'approved_by' => $specialistId,
                'is_deleted' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );

        DB::table('survey_missions')->updateOrInsert(
            ['mission_id' => self::QA_MISSION_DONE_ID],
            [
                'site_id' => self::QA_SITE_ID,
                'mission_code' => 'QA-MSN-02',
                'mission_title' => 'QA Completed Survey Baseline',
                'mission_objective' => 'Deterministic completed mission for QA reports, maps, and validation.',
                'mission_status' => 'completed',
                'planned_start_at' => $now->copy()->subDays(5),
                'planned_end_at' => $now->copy()->subDays(4),
                'actual_start_at' => $now->copy()->subDays(5),
                'actual_end_at' => $now->copy()->subDays(4),
                'coverage_target_hectares' => '1.2500',
                'coverage_completed_hectares' => '1.2500',
                'created_by' => $researcherId,
                'approved_by' => $specialistId,
                'is_deleted' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );

        DB::table('flight_sessions')->updateOrInsert(
            ['flight_session_id' => self::QA_FLIGHT_OP_ID],
            [
                'mission_id' => self::QA_MISSION_OP_ID,
                'drone_id' => $droneId,
                'pilot_user_id' => $operator1Id,
                'flight_code' => 'QA-FLT-01',
                'flight_status' => 'planned',
                'quality_status' => 'pending',
                'is_deleted' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );

        DB::table('flight_sessions')->updateOrInsert(
            ['flight_session_id' => self::QA_FLIGHT_DONE_ID],
            [
                'mission_id' => self::QA_MISSION_DONE_ID,
                'drone_id' => $droneId,
                'pilot_user_id' => $operator1Id,
                'flight_code' => 'QA-FLT-02',
                'flight_status' => 'completed',
                'quality_status' => 'acceptable',
                'started_at' => $now->copy()->subDays(5),
                'ended_at' => $now->copy()->subDays(5)->addMinutes(18),
                'flight_duration_minutes' => 18,
                'is_deleted' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );

        // 5. Tree observations on QA-MSN-02 (low confidence, cluster pair, null GPS/age, detection boxes & video frame metadata).
        if ($modelRunId !== null && $sourceMediaId !== null) {
            $trees = [
                [
                    'aa800000-0000-4000-8000-000000000001', 'QA-TREE-001', '0.9200', self::QA_SPECIES_1_ID, '5.20', '6.40', 'unvalidated', [123.8801, 9.8901],
                    ['x1' => 310, 'y1' => 180, 'x2' => 590, 'y2' => 470, 'x' => 310, 'y' => 180, 'width' => 280, 'height' => 290, 'frame_width' => 1920, 'frame_height' => 1080, 'frame_number' => 45, 'timestamp_seconds' => 1.5, 'source_frames' => 400, 'video_segment' => '00:01 - 00:03 (Frame 45 / 400)', 'segmentation_polygon' => [[340, 195], [470, 180], [575, 250], [588, 380], [510, 465], [355, 455], [312, 330]]],
                ],
                [
                    'aa800000-0000-4000-8000-000000000002', 'QA-TREE-002', '0.5800', self::QA_SPECIES_2_ID, '3.10', null, 'unvalidated', [123.8801, 9.8901], // cluster + low confidence + no age
                    ['x1' => 640, 'y1' => 240, 'x2' => 910, 'y2' => 520, 'x' => 640, 'y' => 240, 'width' => 270, 'height' => 280, 'frame_width' => 1920, 'frame_height' => 1080, 'frame_number' => 120, 'timestamp_seconds' => 4.0, 'source_frames' => 400, 'video_segment' => '00:03 - 00:05 (Frame 120 / 400)', 'segmentation_polygon' => [[665, 252], [790, 240], [895, 315], [908, 435], [820, 515], [680, 505], [642, 370]]],
                ],
                [
                    'aa800000-0000-4000-8000-000000000003', 'QA-TREE-003', '0.8600', self::QA_SPECIES_1_ID, '4.80', '5.90', 'validated', [123.8803, 9.8903],
                    ['x1' => 980, 'y1' => 310, 'x2' => 1280, 'y2' => 620, 'x' => 980, 'y' => 310, 'width' => 300, 'height' => 310, 'frame_width' => 1920, 'frame_height' => 1080, 'frame_number' => 210, 'timestamp_seconds' => 7.0, 'source_frames' => 400, 'video_segment' => '00:06 - 00:08 (Frame 210 / 400)', 'segmentation_polygon' => [[1010, 325], [1160, 310], [1268, 395], [1278, 530], [1190, 616], [1030, 602], [982, 465]]],
                ],
                [
                    'aa800000-0000-4000-8000-000000000004', 'QA-TREE-004', '0.7900', null, null, null, 'unvalidated', [123.8805, 9.8905], // missing species/height/age
                    ['x1' => 1320, 'y1' => 210, 'x2' => 1590, 'y2' => 490, 'x' => 1320, 'y' => 210, 'width' => 270, 'height' => 280, 'frame_width' => 1920, 'frame_height' => 1080, 'frame_number' => 315, 'timestamp_seconds' => 10.5, 'source_frames' => 400, 'video_segment' => '00:09 - 00:11 (Frame 315 / 400)', 'segmentation_polygon' => [[1345, 224], [1475, 210], [1575, 285], [1588, 410], [1500, 486], [1360, 474], [1322, 345]]],
                ],
            ];
            foreach ($trees as [$treeId, $code, $conf, $spId, $ht, $age, $vStatus, $coords, $bbox]) {
                $row = [
                    'mission_id' => self::QA_MISSION_DONE_ID,
                    'flight_session_id' => self::QA_FLIGHT_DONE_ID,
                    'model_run_id' => $modelRunId,
                    'source_media_id' => $sourceMediaId,
                    'tree_code' => $code,
                    'bounding_box' => json_encode($bbox, JSON_THROW_ON_ERROR),
                    'detection_confidence' => $conf,
                    'final_species_id' => $spId,
                    'final_height_meters' => $ht,
                    'final_estimated_age_years' => $age,
                    'validation_status' => $vStatus,
                    'is_deleted' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                if (DB::getDriverName() === 'pgsql') {
                    $row['tree_location'] = DB::raw("ST_SetSRID(ST_MakePoint({$coords[0]}, {$coords[1]}), 4326)");
                    $lng = $coords[0];
                    $lat = $coords[1];
                    $d = 0.000045;
                    $wkt = sprintf('POLYGON((%F %F, %F %F, %F %F, %F %F, %F %F))', $lng - $d, $lat - $d, $lng + $d, $lat - $d, $lng + $d, $lat + $d, $lng - $d, $lat + $d, $lng - $d, $lat - $d);
                    $row['crown_polygon'] = DB::raw("ST_GeomFromText('{$wkt}', 4326)");
                }
                DB::table('tree_observations')->updateOrInsert(
                    ['tree_observation_id' => $treeId],
                    $row,
                );
            }
        }

        // 6. Open Validation Session & Draft Report for QA-MSN-02.
        DB::table('validation_sessions')->updateOrInsert(
            ['validation_session_id' => self::QA_VALIDATION_ID],
            [
                'mission_id' => self::QA_MISSION_DONE_ID,
                'site_id' => self::QA_SITE_ID,
                'plot_id' => self::QA_PLOT_ID,
                'validated_by' => $specialistId,
                'validation_date' => $now->toDateString(),
                'method' => 'ground_survey',
                'status' => 'open',
                'notes' => 'QA validation session for black-box suite.',
                'is_deleted' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );

        DB::table('reports')->updateOrInsert(
            ['report_id' => self::QA_REPORT_ID],
            [
                'mission_id' => self::QA_MISSION_DONE_ID,
                'site_id' => self::QA_SITE_ID,
                'report_title' => 'QA Calape Baseline Summary',
                'report_type' => 'monitoring_summary',
                'report_status' => 'draft',
                'audience' => 'QA Reviewers & Coastal Team',
                'summary' => 'Automated QA baseline report with comma, "quotes", and accents: San Sebastián.',
                'interpretation' => 'Baseline crown detections include unverified and validated records.',
                'limitations' => 'Species classifier is awaiting external model; age values are modeled approximations.',
                'recommendations' => 'Complete ground-truth field verification on low-confidence detections.',
                'is_deleted' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
    }

    public static function cleanup(): void
    {
        DB::table('reports')->where('report_id', self::QA_REPORT_ID)->delete();
        DB::table('validation_sessions')->where('validation_session_id', self::QA_VALIDATION_ID)->delete();
        DB::table('tree_observations')->where('mission_id', self::QA_MISSION_DONE_ID)->delete();
        DB::table('flight_sessions')->whereIn('flight_session_id', [self::QA_FLIGHT_OP_ID, self::QA_FLIGHT_DONE_ID])->delete();
        DB::table('survey_missions')->whereIn('mission_id', [self::QA_MISSION_OP_ID, self::QA_MISSION_DONE_ID])->delete();
        DB::table('monitoring_plots')->where('plot_id', self::QA_PLOT_ID)->delete();
        DB::table('survey_sites')->where('site_id', self::QA_SITE_ID)->delete();
        DB::table('mangrove_species')->whereIn('species_id', [self::QA_SPECIES_1_ID, self::QA_SPECIES_2_ID])->delete();
        User::withTrashed()->where('user_id', self::OPERATOR2_ID)->forceDelete();
    }
}
