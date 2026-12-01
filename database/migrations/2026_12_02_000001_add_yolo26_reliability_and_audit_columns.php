<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('processing_jobs', 'failed_at')) {
            Schema::table('processing_jobs', function (Blueprint $table): void {
                $table->timestampTz('failed_at')->nullable()->after('completed_at');
                $table->unsignedInteger('attempt_number')->default(1)->after('retry_reason');
            });
        }

        if (! Schema::hasColumn('tree_observations', 'ai_category')) {
            Schema::table('tree_observations', function (Blueprint $table): void {
                $table->string('ai_category', 150)->nullable()->after('detection_confidence');
                $table->decimal('ai_confidence', 6, 4)->nullable()->after('ai_category');
                $table->boolean('requires_manual_verification')->default(false)->after('ai_confidence');
                $table->uuid('verified_by')->nullable()->after('validation_status');
                $table->timestampTz('verified_at')->nullable()->after('verified_by');
                $table->text('rejection_reason')->nullable()->after('verified_at');
            });

            Schema::table('tree_observations', function (Blueprint $table): void {
                $table->index(['mission_id', 'requires_manual_verification'], 'tree_obs_mission_manual_verify_idx');
            });

            if (DB::getDriverName() === 'pgsql') {
                DB::unprepared(<<<'SQL'
                    ALTER TABLE tree_observations
                    ADD CONSTRAINT tree_observations_verified_by_foreign
                        FOREIGN KEY (verified_by) REFERENCES users (user_id) ON DELETE SET NULL,
                    ADD CONSTRAINT tree_observations_ai_confidence_check
                        CHECK (ai_confidence IS NULL OR ai_confidence BETWEEN 0 AND 1);
                    SQL);
            }
        }

        $now = now('UTC');
        $defaults = [
            [
                'setting_key' => 'ai_confidence_threshold',
                'setting_group' => 'ai',
                'setting_value' => '0.65',
                'description' => 'Confidence threshold [CONF_THRESHOLD]. Scores strictly below this value require manual verification; scores >= threshold pass.',
            ],
            [
                'setting_key' => 'processing_retry_limit',
                'setting_group' => 'processing',
                'setting_value' => '3',
                'description' => 'Maximum consecutive retry attempts [RETRY_LIMIT] allowed for failed processing jobs.',
            ],
            [
                'setting_key' => 'ai_confidence_tolerance',
                'setting_group' => 'ai',
                'setting_value' => '0.05',
                'description' => 'Allowed confidence delta tolerance [TOLERANCE] between repeated or reprocessed deterministic AI runs.',
            ],
        ];

        foreach ($defaults as $row) {
            if (! DB::table('system_settings')->where('setting_key', $row['setting_key'])->exists()) {
                DB::table('system_settings')->insert([
                    ...$row,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tree_observations', 'ai_category')) {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('ALTER TABLE tree_observations DROP CONSTRAINT IF EXISTS tree_observations_ai_confidence_check');
                DB::statement('ALTER TABLE tree_observations DROP CONSTRAINT IF EXISTS tree_observations_verified_by_foreign');
            }

            Schema::table('tree_observations', function (Blueprint $table): void {
                $table->dropIndex('tree_obs_mission_manual_verify_idx');
                $table->dropColumn([
                    'ai_category',
                    'ai_confidence',
                    'requires_manual_verification',
                    'verified_by',
                    'verified_at',
                    'rejection_reason',
                ]);
            });
        }

        if (Schema::hasColumn('processing_jobs', 'failed_at')) {
            Schema::table('processing_jobs', function (Blueprint $table): void {
                $table->dropColumn(['failed_at', 'attempt_number']);
            });
        }
    }
};
