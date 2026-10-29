<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tree_observations', function (Blueprint $table) {
            $table->index(['mission_id', 'final_species_id'], 'tree_obs_mission_species_idx');
        });
    }

    public function down(): void
    {
        Schema::table('tree_observations', function (Blueprint $table) {
            $table->dropIndex('tree_obs_mission_species_idx');
        });
    }
};
