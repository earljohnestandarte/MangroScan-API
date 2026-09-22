<?php

use App\Models\FlightSession;
use App\Models\MissionTeamMember;
use App\Models\NotificationLog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Backfill mission_assigned notifications for existing team members
        $teamMembers = MissionTeamMember::query()
            ->with(['mission', 'user'])
            ->get();

        foreach ($teamMembers as $member) {
            $mission = $member->mission;
            if (! $mission) {
                continue;
            }

            $alreadyNotified = NotificationLog::query()
                ->where('user_id', $member->user_id)
                ->where('notification_type', 'mission_assigned')
                ->where('message', 'like', "%{$mission->mission_code}%")
                ->exists();

            if (! $alreadyNotified) {
                $roleLabel = ucfirst(str_replace('_', ' ', $member->team_role));
                NotificationLog::query()->create([
                    'notification_id' => (string) Str::uuid(),
                    'user_id' => $member->user_id,
                    'notification_type' => 'mission_assigned',
                    'title' => "Assigned to {$mission->mission_code}",
                    'message' => "You have been assigned to mission {$mission->mission_code} ({$mission->mission_title}) as {$roleLabel}.",
                    'is_read' => false,
                    'created_at' => $member->assigned_at ?? now(),
                ]);
            }
        }

        // 2. Backfill flight_assigned notifications for existing flights
        $flights = FlightSession::query()
            ->with(['mission', 'pilot'])
            ->get();

        foreach ($flights as $flight) {
            if (! $flight->pilot_user_id) {
                continue;
            }

            $alreadyNotified = NotificationLog::query()
                ->where('user_id', $flight->pilot_user_id)
                ->where('notification_type', 'flight_assigned')
                ->where('message', 'like', "%{$flight->flight_code}%")
                ->exists();

            if (! $alreadyNotified) {
                $missionCode = $flight->mission?->mission_code ?? 'Mission';
                $missionTitle = $flight->mission?->mission_title ?? '';
                $suffix = $missionTitle ? " in mission {$missionCode} ({$missionTitle})" : " in mission {$missionCode}";

                NotificationLog::query()->create([
                    'notification_id' => (string) Str::uuid(),
                    'user_id' => $flight->pilot_user_id,
                    'notification_type' => 'flight_assigned',
                    'title' => "Assigned to flight {$flight->flight_code}",
                    'message' => "You have been assigned as pilot for flight {$flight->flight_code}{$suffix}.",
                    'is_read' => false,
                    'created_at' => $flight->created_at ?? now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Safe to leave notifications intact or remove generated backfills
    }
};
