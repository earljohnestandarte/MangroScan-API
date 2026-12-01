<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('username', 80)->nullable()->unique()->after('last_name');
            $table->string('department', 120)->nullable()->after('position_title');
        });

        Schema::create('user_registration_requests', function (Blueprint $table): void {
            $table->uuid('registration_id')->primary();
            $table->uuid('organization_id')->index();
            $table->string('first_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100);
            $table->string('username', 80)->index();
            $table->string('email', 150)->index();
            $table->string('password', 255);
            $table->string('requested_role_code', 80);
            $table->string('requested_department', 120);
            $table->string('position_title', 100)->nullable();
            $table->string('status', 32)->default('pending')->index();
            $table->text('rejection_reason')->nullable();
            $table->uuid('reviewed_by')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->uuid('created_user_id')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_registration_requests');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['username']);
            $table->dropColumn(['username', 'department']);
        });
    }
};
