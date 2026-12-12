<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('survey_missions', function (Blueprint $table): void {
            $table->jsonb('planned_coverage')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('survey_missions', function (Blueprint $table): void {
            $table->dropColumn('planned_coverage');
        });
    }
};
