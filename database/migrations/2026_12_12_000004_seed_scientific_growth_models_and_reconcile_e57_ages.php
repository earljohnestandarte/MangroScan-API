<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public const ALAM_SIDDIQI_AVICENNIA_ID = '9a6b4101-7d5c-4c32-9b1f-201208150001';

    public const AVICENNIA_SPP_ID = '36d88ec1-5f6d-4703-a2cb-ace6831be293';

    public function up(): void
    {
        if (DB::table('mangrove_species')->where('species_id', self::AVICENNIA_SPP_ID)->exists()) {
            $now = now('UTC');
            $existing = DB::table('species_growth_models')
                ->where('species_id', self::AVICENNIA_SPP_ID)
                ->where('model_name', 'Alam and Siddiqi (2012) Avicennia Benchmark Increment')
                ->first();

            $payload = [
                'species_id' => self::AVICENNIA_SPP_ID,
                'model_name' => 'Alam and Siddiqi (2012) Avicennia Benchmark Increment',
                'formula_type' => 'custom',
                'formula_expression' => 'age_years = max(height_lower_bound_m / 0.34, horizontal_trunk_diameter_cm / 0.95)',
                'min_height_meters' => 3.74,
                'max_height_meters' => 5.44,
                'source_reference' => 'Alam, M.R. & Siddiqi, N.A. (2012). Bangladesh Journal of Forest Science, 32(1): Article 8, Table 2 (https://bjfsbd.org/wp-content/uploads/2023/08/vol.32-1-article-8-sp.pdf#page=5).',
                'confidence_notes' => 'Illustrative plantation benchmark increments (0.34 m/yr height, 0.95 cm/yr diameter) from 11-16 yr Avicennia officinalis plantations in Bangladesh. Conditional on provisional species assignment; E57 height is a structural lower bound and horizontal trunk diameter is not standard DBH at 1.3 m.',
                'is_active' => true,
                'updated_at' => $now,
            ];

            if ($existing) {
                DB::table('species_growth_models')
                    ->where('growth_model_id', $existing->growth_model_id)
                    ->update($payload);
            } else {
                DB::table('species_growth_models')->insert([
                    'growth_model_id' => self::ALAM_SIDDIQI_AVICENNIA_ID,
                    ...$payload,
                    'created_at' => $now,
                ]);
            }
        }

        if (DB::getDriverName() === 'pgsql') {
            $roleExists = DB::selectOne("SELECT 1 FROM pg_roles WHERE rolname = 'mangroscan_api_rw'");
            if ($roleExists !== null) {
                DB::statement('GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE app.mangrove_species TO mangroscan_api_rw');
                DB::statement('GRANT SELECT, INSERT, UPDATE ON TABLE app.species_growth_models TO mangroscan_api_rw');
                DB::statement('GRANT SELECT, INSERT, UPDATE ON TABLE app.age_estimations TO mangroscan_api_rw');
            }
        }
    }

    public function down(): void
    {
        DB::table('species_growth_models')
            ->where('growth_model_id', self::ALAM_SIDDIQI_AVICENNIA_ID)
            ->delete();
    }
};
