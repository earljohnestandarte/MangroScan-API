<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sensor_datasets', function (Blueprint $table): void {
            if (! Schema::hasColumn('sensor_datasets', 'checksum_sha256')) {
                $table->string('checksum_sha256', 64)->nullable()->after('file_format');
            }
            if (! Schema::hasColumn('sensor_datasets', 'file_size_bytes')) {
                $table->unsignedBigInteger('file_size_bytes')->nullable()->after('checksum_sha256');
            }
            if (! Schema::hasColumn('sensor_datasets', 'processing_status')) {
                $table->string('processing_status', 40)->default('uploaded')->after('quality_status');
            }
            if (! Schema::hasColumn('sensor_datasets', 'processing_stage')) {
                $table->string('processing_stage', 64)->nullable()->after('processing_status');
            }
            if (! Schema::hasColumn('sensor_datasets', 'progress_percent')) {
                $table->unsignedSmallInteger('progress_percent')->default(0)->after('processing_stage');
            }
            if (! Schema::hasColumn('sensor_datasets', 'processing_profile')) {
                $table->string('processing_profile', 120)->nullable()->after('progress_percent');
            }
            if (! Schema::hasColumn('sensor_datasets', 'spatial_dataset_id')) {
                $table->string('spatial_dataset_id', 100)->nullable()->unique()->after('processing_profile');
            }
            if (! Schema::hasColumn('sensor_datasets', 'active_processing_job_id')) {
                $table->uuid('active_processing_job_id')->nullable()->after('spatial_dataset_id');
            }
            if (! Schema::hasColumn('sensor_datasets', 'processing_error')) {
                $table->text('processing_error')->nullable()->after('active_processing_job_id');
            }
            if (! Schema::hasColumn('sensor_datasets', 'processed_at')) {
                $table->timestampTz('processed_at')->nullable()->after('processing_error');
            }

            $table->index(['processing_status', 'created_at'], 'sensor_datasets_processing_status_idx');
            $table->index('checksum_sha256', 'sensor_datasets_checksum_sha256_idx');
        });

        Schema::table('tree_observations', function (Blueprint $table): void {
            if (! Schema::hasColumn('tree_observations', 'source_dataset_id')) {
                $table->uuid('source_dataset_id')->nullable()->after('source_media_id');
                if (DB::getDriverName() === 'pgsql') {
                    $table->foreign('source_dataset_id')
                        ->references('sensor_dataset_id')
                        ->on('sensor_datasets')
                        ->nullOnDelete();
                }
                $table->index(['mission_id', 'source_dataset_id'], 'tree_observations_mission_dataset_idx');
            }
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                ALTER TABLE sensor_datasets
                DROP CONSTRAINT IF EXISTS sensor_datasets_processing_status_check;

                ALTER TABLE sensor_datasets
                ADD CONSTRAINT sensor_datasets_processing_status_check
                CHECK (processing_status IN (
                    'uploaded',
                    'queued',
                    'validating',
                    'extracting_scans',
                    'generating_panoramas',
                    'processing_point_cloud',
                    'applying_segmentation',
                    'calculating_measurements',
                    'generating_analysis',
                    'ready',
                    'failed'
                ));
                SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('ALTER TABLE sensor_datasets DROP CONSTRAINT IF EXISTS sensor_datasets_processing_status_check');
        }

        Schema::table('tree_observations', function (Blueprint $table): void {
            if (Schema::hasColumn('tree_observations', 'source_dataset_id')) {
                if (DB::getDriverName() === 'pgsql') {
                    $table->dropForeign(['source_dataset_id']);
                }
                $table->dropIndex('tree_observations_mission_dataset_idx');
                $table->dropColumn('source_dataset_id');
            }
        });

        Schema::table('sensor_datasets', function (Blueprint $table): void {
            $table->dropIndex('sensor_datasets_processing_status_idx');
            $table->dropIndex('sensor_datasets_checksum_sha256_idx');
            foreach ([
                'processed_at',
                'processing_error',
                'active_processing_job_id',
                'spatial_dataset_id',
                'processing_profile',
                'progress_percent',
                'processing_stage',
                'processing_status',
                'file_size_bytes',
                'checksum_sha256',
            ] as $column) {
                if (Schema::hasColumn('sensor_datasets', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
