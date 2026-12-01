<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class AuditLogResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $payload = [
            'audit_log_id' => $this->audit_log_id,
            'user_id' => $this->user_id,
            'action' => $this->action,
            'table_name' => $this->table_name,
            'record_id' => $this->record_id,
            'old_values' => $this->old_values,
            'new_values' => $this->new_values,
            'ip_address' => $this->ip_address,
            'user_agent' => $this->user_agent,
            'request_id' => $this->request_id,
            'created_at' => $this->created_at?->utc()->toIso8601String(),
        ];

        if ($request->boolean('include_actors')) {
            $actor = $this->relationLoaded('user') ? $this->user : null;
            $payload['username'] = $actor
                ? ($actor->trashed() ? 'Deleted user' : ($actor->username ?: $actor->email))
                : 'System';
            $payload['actor_name'] = $actor
                ? ($actor->trashed() ? 'Deleted user' : trim("{$actor->first_name} {$actor->last_name}"))
                : 'System';
            $payload['action_label'] = self::humanActionLabel((string) $this->action);
            $payload['outcome'] = self::deriveOutcome((string) $this->action, $this->new_values);
        }

        return $payload;
    }

    private static function humanActionLabel(string $action): string
    {
        return match ($action) {
            'mission.create' => 'Create mission',
            'mission.update' => 'Update mission',
            'mission.approval' => 'Approve mission',
            'mission.start' => 'Start mission',
            'mission.complete' => 'Complete mission',
            'media.upload.initiate', 'media.upload.complete' => 'Upload image',
            'media.upload.failed', 'media.upload.rejected' => 'Upload image (Failed)',
            'media.delete' => 'Delete image',
            'validation.decision.create', 'validation.session.complete' => 'Validate detection',
            'validation.decision.conflict' => 'Validate detection (Conflict)',
            'role.assign' => 'Change role',
            'user.create' => 'Create user',
            'user.update' => 'Update user',
            'user.activation.update' => 'Change user status',
            'user.delete' => 'Delete user',
            'user.registration.submit' => 'Submit registration',
            'user.registration.approve' => 'Approve registration',
            'user.registration.reject' => 'Reject registration',
            'report.create', 'report.update' => 'Update report',
            'report.generate.queue', 'report.generate.complete' => 'Generate report',
            'report.csv.export', 'report.pdf.download', 'export.queue', 'export.download.issue' => 'Export report',
            'auth.login' => 'Login',
            'auth.logout' => 'Logout',
            'auth.failed' => 'Failed login',
            'access.denied' => 'Access denied',
            default => Str::headline(str_replace('.', ' ', $action)),
        };
    }

    /** @param array<string, mixed>|null $newValues */
    private static function deriveOutcome(string $action, mixed $newValues): string
    {
        $raw = is_array($newValues) ? strtolower((string) ($newValues['outcome'] ?? '')) : '';
        if ($raw === 'denied' || $action === 'access.denied') {
            return 'Denied';
        }
        if ($raw === 'failed'
            || str_contains($raw, 'rejected')
            || str_ends_with($action, '.failed')
            || str_ends_with($action, '.rejected')
            || str_ends_with($action, '.conflict')) {
            return 'Failed';
        }

        return 'Success';
    }
}
