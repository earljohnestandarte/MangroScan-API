<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('role_permissions')) {
            return;
        }

        $deprecated = DB::table('permissions')
            ->where('permission_code', 'site_permissions.manage')
            ->pluck('permission_id')
            ->all();

        if ($deprecated !== []) {
            DB::table('role_permissions')->whereIn('permission_id', $deprecated)->delete();
            DB::table('permissions')->whereIn('permission_id', $deprecated)->delete();
        }
    }

    public function down(): void
    {
        // Deprecated permission removed alongside site_access_permissions.
    }
};
