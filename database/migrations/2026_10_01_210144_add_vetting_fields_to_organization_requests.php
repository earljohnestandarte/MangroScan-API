<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organization_requests', function (Blueprint $table): void {
            // Step 1: Institutional Profile extras
            $table->string('website_url', 500)->nullable()->after('address');
            $table->text('institutional_background')->nullable()->after('website_url');

            // Step 2: Survey Intent & Land Access
            $table->text('registration_reason')->nullable()->after('justification');
            $table->string('land_access_type', 80)->nullable()->after('registration_reason');
            $table->decimal('target_site_area_hectares', 10, 2)->nullable()->after('land_access_type');
            $table->string('intended_survey_frequency', 80)->nullable()->after('target_site_area_hectares');
            $table->string('target_coastal_region', 255)->nullable()->after('intended_survey_frequency');

            // Step 3: Personnel & Compliance
            $table->json('personnel')->nullable()->after('target_coastal_region');
            $table->boolean('caap_compliance_acknowledged')->default(false)->after('personnel');
            $table->boolean('data_sharing_agreed')->default(false)->after('caap_compliance_acknowledged');
        });
    }

    public function down(): void
    {
        Schema::table('organization_requests', function (Blueprint $table): void {
            $table->dropColumn([
                'website_url',
                'institutional_background',
                'registration_reason',
                'land_access_type',
                'target_site_area_hectares',
                'intended_survey_frequency',
                'target_coastal_region',
                'personnel',
                'caap_compliance_acknowledged',
                'data_sharing_agreed',
            ]);
        });
    }
};
