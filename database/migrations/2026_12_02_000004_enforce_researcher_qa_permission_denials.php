<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $researcherRoles = DB::table('roles')->select('role_id')
            ->where('role_code', 'researcher')
            ->where('is_system_role', true);
        $deniedPermissions = DB::table('permissions')->select('permission_id')
            ->whereIn('permission_code', [
                'missions.create', 'missions.update', 'missions.complete',
                'media.upload', 'processing_jobs.create', 'processing_jobs.manage',
                'validation.create', 'validation.record_ground_truth', 'validation.decide', 'validation.complete',
            ]);

        DB::table('role_permissions')
            ->whereIn('role_id', $researcherRoles)
            ->whereIn('permission_id', $deniedPermissions)
            ->delete();
    }

    public function down(): void
    {
        // Do not restore permissions explicitly denied by the acceptance matrix.
    }
};
