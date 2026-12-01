<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'last_login_at')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->timestampTz('last_login_at')->nullable()->after('email_verified_at');
            });
        }

        if (Schema::hasTable('personal_access_tokens')) {
            $tokenLogins = DB::table('personal_access_tokens')
                ->whereNotNull('last_used_at')
                ->selectRaw('tokenable_id, MAX(last_used_at) as last_seen_at')
                ->groupBy('tokenable_id')
                ->get();

            foreach ($tokenLogins as $row) {
                $seenAt = Carbon::parse($row->last_seen_at, 'UTC')->toIso8601String();
                DB::table('users')
                    ->where('user_id', $row->tokenable_id)
                    ->whereNull('last_login_at')
                    ->update(['last_login_at' => $seenAt]);
            }
        }

        if (Schema::hasTable('audit_logs')) {
            $driver = DB::getDriverName();
            $auditLogins = $driver === 'pgsql'
                ? DB::table('audit_logs')
                    ->where('action', 'auth.login')
                    ->whereNotNull('user_id')
                    ->selectRaw("user_id, MAX((created_at AT TIME ZONE current_setting('TIMEZONE')) AT TIME ZONE 'UTC') as logged_at")
                    ->groupBy('user_id')
                    ->get()
                : DB::table('audit_logs')
                    ->where('action', 'auth.login')
                    ->whereNotNull('user_id')
                    ->selectRaw('user_id, MAX(created_at) as logged_at')
                    ->groupBy('user_id')
                    ->get();

            foreach ($auditLogins as $row) {
                if (! $row->logged_at) {
                    continue;
                }
                $loggedAt = Carbon::parse($row->logged_at, 'UTC');
                $current = DB::table('users')->where('user_id', $row->user_id)->value('last_login_at');
                if ($current === null || Carbon::parse($current)->utc()->lessThan($loggedAt)) {
                    DB::table('users')
                        ->where('user_id', $row->user_id)
                        ->update(['last_login_at' => $loggedAt->toIso8601String()]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'last_login_at')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('last_login_at');
            });
        }
    }
};
