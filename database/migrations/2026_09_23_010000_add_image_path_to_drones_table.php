<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drones', function (Blueprint $table): void {
            $table->string('image_path', 500)->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('drones', function (Blueprint $table): void {
            $table->dropColumn('image_path');
        });
    }
};
