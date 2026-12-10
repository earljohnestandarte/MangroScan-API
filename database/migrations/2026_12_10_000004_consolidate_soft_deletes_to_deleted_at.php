<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private array $softDeleteDomainTables = [
        'organizations',
        'organization_requests',
        'users',
        'survey_sites',
        'site_boundaries',
        'monitoring_plots',
        'drones',
        'drone_sensors',
        'batteries',
        'survey_missions',
        'flight_sessions',
        'media_assets',
        'sensor_datasets',
        'ai_models',
        'mangrove_tree_entities',
        'tree_observations',
        'share_links',
    ];

    /** @var list<string> */
    private array $partialIndexesToDrop = [
        'idx_users_org_active_partial',
        'idx_sites_org_active_partial',
        'idx_boundaries_site_active_partial',
        'idx_plots_site_active_partial',
        'idx_missions_site_status_active_partial',
        'idx_team_mission_user_active_partial',
        'idx_drones_org_active_partial',
        'idx_sensors_drone_active_partial',
        'idx_flights_mission_active_partial',
        'idx_media_flight_session_active_partial',
        'idx_proc_jobs_mission_status_active_partial',
        'idx_tree_obs_mission_flight_active_partial',
        'idx_reports_mission_site_active_partial',
        'idx_val_sessions_mission_site_active_partial',
        'idx_train_datasets_created_by_active_partial',
        'idx_ann_projects_org_active_partial',
        'idx_dash_views_user_active_partial',
        'idx_share_links_mission_token_active_partial',
        'idx_notifs_user_read_active_partial',
    ];

    public function up(): void
    {
        $driver = DB::getDriverName();

        // 1. Ensure standard Laravel deleted_at column exists on every soft-deletable domain table
        foreach ($this->softDeleteDomainTables as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'deleted_at')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->softDeletesTz();
                });
            }
        }

        // 2. Reconcile any legacy is_deleted=true state into deleted_at before dropping is_deleted
        foreach ($this->softDeleteDomainTables as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'is_deleted') && Schema::hasColumn($table, 'deleted_at')) {
                $fallback = Schema::hasColumn($table, 'updated_at') ? 'COALESCE(updated_at, CURRENT_TIMESTAMP)' : 'CURRENT_TIMESTAMP';
                DB::statement("UPDATE {$table} SET deleted_at = COALESCE(deleted_at, {$fallback}) WHERE is_deleted = ? AND deleted_at IS NULL", [true]);
            }
        }

        // 3. Drop old partial composite indexes referencing is_deleted
        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            foreach ($this->partialIndexesToDrop as $indexName) {
                DB::statement("DROP INDEX IF EXISTS {$indexName}");
            }
        }

        // 4. Drop legacy is_deleted indexes & column from every table in the schema
        $allCandidateTables = $this->allKnownTables($driver);
        foreach ($allCandidateTables as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'is_deleted')) {
                $indexName = $this->resolveLegacyIndexName($table);
                Schema::table($table, function (Blueprint $blueprint) use ($indexName) {
                    try {
                        $blueprint->dropIndex($indexName);
                    } catch (Throwable) {
                        // Index may not exist or already dropped.
                    }
                    $blueprint->dropColumn('is_deleted');
                });
            }
        }

        // 5. Add clean partial indexes using deleted_at IS NULL on primary active tables
        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            $activePartial = [
                'idx_users_org_deleted_at_partial' => ['users', 'organization_id'],
                'idx_sites_org_deleted_at_partial' => ['survey_sites', 'organization_id'],
                'idx_missions_site_status_deleted_at_partial' => ['survey_missions', 'site_id, mission_status'],
                'idx_flights_mission_deleted_at_partial' => ['flight_sessions', 'mission_id, flight_status'],
                'idx_media_flight_deleted_at_partial' => ['media_assets', 'flight_session_id'],
                'idx_tree_obs_mission_deleted_at_partial' => ['tree_observations', 'mission_id, flight_session_id'],
                'idx_share_links_token_deleted_at_partial' => ['share_links', 'mission_id, token'],
            ];
            foreach ($activePartial as $name => [$tbl, $cols]) {
                if (Schema::hasTable($tbl) && Schema::hasColumn($tbl, 'deleted_at')) {
                    DB::statement("CREATE INDEX IF NOT EXISTS {$name} ON {$tbl} ({$cols}) WHERE deleted_at IS NULL");
                }
            }
        }

        if ($driver === 'pgsql') {
            $missingTriggerTables = [
                'organization_requests',
                'refresh_tokens',
                'sensor_calibrations',
                'share_links',
                'system_settings',
                'user_registration_requests',
                'user_settings',
            ];
            foreach ($missingTriggerTables as $tbl) {
                if (Schema::hasTable($tbl) && Schema::hasColumn($tbl, 'updated_at')) {
                    $trigger = "trg_{$tbl}_touch_updated_at";
                    DB::unprepared(<<<SQL
                        DROP TRIGGER IF EXISTS {$trigger} ON app.{$tbl};
                        CREATE TRIGGER {$trigger}
                        BEFORE UPDATE ON app.{$tbl}
                        FOR EACH ROW
                        EXECUTE FUNCTION app.fn_touch_updated_at();
                        SQL);
                }
            }
        }
    }

    public function down(): void
    {
        // Forward consolidation migration.
    }

    /** @return list<string> */
    private function allKnownTables(string $driver): array
    {
        if ($driver === 'pgsql') {
            return collect(DB::select("SELECT table_name FROM information_schema.columns WHERE table_schema = 'app' AND column_name = 'is_deleted' ORDER BY table_name"))
                ->pluck('table_name')
                ->all();
        }

        return [
            'organizations', 'users', 'password_reset_tokens', 'roles', 'permissions', 'role_permissions',
            'user_roles', 'personal_access_tokens', 'audit_logs', 'refresh_tokens', 'organization_requests',
            'user_registration_requests', 'user_settings', 'survey_sites', 'site_boundaries', 'monitoring_plots',
            'drones', 'drone_sensors', 'sensor_calibrations', 'batteries', 'survey_missions', 'mission_team_members',
            'flight_sessions', 'flight_waypoints', 'flight_checklists', 'media_assets', 'upload_sessions',
            'sensor_datasets', 'ai_services', 'ai_models', 'ai_model_versions', 'model_runs', 'processing_jobs',
            'mangrove_species', 'species_growth_models', 'mangrove_tree_entities', 'tree_observations',
            'species_classification_results', 'canopy_height_estimations', 'age_estimations',
            'photogrammetry_products', 'geospatial_layers', 'validation_sessions', 'ground_truth_tree_records',
            'validation_matches', 'accuracy_metrics', 'confidence_flags', 'notification_logs', 'reports',
            'report_jobs', 'exported_files', 'share_links', 'system_settings', 'cache', 'cache_locks',
            'jobs', 'job_batches', 'failed_jobs',
        ];
    }

    private function resolveLegacyIndexName(string $table): string
    {
        $base = "idx_{$table}_is_del";
        if (strlen($base) <= 50) {
            return $base;
        }

        return 'idx_'.substr(md5($table), 0, 10).'_is_del';
    }
};
