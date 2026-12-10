<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ai_model_versions')) {
            Schema::table('ai_model_versions', function (Blueprint $table) {
                if (! Schema::hasColumn('ai_model_versions', 'training_provenance')) {
                    $table->jsonb('training_provenance')->nullable();
                }
            });

            if (Schema::hasColumn('ai_model_versions', 'training_dataset_id') && Schema::hasTable('training_datasets')) {
                $rows = DB::table('ai_model_versions as v')
                    ->join('training_datasets as d', 'd.training_dataset_id', '=', 'v.training_dataset_id')
                    ->whereNotNull('v.training_dataset_id')
                    ->select([
                        'v.model_version_id',
                        'd.training_dataset_id',
                        'd.dataset_name',
                        'd.dataset_type',
                        'd.source',
                        'd.version_label',
                    ])
                    ->get();

                foreach ($rows as $row) {
                    DB::table('ai_model_versions')
                        ->where('model_version_id', $row->model_version_id)
                        ->update([
                            'training_provenance' => json_encode([
                                'legacy_training_dataset_id' => $row->training_dataset_id,
                                'dataset_name' => $row->dataset_name,
                                'dataset_type' => $row->dataset_type,
                                'source' => $row->source,
                                'version_label' => $row->version_label,
                            ], JSON_THROW_ON_ERROR),
                        ]);
                }
            }

            if (Schema::hasColumn('ai_model_versions', 'training_dataset_id')) {
                Schema::table('ai_model_versions', function (Blueprint $table) {
                    try {
                        $table->dropForeign(['training_dataset_id']);
                    } catch (Throwable) {
                        // Already dropped or absent.
                    }
                    $table->dropColumn('training_dataset_id');
                });
            }
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_annotation_projects_touch_updated_at ON app.annotation_projects');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_annotation_items_touch_updated_at ON app.annotation_items');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_training_datasets_touch_updated_at ON app.training_datasets');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_training_dataset_items_touch_updated_at ON app.training_dataset_items');
        }

        Schema::dropIfExists('annotation_exports');
        Schema::dropIfExists('annotation_objects');
        Schema::dropIfExists('annotation_items');
        Schema::dropIfExists('annotation_projects');
        Schema::dropIfExists('training_dataset_items');
        Schema::dropIfExists('training_datasets');
    }

    public function down(): void
    {
        // Forward cleanup migration: removed annotation & training tables are restored via backup if needed.
    }
};
