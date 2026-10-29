<?php

namespace App\Services\Dashboard;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DashboardReadModelRefresher
{
    /**
     * Refresh the PostgreSQL dashboard snapshot.
     *
     * SQLite exposes the same relation as a live compatibility view, so it
     * requires no refresh. Calls made inside a transaction automatically use
     * PostgreSQL's non-concurrent refresh mode.
     */
    public function refresh(bool $concurrently = true, bool $force = false): bool
    {
        if (DB::getDriverName() !== 'pgsql') {
            return false;
        }

        // In non-testing environments, throttle refresh to avoid thundering herd on concurrent GETs
        if (! $force && ! app()->environment('testing')) {
            $ttlKey = 'mv_dashboard_mission_metrics_refreshed_at';
            $lockKey = 'mv_dashboard_mission_metrics_lock';
            if (Cache::has($ttlKey)) {
                return false;
            }

            return (bool) Cache::lock($lockKey, 15)->get(function () use ($concurrently, $ttlKey) {
                $modifier = $concurrently && DB::transactionLevel() === 0 ? ' CONCURRENTLY' : '';
                DB::statement("REFRESH MATERIALIZED VIEW{$modifier} mv_dashboard_mission_metrics");
                Cache::put($ttlKey, true, now()->addSeconds(30));
                return true;
            });
        }

        $modifier = $concurrently && DB::transactionLevel() === 0 ? ' CONCURRENTLY' : '';
        DB::statement("REFRESH MATERIALIZED VIEW{$modifier} mv_dashboard_mission_metrics");

        return true;
    }
}
