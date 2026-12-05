<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permissionId = DB::table('permissions')
            ->where('permission_code', 'missions.delete')
            ->value('permission_id');

        if ($permissionId === null) {
            return;
        }

        $now = now();
        $grants = DB::table('roles')
            ->where('role_code', 'researcher')
            ->where('is_system_role', true)
            ->where('is_deleted', false)
            ->pluck('role_id')
            ->map(fn (string $roleId): array => [
                'role_id' => $roleId,
                'permission_id' => $permissionId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

        DB::table('role_permissions')->insertOrIgnore($grants->all());
    }

    public function down(): void
    {
        // A grant may have existed before this backfill or been assigned by onboarding.
        // Preserve those grants because the migration cannot distinguish their origin.
    }
};
