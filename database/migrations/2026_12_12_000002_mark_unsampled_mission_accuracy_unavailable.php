<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->replaceView('CAST(CASE WHEN sample_size = 0 THEN NULL ELSE metric_value END AS DECIMAL(12,6)) AS metric_value');
    }

    public function down(): void
    {
        $this->replaceView('metric_value');
    }

    private function replaceView(string $value): void
    {
        $create = 'CREATE OR REPLACE VIEW';
        if (DB::getDriverName() !== 'pgsql') {
            DB::statement('DROP VIEW IF EXISTS v_mission_accuracy_summary');
            $create = 'CREATE VIEW';
        }

        DB::unprepared(<<<SQL
            $create v_mission_accuracy_summary AS
            SELECT accuracy_metric_id, validation_session_id, mission_id, model_version_id,
                   metric_type, $value, sample_size, computed_at
            FROM (
                SELECT metric.*,
                    ROW_NUMBER() OVER (
                        PARTITION BY metric.mission_id, metric.metric_type
                        ORDER BY metric.computed_at DESC, metric.accuracy_metric_id DESC
                    ) AS metric_rank
                FROM accuracy_metrics AS metric
            ) AS ranked_metrics
            WHERE metric_rank = 1
            SQL);
    }
};
