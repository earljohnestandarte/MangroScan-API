<?php

namespace App\Services\Validation;

use App\Exceptions\WorkflowConflictException;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\ValidationSession;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ValidationSessionCompletionService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function complete(
        ValidationSession $session,
        User $actor,
        string $notes,
        ?string $ipAddress,
        ?string $userAgent,
        ?string $requestId,
    ): ValidationSession {
        return DB::transaction(function () use ($session, $actor, $notes, $ipAddress, $userAgent, $requestId): ValidationSession {
            $locked = ValidationSession::query()->lockForUpdate()->findOrFail($session->validation_session_id);
            if ($locked->status !== 'open') {
                throw new WorkflowConflictException('Only an open validation session can be completed.', ['status' => $locked->status]);
            }
            $latestDecision = DB::table('validation_matches')
                ->where('validation_session_id', $locked->validation_session_id)
                ->max('validated_at');
            if ($latestDecision === null) {
                throw new WorkflowConflictException('At least one validation decision is required before completion.');
            }
            $matches = DB::table('validation_matches')->where('validation_session_id', $locked->validation_session_id);
            $pendingTrees = ValidationWorkspaceService::observationsFor($locked)
                ->whereNotIn('tree_observation_id', (clone $matches)->select('tree_observation_id')->whereNotNull('tree_observation_id'))
                ->count();
            $pendingReferences = DB::table('ground_truth_tree_records')
                ->where('validation_session_id', $locked->validation_session_id)->where('is_tree', true)
                ->whereNotIn('ground_truth_id', (clone $matches)->select('ground_truth_id')->whereNotNull('ground_truth_id'))
                ->count();
            if ($pendingTrees > 0 || $pendingReferences > 0) {
                throw new WorkflowConflictException(
                    "Review remaining records before completion. Pending observations: $pendingTrees. Unmatched field trees: $pendingReferences.",
                    ['pending_observations' => $pendingTrees, 'pending_ground_truth' => $pendingReferences],
                );
            }
            $metrics = DB::table('accuracy_metrics')->where('validation_session_id', $locked->validation_session_id);
            $latestMetric = (clone $metrics)->min('computed_at');
            $recomputations = AuditLog::query()->where('table_name', 'accuracy_metrics')
                ->where('record_id', $locked->validation_session_id)->where('action', 'accuracy.recompute');
            $coversCurrentDecisions = ! (clone $recomputations)->exists()
                || $recomputations->whereJsonContains('new_values->decision_count', (clone $matches)->count())->exists();
            if ((clone $metrics)->distinct()->count('metric_type') < 6
                || $latestMetric === null
                || ! $coversCurrentDecisions
                || CarbonImmutable::parse($latestMetric)->lt(CarbonImmutable::parse($latestDecision))) {
                throw new WorkflowConflictException('Accuracy metrics must be recomputed after the latest validation decision.');
            }

            $old = $locked->only(['status', 'notes', 'completed_at', 'completed_by']);
            $locked->forceFill([
                'status' => 'completed',
                'notes' => $notes,
                'completed_at' => now('UTC'),
                'completed_by' => $actor->user_id,
            ])->save();
            $this->auditLogger->record(
                action: 'validation.complete', tableName: 'validation_sessions', recordId: $locked->validation_session_id,
                userId: $actor->user_id, oldValues: $old,
                newValues: $locked->only(['status', 'notes', 'completed_at', 'completed_by']) + [
                    'review_totals' => (clone $matches)->selectRaw('match_status, COUNT(*) AS total')
                        ->groupBy('match_status')->pluck('total', 'match_status')->all(),
                ],
                ipAddress: $ipAddress, userAgent: $userAgent, requestId: $requestId,
            );

            return $locked->refresh();
        });
    }
}
