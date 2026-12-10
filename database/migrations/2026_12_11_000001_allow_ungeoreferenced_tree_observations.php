<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE tree_observations ALTER COLUMN tree_location DROP NOT NULL');

        // The first E57 integration copied one site/takeoff coordinate onto every local-frame
        // tree and promoted provisional values into final research fields. Restrict the repair
        // to its own unvalidated E57-derived rows so validated or unrelated observations remain
        // untouched.
        DB::statement(<<<'SQL'
            UPDATE tree_observations
            SET tree_location = NULL,
                final_species_id = NULL,
                final_height_meters = NULL,
                final_estimated_age_years = NULL,
                updated_at = CURRENT_TIMESTAMP
            WHERE source_dataset_id IS NOT NULL
              AND validation_status = 'unvalidated'
              AND bounding_box ->> 'source' = 'e57_spatial_pipeline'
            SQL);

        DB::statement(<<<'SQL'
            UPDATE canopy_height_estimations
            SET is_final = FALSE
            WHERE source_dataset_id IN (
                SELECT sensor_dataset_id
                FROM sensor_datasets
                WHERE processing_profile IS NOT NULL
            )
            SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        if (DB::table('tree_observations')->whereNull('tree_location')->exists()) {
            throw new RuntimeException(
                'Cannot restore a non-null tree_location while ungeoreferenced observations exist.'
            );
        }

        DB::statement('ALTER TABLE tree_observations ALTER COLUMN tree_location SET NOT NULL');
    }
};
