<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Complete list of all tables across the MangroScan API system.
     *
     * @var array<int, string>
     */
    protected array $tables = [
        // Core Identity, Auth & RBAC
        'organizations',
        'users',
        'password_reset_tokens',
        'roles',
        'permissions',
        'role_permissions',
        'user_roles',
        'personal_access_tokens',
        'audit_logs',
        'refresh_tokens',
        'organization_requests',
        'user_settings',

        // Survey Sites & Boundaries
        'survey_sites',
        'site_boundaries',
        'monitoring_plots',
        'site_access_permissions',

        // Drones, Sensors & Batteries
        'drones',
        'drone_sensors',
        'sensor_calibrations',
        'batteries',
        'battery_usages',

        // Survey Missions & Flight Operations
        'survey_missions',
        'mission_team_members',
        'flight_sessions',
        'flight_waypoints',
        'flight_checklists',
        'environment_logs',

        // Mobile Field Offline Synchronization
        'sync_devices',
        'sync_requests',
        'sync_change_log',
        'sync_conflicts',

        // Raw Media Ingestion & Sensor Uploads
        'media_assets',
        'media_upload_sessions',
        'sensor_datasets',
        'sensor_dataset_upload_sessions',

        // AI Model Registry & Processing Pipeline
        'ai_services',
        'ai_models',
        'ai_model_versions',
        'model_runs',
        'processing_jobs',

        // Mangrove Botanical Taxonomy & Tree Detection Results
        'mangrove_species',
        'species_growth_models',
        'mangrove_tree_entities',
        'tree_observations',
        'species_classification_results',
        'canopy_height_estimations',
        'age_estimations',
        'tree_count_summaries',

        // Geospatial Layers & Photogrammetry Products
        'photogrammetry_products',
        'geospatial_layers',

        // Field Validation, Ground Truth & Accuracy Metrics
        'validation_sessions',
        'ground_truth_tree_records',
        'validation_matches',
        'accuracy_metrics',
        'confidence_flags',

        // Training Datasets & Annotation Studio
        'training_datasets',
        'training_dataset_items',
        'annotation_projects',
        'annotation_items',
        'annotation_objects',
        'annotation_exports',

        // Governance, Reporting & Audited Exports
        'notification_logs',
        'reports',
        'report_generation_jobs',
        'exported_files',
        'export_jobs',

        // Analytics, Dashboards & External Shares
        'dashboard_saved_views',
        'share_links',
        'system_settings',

        // Framework Infrastructure (Queue, Cache, Job Failures)
        'cache',
        'cache_locks',
        'jobs',
        'job_batches',
        'failed_jobs',
    ];

    /**
     * High-volume relational tables requiring partial composite indexes
     * on active records (WHERE is_deleted = false) under PostgreSQL.
     *
     * @var array<string, array{name: string, columns: string}>
     */
    protected array $partialIndexes = [
        'users' => [
            'name' => 'idx_users_org_active_partial',
            'columns' => 'organization_id, is_deleted',
        ],
        'survey_sites' => [
            'name' => 'idx_sites_org_active_partial',
            'columns' => 'organization_id, is_deleted',
        ],
        'site_boundaries' => [
            'name' => 'idx_boundaries_site_active_partial',
            'columns' => 'site_id, is_deleted',
        ],
        'monitoring_plots' => [
            'name' => 'idx_plots_site_active_partial',
            'columns' => 'site_id, is_deleted',
        ],
        'survey_missions' => [
            'name' => 'idx_missions_site_status_active_partial',
            'columns' => 'site_id, mission_status, is_deleted',
        ],
        'mission_team_members' => [
            'name' => 'idx_team_mission_user_active_partial',
            'columns' => 'mission_id, user_id, is_deleted',
        ],
        'drones' => [
            'name' => 'idx_drones_org_active_partial',
            'columns' => 'organization_id, is_deleted',
        ],
        'drone_sensors' => [
            'name' => 'idx_sensors_drone_active_partial',
            'columns' => 'drone_id, is_deleted',
        ],
        'flight_sessions' => [
            'name' => 'idx_flights_mission_active_partial',
            'columns' => 'mission_id, flight_status, is_deleted',
        ],
        'media_assets' => [
            'name' => 'idx_media_flight_session_active_partial',
            'columns' => 'flight_session_id, is_deleted',
        ],
        'processing_jobs' => [
            'name' => 'idx_proc_jobs_mission_status_active_partial',
            'columns' => 'mission_id, job_status, is_deleted',
        ],
        'tree_observations' => [
            'name' => 'idx_tree_obs_mission_flight_active_partial',
            'columns' => 'mission_id, flight_session_id, is_deleted',
        ],
        'reports' => [
            'name' => 'idx_reports_mission_site_active_partial',
            'columns' => 'mission_id, site_id, is_deleted',
        ],
        'validation_sessions' => [
            'name' => 'idx_val_sessions_mission_site_active_partial',
            'columns' => 'mission_id, site_id, is_deleted',
        ],
        'training_datasets' => [
            'name' => 'idx_train_datasets_created_by_active_partial',
            'columns' => 'created_by, is_deleted',
        ],
        'annotation_projects' => [
            'name' => 'idx_ann_projects_org_active_partial',
            'columns' => 'organization_id, is_deleted',
        ],
        'dashboard_saved_views' => [
            'name' => 'idx_dash_views_user_active_partial',
            'columns' => 'user_id, is_deleted',
        ],
        'share_links' => [
            'name' => 'idx_share_links_mission_token_active_partial',
            'columns' => 'mission_id, token, is_deleted',
        ],
        'notification_logs' => [
            'name' => 'idx_notifs_user_read_active_partial',
            'columns' => 'user_id, is_read, is_deleted',
        ],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $driver = DB::getDriverName();

        // 1. Add boolean column is_deleted (default: false) with standard B-tree index
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'is_deleted')) {
                Schema::table($table, function (Blueprint $collection) use ($table) {
                    $collection->boolean('is_deleted')->default(false);
                    $indexName = $this->resolveIndexName($table);
                    $collection->index('is_deleted', $indexName);
                });
            }
        }

        // 2. Add high-performance partial composite indexes on PostgreSQL / SQLite
        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            foreach ($this->partialIndexes as $table => $indexDef) {
                if (Schema::hasTable($table)) {
                    $indexName = $indexDef['name'];
                    $columns = $indexDef['columns'];

                    // Verify each column exists on the table before attempting index creation
                    $columnNames = array_map('trim', explode(',', $columns));
                    $allColumnsExist = true;
                    foreach ($columnNames as $col) {
                        if (! Schema::hasColumn($table, $col)) {
                            $allColumnsExist = false;
                            break;
                        }
                    }

                    if ($allColumnsExist) {
                        DB::statement(
                            "CREATE INDEX IF NOT EXISTS {$indexName} ON {$table} ({$columns}) WHERE is_deleted = false"
                        );
                    }
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $driver = DB::getDriverName();

        // 1. Drop partial indexes if PostgreSQL or SQLite
        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            foreach ($this->partialIndexes as $table => $indexDef) {
                $indexName = $indexDef['name'];
                DB::statement("DROP INDEX IF EXISTS {$indexName}");
            }
        }

        // 2. Drop standard indexes and the is_deleted column
        foreach ($this->tables as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'is_deleted')) {
                Schema::table($table, function (Blueprint $collection) use ($table) {
                    $indexName = $this->resolveIndexName($table);
                    try {
                        $collection->dropIndex($indexName);
                    } catch (Throwable) {
                        // Gracefully continue if dropped automatically with column
                    }
                    $collection->dropColumn('is_deleted');
                });
            }
        }
    }

    /**
     * Generate a safe index identifier that respects PostgreSQL's 63-character limit.
     */
    protected function resolveIndexName(string $table): string
    {
        $base = "idx_{$table}_is_del";
        if (strlen($base) <= 50) {
            return $base;
        }

        return 'idx_'.substr(md5($table), 0, 10).'_is_del';
    }
};
