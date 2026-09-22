<?php

namespace App\Services\Notification;

use App\Models\NotificationLog;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class NotificationDispatcherService
{
    /**
     * Dispatch a single notification to a user.
     */
    public function notify(
        string $userId,
        string $type,
        string $title,
        string $message,
    ): NotificationLog {
        return NotificationLog::query()->create([
            'notification_id' => (string) Str::uuid(),
            'user_id' => $userId,
            'notification_type' => $type,
            'title' => $title,
            'message' => $message,
            'is_read' => false,
            'created_at' => now(),
        ]);
    }

    /**
     * Dispatch notifications to multiple users.
     *
     * @param  iterable<string>  $userIds
     * @return Collection<int, NotificationLog>
     */
    public function notifyUsers(
        iterable $userIds,
        string $type,
        string $title,
        string $message,
    ): Collection {
        $created = collect();
        $uniqueIds = collect($userIds)->filter()->unique();

        foreach ($uniqueIds as $userId) {
            $created->push($this->notify($userId, $type, $title, $message));
        }

        return $created;
    }
}
