<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_requests', function (Blueprint $table): void {
            $table->uuid('request_id')->primary();
            $table->string('organization_name', 160);
            $table->string('organization_type', 80)->default('government');
            $table->string('contact_name', 160);
            $table->string('contact_email', 255);
            $table->string('contact_phone', 50)->nullable();
            $table->text('address')->nullable();
            $table->text('justification')->nullable();
            $table->string('status', 30)->default('pending');
            $table->text('rejection_reason')->nullable();
            $table->uuid('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->uuid('created_organization_id')->nullable();
            $table->timestamps();

            $table->foreign('reviewed_by')
                ->references('user_id')
                ->on('users')
                ->nullOnDelete();

            $table->foreign('created_organization_id')
                ->references('organization_id')
                ->on('organizations')
                ->nullOnDelete();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_requests');
    }
};
