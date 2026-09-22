<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('flight_sessions', function (Blueprint $table): void {
            $table->string('flight_mode', 20)->default('autonomous')->after('flight_code');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE flight_sessions ADD CONSTRAINT flight_sessions_mode_check CHECK (flight_mode IN ('autonomous', 'manual'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE flight_sessions DROP CONSTRAINT IF EXISTS flight_sessions_mode_check');
        }
        Schema::table('flight_sessions', fn (Blueprint $table): Blueprint => $table->dropColumn('flight_mode'));
    }
};