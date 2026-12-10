<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_sync_devices_touch_updated_at ON app.sync_devices');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_tree_count_summaries_touch_updated_at ON app.tree_count_summaries');
        }

        // 1. Remove unused offline synchronization infrastructure
        Schema::dropIfExists('sync_conflicts');
        Schema::dropIfExists('sync_change_log');
        Schema::dropIfExists('sync_requests');
        Schema::dropIfExists('sync_devices');

        if (Schema::hasTable('flight_sessions')) {
            Schema::table('flight_sessions', function (Blueprint $table) {
                if (Schema::hasColumn('flight_sessions', 'sync_version')) {
                    $table->dropColumn('sync_version');
                }
                if (! Schema::hasColumn('flight_sessions', 'environment_summary')) {
                    $table->jsonb('environment_summary')->nullable();
                }
            });
        }

        // 2. Remove unused/unimplemented subsystems & low-value telemetry tables
        Schema::dropIfExists('dashboard_saved_views');
        Schema::dropIfExists('site_access_permissions');
        Schema::dropIfExists('environment_logs');
        Schema::dropIfExists('battery_usages');

        // 3. Replace redundant tree_count_summaries aggregate table with SQL view over tree_observations
        Schema::dropIfExists('tree_count_summaries');

        DB::unprepared(<<<'SQL'
            DROP VIEW IF EXISTS v_tree_count_summaries;
            CREATE VIEW v_tree_count_summaries AS
            SELECT
                mission.mission_id,
                mission.site_id,
                tree.final_species_id AS species_id,
                COUNT(*) AS total_detected_trees,
                SUM(CASE WHEN tree.validation_status IN ('validated', 'corrected') THEN 1 ELSE 0 END) AS validated_tree_count
            FROM tree_observations AS tree
            INNER JOIN survey_missions AS mission ON mission.mission_id = tree.mission_id
            WHERE tree.deleted_at IS NULL
                AND tree.validation_status <> 'rejected'
            GROUP BY mission.mission_id, mission.site_id, tree.final_species_id
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP VIEW IF EXISTS v_tree_count_summaries');
    }
};
