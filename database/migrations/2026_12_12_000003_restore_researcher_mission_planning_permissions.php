<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** @var list<string> */
    private const PERMISSION_CODES = [
        'missions.create',
        'missions.update',
        'missions.complete',
    ];

    public function up(): void
    {
        $roleIds = DB::table('roles')
            ->where('role_code', 'researcher')
            ->pluck('role_id');

        $permissionIds = DB::table('permissions')
            ->whereIn('permission_code', self::PERMISSION_CODES)
            ->pluck('permission_id');

        if ($roleIds->isEmpty() || $permissionIds->isEmpty()) {
            return;
        }

        $now = now();
        $rows = [];
        foreach ($roleIds as $roleId) {
            foreach ($permissionIds as $permissionId) {
                $exists = DB::table('role_permissions')
                    ->where('role_id', $roleId)
                    ->where('permission_id', $permissionId)
                    ->exists();
                if (! $exists) {
                    $rows[] = [
                        'role_id' => $roleId,
                        'permission_id' => $permissionId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        if ($rows !== []) {
            DB::table('role_permissions')->insert($rows);
        }
    }

    public function down(): void
    {
        // Forward-only remediation preserving restored researcher mission planning permissions.
    }
};
