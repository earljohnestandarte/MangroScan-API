<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        // 1. Consolidate media_upload_sessions + sensor_dataset_upload_sessions -> upload_sessions
        if (! Schema::hasTable('upload_sessions')) {
            Schema::create('upload_sessions', function (Blueprint $table) use ($driver) {
                $table->uuid('upload_id')->primary();
                $table->string('upload_kind', 30)->default('media');
                $table->uuid('flight_session_id');
                $table->uuid('sensor_id')->nullable();
                $table->uuid('initiated_by_user_id');
                $table->string('idempotency_key', 100);
                $table->string('completion_idempotency_key', 100)->nullable();
                $table->string('request_fingerprint', 64);
                $table->string('completion_fingerprint', 64)->nullable();
                $table->string('storage_disk', 100);
                $table->string('storage_key', 1024)->unique();
                $table->string('file_name', 255);
                $table->string('file_type', 20)->nullable();
                $table->string('mime_type', 150)->nullable();
                $table->string('dataset_type', 50)->nullable();
                $table->string('file_format', 50)->nullable();
                $table->string('spatial_reference', 80)->nullable();
                $table->unsignedBigInteger('file_size_bytes');
                $table->string('checksum_sha256', 64)->nullable();

                if ($driver === 'pgsql') {
                    $table->geometry('capture_location', 'point', 4326)->nullable();
                } else {
                    $table->json('capture_location')->nullable();
                }

                $table->timestampTz('captured_at')->nullable();
                $table->jsonb('metadata')->nullable();
                $table->string('upload_status', 30)->default('initiated');
                $table->timestampTz('expires_at');
                $table->timestampTz('completed_at')->nullable();
                $table->uuid('media_asset_id')->nullable();
                $table->uuid('sensor_dataset_id')->nullable();
                $table->timestampsTz();

                $table->foreign('flight_session_id')->references('flight_session_id')->on('flight_sessions')->restrictOnDelete();
                $table->foreign('sensor_id')->references('sensor_id')->on('drone_sensors')->restrictOnDelete();
                $table->foreign('initiated_by_user_id')->references('user_id')->on('users')->restrictOnDelete();
                $table->foreign('media_asset_id')->references('media_asset_id')->on('media_assets')->restrictOnDelete();
                $table->foreign('sensor_dataset_id')->references('sensor_dataset_id')->on('sensor_datasets')->restrictOnDelete();

                $table->unique(['initiated_by_user_id', 'upload_kind', 'idempotency_key'], 'upload_sessions_user_kind_idemp_unique');
                $table->unique(['initiated_by_user_id', 'upload_kind', 'completion_idempotency_key'], 'upload_sessions_user_kind_comp_unique');
                $table->index(['flight_session_id', 'upload_kind', 'upload_status'], 'upload_sessions_flight_kind_status_idx');

                if ($driver === 'pgsql') {
                    $table->spatialIndex('capture_location');
                }
            });

            if ($driver === 'pgsql') {
                DB::unprepared(<<<'SQL'
                    ALTER TABLE upload_sessions
                    ADD CONSTRAINT upload_sessions_kind_check
                        CHECK (upload_kind IN ('media', 'sensor_dataset')),
                    ADD CONSTRAINT upload_sessions_status_check
                        CHECK (upload_status IN ('initiated', 'completed', 'expired', 'failed')),
                    ADD CONSTRAINT upload_sessions_checksum_check
                        CHECK (checksum_sha256 IS NULL OR checksum_sha256 ~ '^[0-9a-f]{64}$'),
                    ADD CONSTRAINT upload_sessions_expiry_check
                        CHECK (expires_at > created_at),
                    ADD CONSTRAINT upload_sessions_kind_payload_check CHECK (
                        (upload_kind = 'media'
                            AND file_type IN ('image', 'video')
                            AND mime_type IS NOT NULL
                            AND sensor_dataset_id IS NULL
                            AND ((upload_status = 'completed' AND completed_at IS NOT NULL AND media_asset_id IS NOT NULL)
                                OR (upload_status <> 'completed' AND completed_at IS NULL AND media_asset_id IS NULL)))
                        OR
                        (upload_kind = 'sensor_dataset'
                            AND sensor_id IS NOT NULL
                            AND dataset_type IN ('lidar_point_cloud', 'depth_map', 'gps_log', 'imu_log')
                            AND file_format IS NOT NULL
                            AND media_asset_id IS NULL
                            AND ((upload_status = 'completed' AND completed_at IS NOT NULL AND sensor_dataset_id IS NOT NULL)
                                OR (upload_status <> 'completed' AND completed_at IS NULL AND sensor_dataset_id IS NULL)))
                    );

                    CREATE TRIGGER trg_upload_sessions_touch_updated_at
                    BEFORE UPDATE ON app.upload_sessions
                    FOR EACH ROW
                    EXECUTE FUNCTION app.fn_touch_updated_at();
                    SQL);
            }
        }

        if (Schema::hasTable('media_upload_sessions')) {
            $mediaRows = DB::table('media_upload_sessions')->get();
            foreach ($mediaRows as $row) {
                $rowArr = (array) $row;
                DB::table('upload_sessions')->insert([
                    'upload_id' => $rowArr['upload_id'],
                    'upload_kind' => 'media',
                    'flight_session_id' => $rowArr['flight_session_id'],
                    'sensor_id' => null,
                    'initiated_by_user_id' => $rowArr['initiated_by_user_id'],
                    'idempotency_key' => $rowArr['idempotency_key'],
                    'completion_idempotency_key' => $rowArr['completion_idempotency_key'] ?? null,
                    'request_fingerprint' => $rowArr['request_fingerprint'],
                    'completion_fingerprint' => $rowArr['completion_fingerprint'] ?? null,
                    'storage_disk' => $rowArr['storage_disk'],
                    'storage_key' => $rowArr['storage_key'],
                    'file_name' => $rowArr['file_name'],
                    'file_type' => $rowArr['file_type'],
                    'mime_type' => $rowArr['mime_type'],
                    'dataset_type' => null,
                    'file_format' => null,
                    'spatial_reference' => null,
                    'file_size_bytes' => $rowArr['file_size_bytes'],
                    'checksum_sha256' => $rowArr['checksum_sha256'] ?? null,
                    'capture_location' => $rowArr['capture_location'] ?? null,
                    'captured_at' => $rowArr['captured_at'] ?? null,
                    'metadata' => $rowArr['metadata'] ?? null,
                    'upload_status' => $rowArr['upload_status'],
                    'expires_at' => $rowArr['expires_at'],
                    'completed_at' => $rowArr['completed_at'] ?? null,
                    'media_asset_id' => $rowArr['media_asset_id'] ?? null,
                    'sensor_dataset_id' => null,
                    'created_at' => $rowArr['created_at'],
                    'updated_at' => $rowArr['updated_at'],
                ]);
            }
        }

        if (Schema::hasTable('sensor_dataset_upload_sessions')) {
            $sensorRows = DB::table('sensor_dataset_upload_sessions')->get();
            foreach ($sensorRows as $row) {
                $rowArr = (array) $row;
                DB::table('upload_sessions')->insert([
                    'upload_id' => $rowArr['upload_id'],
                    'upload_kind' => 'sensor_dataset',
                    'flight_session_id' => $rowArr['flight_session_id'],
                    'sensor_id' => $rowArr['sensor_id'],
                    'initiated_by_user_id' => $rowArr['initiated_by_user_id'],
                    'idempotency_key' => $rowArr['idempotency_key'],
                    'completion_idempotency_key' => $rowArr['completion_idempotency_key'] ?? null,
                    'request_fingerprint' => $rowArr['request_fingerprint'],
                    'completion_fingerprint' => $rowArr['completion_fingerprint'] ?? null,
                    'storage_disk' => $rowArr['storage_disk'],
                    'storage_key' => $rowArr['storage_key'],
                    'file_name' => $rowArr['file_name'],
                    'file_type' => null,
                    'mime_type' => null,
                    'dataset_type' => $rowArr['dataset_type'],
                    'file_format' => $rowArr['file_format'],
                    'spatial_reference' => $rowArr['spatial_reference'] ?? null,
                    'file_size_bytes' => $rowArr['file_size_bytes'],
                    'checksum_sha256' => $rowArr['checksum_sha256'] ?? null,
                    'capture_location' => null,
                    'captured_at' => null,
                    'metadata' => $rowArr['metadata'] ?? null,
                    'upload_status' => $rowArr['upload_status'],
                    'expires_at' => $rowArr['expires_at'],
                    'completed_at' => $rowArr['completed_at'] ?? null,
                    'media_asset_id' => null,
                    'sensor_dataset_id' => $rowArr['sensor_dataset_id'] ?? null,
                    'created_at' => $rowArr['created_at'],
                    'updated_at' => $rowArr['updated_at'],
                ]);
            }
        }

        if ($driver === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_media_upload_sessions_touch_updated_at ON app.media_upload_sessions');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_sensor_dataset_upload_sessions_touch_updated_at ON app.sensor_dataset_upload_sessions');
        }
        Schema::dropIfExists('sensor_dataset_upload_sessions');
        Schema::dropIfExists('media_upload_sessions');

        // 2. Consolidate report_generation_jobs + export_jobs -> report_jobs
        if (! Schema::hasTable('report_jobs')) {
            Schema::create('report_jobs', function (Blueprint $table) {
                $table->uuid('report_job_id')->primary();
                $table->uuid('organization_id');
                $table->uuid('report_id');
                $table->uuid('mission_id')->nullable();
                $table->string('job_kind', 30);
                $table->string('format', 20);
                $table->jsonb('filters')->nullable();
                $table->jsonb('options')->nullable();
                $table->string('job_status', 30)->default('queued');
                $table->uuid('exported_file_id')->nullable()->unique();
                $table->string('file_name', 255)->nullable();
                $table->string('storage_key', 1024)->nullable()->unique();
                $table->unsignedBigInteger('file_size_bytes')->nullable();
                $table->string('checksum_sha256', 64)->nullable();
                $table->uuid('created_by');
                $table->string('idempotency_key', 100);
                $table->string('request_fingerprint', 64);
                $table->timestampTz('started_at')->nullable();
                $table->timestampTz('completed_at')->nullable();
                $table->text('error_message')->nullable();
                $table->timestampsTz();

                $table->foreign('organization_id')->references('organization_id')->on('organizations')->restrictOnDelete();
                $table->foreign('report_id')->references('report_id')->on('reports')->restrictOnDelete();
                $table->foreign('mission_id')->references('mission_id')->on('survey_missions')->restrictOnDelete();
                $table->foreign('exported_file_id')->references('export_file_id')->on('exported_files')->restrictOnDelete();
                $table->foreign('created_by')->references('user_id')->on('users')->restrictOnDelete();

                $table->unique(['created_by', 'job_kind', 'idempotency_key'], 'report_jobs_user_kind_idemp_unique');
                $table->index(['report_id', 'job_kind', 'job_status'], 'report_jobs_report_kind_status_idx');
                $table->index(['organization_id', 'created_at'], 'report_jobs_org_created_idx');
                $table->index(['job_status', 'created_at'], 'report_jobs_status_created_idx');
            });

            if (in_array($driver, ['pgsql', 'sqlite'], true)) {
                $tbl = $driver === 'pgsql' ? 'app.report_jobs' : 'report_jobs';
                DB::statement(<<<SQL
                    CREATE UNIQUE INDEX report_jobs_one_active_per_report_format
                    ON {$tbl} (report_id, job_kind, format)
                    WHERE job_status IN ('queued', 'running')
                    SQL);
            }

            if ($driver === 'pgsql') {
                DB::unprepared(<<<'SQL'
                    ALTER TABLE report_jobs
                    ADD CONSTRAINT report_jobs_kind_check
                        CHECK (job_kind IN ('pdf_report', 'data_export')),
                    ADD CONSTRAINT report_jobs_format_check
                        CHECK (format IN ('pdf', 'csv', 'xlsx', 'geojson', 'kml')),
                    ADD CONSTRAINT report_jobs_status_check
                        CHECK (job_status IN ('queued', 'running', 'completed', 'failed')),
                    ADD CONSTRAINT report_jobs_kind_consistency_check CHECK (
                        (job_kind = 'pdf_report' AND format = 'pdf' AND exported_file_id IS NULL)
                        OR
                        (job_kind = 'data_export' AND mission_id IS NOT NULL AND format IN ('csv', 'xlsx', 'geojson', 'kml'))
                    );

                    CREATE TRIGGER trg_report_jobs_touch_updated_at
                    BEFORE UPDATE ON app.report_jobs
                    FOR EACH ROW
                    EXECUTE FUNCTION app.fn_touch_updated_at();
                    SQL);
            }
        }

        if (Schema::hasTable('report_generation_jobs')) {
            foreach (DB::table('report_generation_jobs')->get() as $row) {
                $r = (array) $row;
                DB::table('report_jobs')->insert([
                    'report_job_id' => $r['report_generation_job_id'],
                    'organization_id' => $r['organization_id'],
                    'report_id' => $r['report_id'],
                    'mission_id' => null,
                    'job_kind' => 'pdf_report',
                    'format' => $r['format'],
                    'filters' => null,
                    'options' => $r['options'] ?? null,
                    'job_status' => $r['job_status'],
                    'exported_file_id' => null,
                    'file_name' => $r['file_name'] ?? null,
                    'storage_key' => $r['storage_key'] ?? null,
                    'file_size_bytes' => $r['file_size_bytes'] ?? null,
                    'checksum_sha256' => $r['checksum_sha256'] ?? null,
                    'created_by' => $r['created_by'],
                    'idempotency_key' => $r['idempotency_key'],
                    'request_fingerprint' => $r['request_fingerprint'],
                    'started_at' => $r['started_at'] ?? null,
                    'completed_at' => $r['completed_at'] ?? null,
                    'error_message' => $r['error_message'] ?? null,
                    'created_at' => $r['created_at'],
                    'updated_at' => $r['updated_at'],
                ]);
            }
        }

        if (Schema::hasTable('export_jobs')) {
            foreach (DB::table('export_jobs')->get() as $row) {
                $r = (array) $row;
                DB::table('report_jobs')->insert([
                    'report_job_id' => $r['export_job_id'],
                    'organization_id' => $r['organization_id'],
                    'report_id' => $r['report_id'],
                    'mission_id' => $r['mission_id'],
                    'job_kind' => 'data_export',
                    'format' => $r['export_type'],
                    'filters' => $r['filters'] ?? null,
                    'options' => $r['options'] ?? null,
                    'job_status' => $r['job_status'],
                    'exported_file_id' => $r['exported_file_id'] ?? null,
                    'file_name' => null,
                    'storage_key' => null,
                    'file_size_bytes' => null,
                    'checksum_sha256' => null,
                    'created_by' => $r['created_by'],
                    'idempotency_key' => $r['idempotency_key'],
                    'request_fingerprint' => $r['request_fingerprint'],
                    'started_at' => $r['started_at'] ?? null,
                    'completed_at' => $r['completed_at'] ?? null,
                    'error_message' => $r['error_message'] ?? null,
                    'created_at' => $r['created_at'],
                    'updated_at' => $r['updated_at'],
                ]);
            }
        }

        if ($driver === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_export_jobs_touch_updated_at ON app.export_jobs');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_report_generation_jobs_touch_updated_at ON app.report_generation_jobs');
        }
        Schema::dropIfExists('export_jobs');
        Schema::dropIfExists('report_generation_jobs');
    }

    public function down(): void
    {
        // Forward consolidation migration.
    }
};
