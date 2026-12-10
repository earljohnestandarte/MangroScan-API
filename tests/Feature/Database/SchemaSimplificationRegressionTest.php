<?php

namespace Tests\Feature\Database;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class SchemaSimplificationRegressionTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private array $removedTables = [
        'annotation_projects',
        'annotation_items',
        'annotation_objects',
        'annotation_exports',
        'training_datasets',
        'training_dataset_items',
        'sync_devices',
        'sync_requests',
        'sync_change_log',
        'sync_conflicts',
        'dashboard_saved_views',
        'site_access_permissions',
        'environment_logs',
        'battery_usages',
        'tree_count_summaries',
        'media_upload_sessions',
        'sensor_dataset_upload_sessions',
        'report_generation_jobs',
        'export_jobs',
    ];

    public function test_removed_tables_are_absent_and_consolidated_tables_exist(): void
    {
        foreach ($this->removedTables as $table) {
            $this->assertFalse(Schema::hasTable($table), "Expected removed table [{$table}] to be absent.");
        }

        $this->assertTrue(Schema::hasTable('upload_sessions'));
        $this->assertTrue(Schema::hasTable('report_jobs'));
        $this->assertTrue(Schema::hasColumn('ai_model_versions', 'training_provenance'));
        $this->assertFalse(Schema::hasColumn('ai_model_versions', 'training_dataset_id'));
        $this->assertTrue(Schema::hasColumn('flight_sessions', 'environment_summary'));
        $this->assertFalse(Schema::hasColumn('flight_sessions', 'sync_version'));
        $this->assertFalse(Schema::hasColumn('users', 'is_deleted'));
        $this->assertFalse(Schema::hasColumn('survey_sites', 'is_deleted'));
        $this->assertFalse(Schema::hasColumn('tree_observations', 'is_deleted'));
    }

    public function test_removed_endpoints_are_not_registered(): void
    {
        config(['mangroscan.seed_user_password' => 'Test-Seed-Password-2026!']);
        $this->seed(DatabaseSeeder::class);

        $removedEndpoints = [
            ['GET', '/api/v1/training-datasets'],
            ['GET', '/api/v1/annotation/projects'],
            ['GET', '/api/v1/dashboard/saved-views'],
            ['POST', '/api/v1/mobile/sync'],
            ['GET', '/api/v1/mobile/sync/status'],
            ['POST', '/api/v1/mobile/devices/register'],
            ['GET', '/api/v1/sites/'.Str::uuid().'/access-permissions'],
            ['POST', '/api/v1/flights/'.Str::uuid().'/battery-usage'],
            ['POST', '/api/v1/flights/'.Str::uuid().'/environment-logs'],
        ];

        foreach ($removedEndpoints as [$method, $uri]) {
            $this->json($method, $uri)->assertNotFound();
        }
    }

    public function test_deprecated_site_permissions_manage_permission_is_absent(): void
    {
        config(['mangroscan.seed_user_password' => 'Test-Seed-Password-2026!']);
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseMissing('permissions', [
            'permission_code' => 'site_permissions.manage',
        ]);
    }

    public function test_postgresql_public_schema_contains_only_postgis_reference_table(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL schema isolation verification.');
        }

        $publicTables = collect(DB::select(
            "SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE' ORDER BY table_name"
        ))->pluck('table_name')->all();

        $this->assertSame(['spatial_ref_sys'], $publicTables);
    }
}
