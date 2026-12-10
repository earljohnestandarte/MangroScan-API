<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Legacy duplicate Laravel/application tables accidentally created in `public`
     * during an earlier migration run before `search_path = app, public` took effect.
     *
     * PostGIS objects (`spatial_ref_sys`, `geometry_columns`, `geography_columns`)
     * and extensions (`postgis`, `pgcrypto`) in `public` MUST be preserved.
     *
     * @var list<string>
     */
    private array $duplicatePublicTables = [
        'role_permissions',
        'user_roles',
        'personal_access_tokens',
        'password_reset_tokens',
        'permissions',
        'roles',
        'users',
        'organizations',
        'cache_locks',
        'cache',
        'failed_jobs',
        'job_batches',
        'jobs',
        'migrations',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $hasAuthoritativeUsers = DB::selectOne(
            "SELECT 1 FROM information_schema.tables WHERE table_schema = 'app' AND table_name = 'users'"
        );
        if (! $hasAuthoritativeUsers) {
            return;
        }

        foreach ($this->duplicatePublicTables as $table) {
            $rowCount = 0;
            $exists = DB::selectOne(
                "SELECT 1 FROM information_schema.tables WHERE table_schema = 'public' AND table_name = ?",
                [$table]
            );
            if (! $exists) {
                continue;
            }

            if ($table !== 'migrations') {
                $rowCount = (int) DB::selectOne("SELECT COUNT(*) AS cnt FROM public.\"{$table}\"")->cnt;
                if ($rowCount > 0) {
                    throw new RuntimeException(
                        "Refusing to drop public.{$table} automatically because it contains {$rowCount} row(s)."
                    );
                }
            }

            DB::unprepared("DROP TABLE IF EXISTS public.\"{$table}\"");
        }

        foreach (['failed_jobs_id_seq', 'jobs_id_seq', 'migrations_id_seq'] as $seq) {
            DB::unprepared("DROP SEQUENCE IF EXISTS public.\"{$seq}\"");
        }
    }

    public function down(): void
    {
        // Forward schema consolidation migration; public duplicates remain removed.
    }
};
