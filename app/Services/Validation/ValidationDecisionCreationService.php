<?php

namespace App\Services\Validation;

use App\Exceptions\WorkflowConflictException;
use App\Models\AuditLog;
use App\Models\GroundTruthTreeRecord;
use App\Models\MangroveSpecies;
use App\Models\TreeObservation;
use App\Models\User;
use App\Models\ValidationMatch;
use App\Models\ValidationSession;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ValidationDecisionCreationService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /** @param array<string, mixed> $data */
    public function create(
        ValidationSession $session,
        User $actor,
        array $data,
        ?string $ipAddress,
        ?string $userAgent,
        ?string $requestId,
    ): ValidationMatch {
        try {
            return DB::transaction(function () use ($session, $actor, $data, $ipAddress, $userAgent, $requestId): ValidationMatch {
                $current = ValidationSession::query()->lockForUpdate()->findOrFail($session->validation_session_id);
                if ($current->status !== 'open') {
                    throw new WorkflowConflictException(
                        'Validation decisions can only be added to an open validation session.',
                        ['status' => $current->status],
                    );
                }

                $truth = $this->truth($current, $data['ground_truth_id'] ?? null);
                $tree = $this->tree($current, $data['tree_observation_id'] ?? null);
                $acceptedSpeciesId = $this->speciesId($data['accepted_species_id'] ?? null);
                $this->rejectDuplicate($current, $truth, $tree);

                if ($truth !== null && ! $truth->is_tree) {
                    throw new WorkflowConflictException('Select a ground-truth record that identifies a tree.');
                }

                $prediction = $tree === null ? null : $this->originalPrediction($tree);
                $reference = $truth === null ? null : [
                    'ground_truth_id' => $truth->ground_truth_id,
                    'species_id' => $acceptedSpeciesId ?? $truth->species_id,
                    'height_m' => $data['accepted_height_m'] ?? $truth->measured_height_meters,
                    'estimated_age_years' => $data['accepted_age_years'] ?? $truth->estimated_age_years,
                    'tree_location' => $data['corrected_geometry']
                        ?? $this->geometry('ground_truth_tree_records', 'ground_truth_id', $truth->ground_truth_id, 'ground_location'),
                ];
                $metrics = $this->metrics($prediction, $reference);
                $evidence = is_array($data['validation_evidence'] ?? null) ? $data['validation_evidence'] : [];
                unset($evidence['original_prediction'], $evidence['reference_measurements'], $evidence['accepted_observation']);
                if ($prediction !== null) {
                    $evidence['original_prediction'] = $prediction;
                }
                if ($reference !== null) {
                    $evidence['reference_measurements'] = $reference;
                }
                if ($tree !== null && $data['decision'] !== 'false_positive') {
                    $corrected = $data['decision'] === 'corrected';
                    $evidence['accepted_observation'] = [
                        'species_id' => ($corrected ? $acceptedSpeciesId : null) ?? $tree->final_species_id,
                        'height_m' => ($corrected ? ($data['accepted_height_m'] ?? null) : null) ?? $tree->final_height_meters,
                        'estimated_age_years' => ($corrected ? ($data['accepted_age_years'] ?? null) : null) ?? $tree->final_estimated_age_years,
                        'tree_location' => ($corrected ? ($data['corrected_geometry'] ?? null) : null)
                            ?? $this->geometry('tree_observations', 'tree_observation_id', $tree->tree_observation_id, 'tree_location'),
                    ];
                }

                $id = (string) Str::uuid();
                $validatedAt = now('UTC');
                $notesValue = $data['notes'] ?? null;
                $rejectionReasonValue = $data['decision'] === 'false_positive'
                    ? ($data['rejection_reason'] ?? $notesValue)
                    : null;
                $values = [
                    'validation_match_id' => $id,
                    'validation_session_id' => $current->validation_session_id,
                    'ground_truth_id' => $truth?->ground_truth_id,
                    'tree_observation_id' => $tree?->tree_observation_id,
                    'match_status' => $data['decision'],
                    'accepted_species_id' => $acceptedSpeciesId,
                    'accepted_height_m' => $data['accepted_height_m'] ?? null,
                    'accepted_age_years' => $data['accepted_age_years'] ?? null,
                    'notes' => $notesValue ?? $rejectionReasonValue,
                    'validation_evidence' => $evidence !== []
                        ? json_encode($evidence, JSON_THROW_ON_ERROR)
                        : null,
                    ...$metrics,
                    'validated_by' => $actor->user_id,
                    'validated_at' => $validatedAt,
                ];

                $this->insert($values, $data['corrected_geometry'] ?? null);
                $this->applyTreeOutcome($tree, $actor, $validatedAt, $data, $acceptedSpeciesId, $rejectionReasonValue, $prediction);

                $this->auditLogger->record(
                    action: 'validation.decision.create',
                    tableName: 'validation_matches',
                    recordId: $id,
                    userId: $actor->user_id,
                    oldValues: null,
                    newValues: [
                        ...$values,
                        'corrected_geometry' => $data['corrected_geometry'] ?? null,
                        'validation_evidence' => $evidence !== [] ? $evidence : null,
                        'original_prediction_version' => $prediction['snapshot_version'] ?? null,
                    ],
                    ipAddress: $ipAddress,
                    userAgent: $userAgent,
                    requestId: $requestId,
                );

                return ValidationMatch::query()->withCorrectedGeometryGeoJson()->findOrFail($id);
            });
        } catch (WorkflowConflictException $conflict) {
            $this->auditLogger->record(
                action: 'validation.decision.conflict',
                tableName: 'validation_matches',
                recordId: (string) ($data['tree_observation_id'] ?? $data['ground_truth_id'] ?? $session->validation_session_id),
                userId: $actor->user_id,
                oldValues: null,
                newValues: [
                    'outcome' => 'rejected_conflict',
                    'reason' => $conflict->getMessage(),
                    'validation_session_id' => $session->validation_session_id,
                    'tree_observation_id' => $data['tree_observation_id'] ?? null,
                    'ground_truth_id' => $data['ground_truth_id'] ?? null,
                    'decision' => $data['decision'] ?? null,
                ],
                ipAddress: $ipAddress,
                userAgent: $userAgent,
                requestId: $requestId,
            );

            throw $conflict;
        }
    }

    private function truth(ValidationSession $session, ?string $id): ?GroundTruthTreeRecord
    {
        if ($id === null) {
            return null;
        }

        return GroundTruthTreeRecord::query()
            ->where('validation_session_id', $session->validation_session_id)
            ->lockForUpdate()
            ->findOrFail($id);
    }

    private function tree(ValidationSession $session, ?string $id): ?TreeObservation
    {
        if ($id === null) {
            return null;
        }

        return ValidationWorkspaceService::observationsFor($session)->lockForUpdate()->findOrFail($id);
    }

    private function speciesId(?string $id): ?string
    {
        if ($id === null) {
            return null;
        }

        return MangroveSpecies::query()->where('is_active', true)->findOrFail($id)->species_id;
    }

    private function rejectDuplicate(
        ValidationSession $session,
        ?GroundTruthTreeRecord $truth,
        ?TreeObservation $tree,
    ): void {
        if ($tree !== null && ValidationMatch::query()
            ->where('validation_session_id', $session->validation_session_id)
            ->where('tree_observation_id', $tree->tree_observation_id)
            ->exists()) {
            throw new WorkflowConflictException('This detection was modified by another user. Reload.');
        }

        if ($truth !== null && ValidationMatch::query()
            ->where('validation_session_id', $session->validation_session_id)
            ->where('ground_truth_id', $truth->ground_truth_id)
            ->exists()) {
            throw new WorkflowConflictException('This ground-truth record already has a decision in the session.');
        }
    }

    /** @return array<string, mixed> */
    private function originalPrediction(TreeObservation $tree): array
    {
        $audited = AuditLog::query()->select('record_id')
            ->where('table_name', 'validation_matches')->where('action', 'validation.decision.create')
            ->whereJsonContains('new_values->original_prediction_version', 1);
        $prior = $tree->validationMatches()->whereIn('validation_match_id', $audited)
            ->orderBy('validated_at')->orderBy('validation_match_id')->first(['validation_evidence']);
        if ($prior !== null) {
            return $prior->validation_evidence['original_prediction'];
        }

        $species = $tree->speciesPredictions()->with('predictedSpecies')
            ->orderByDesc('is_final')->orderBy('rank_no')->orderByDesc('created_at')
            ->orderBy('classification_result_id')->first();
        // Lower bounds remain in the source evidence without being used as complete heights.
        $height = $tree->heightEstimations()->orderByDesc('is_final')->orderByDesc('created_at')
            ->orderBy('height_estimation_id')->first();
        $age = $tree->ageEstimations()->orderByDesc('is_final')->orderByDesc('created_at')
            ->orderBy('age_estimation_id')->first();
        $untouched = $tree->validation_status === 'unvalidated' && $tree->verified_at === null;
        $speciesId = $species?->predicted_species_id ?? ($untouched ? $tree->final_species_id : null);

        return [
            'snapshot_version' => 1,
            'tree_observation_id' => $tree->tree_observation_id,
            'model_run_id' => $tree->model_run_id,
            'source_media_id' => $tree->source_media_id,
            'source_dataset_id' => $tree->source_dataset_id,
            'species_id' => $speciesId,
            'ai_category' => $tree->ai_category ?? $species?->predictedSpecies?->scientific_name
                ?? ($speciesId === null ? null : MangroveSpecies::query()->where('species_id', $speciesId)->value('scientific_name')),
            'ai_confidence' => $tree->ai_confidence ?? $tree->detection_confidence,
            'detection_confidence' => $tree->detection_confidence,
            'height_m' => $height === null ? ($untouched ? $tree->final_height_meters : null) : ($height->is_final ? $height->height_meters : null),
            'estimated_age_years' => $age === null ? ($untouched ? $tree->final_estimated_age_years : null) : ($age->is_final ? $age->estimated_age_years : null),
            'tree_location' => $untouched ? $this->geometry('tree_observations', 'tree_observation_id', $tree->tree_observation_id, 'tree_location') : null,
            'crown_polygon' => $this->geometry('tree_observations', 'tree_observation_id', $tree->tree_observation_id, 'crown_polygon'),
            'bounding_box' => $tree->bounding_box,
            'classification' => $species?->only(['classification_result_id', 'model_run_id', 'confidence_score', 'classification_basis', 'is_final']),
            'height_estimation' => $height?->only(['height_estimation_id', 'model_run_id', 'height_meters', 'method', 'source_dataset_id', 'measurement_notes', 'is_final']),
            'age_estimation' => $age?->only(['age_estimation_id', 'height_estimation_id', 'growth_model_id', 'estimated_age_years', 'assumptions', 'is_final']),
        ];
    }

    /** @param array<string, mixed>|null $prediction @param array<string, mixed>|null $reference @return array<string, float|bool|null> */
    private function metrics(?array $prediction, ?array $reference): array
    {
        if ($reference === null || $prediction === null) {
            return [
                'distance_error_meters' => null,
                'species_correct' => null,
                'height_error_meters' => null,
                'age_error_years' => null,
            ];
        }

        return [
            'distance_error_meters' => $this->distance($prediction['tree_location'], $reference['tree_location']),
            'species_correct' => $reference['species_id'] === null || $prediction['species_id'] === null
                ? null
                : $prediction['species_id'] === $reference['species_id'],
            'height_error_meters' => $reference['height_m'] === null || $prediction['height_m'] === null
                ? null
                : round(abs((float) $prediction['height_m'] - (float) $reference['height_m']), 4),
            'age_error_years' => $reference['estimated_age_years'] === null || $prediction['estimated_age_years'] === null
                ? null
                : round(abs((float) $prediction['estimated_age_years'] - (float) $reference['estimated_age_years']), 4),
        ];
    }

    /** @param array<string, mixed> $data @param array<string, mixed>|null $prediction */
    private function applyTreeOutcome(
        ?TreeObservation $tree,
        User $actor,
        mixed $validatedAt,
        array $data,
        ?string $acceptedSpeciesId,
        ?string $rejectionReason,
        ?array $prediction,
    ): void {
        if ($tree === null) {
            return;
        }

        $updates = [
            'validation_status' => match ($data['decision']) {
                'matched' => 'validated',
                'corrected' => 'corrected',
                'false_positive' => 'rejected',
            },
            'ai_category' => $prediction['ai_category'],
            'ai_confidence' => $tree->ai_confidence ?? $tree->detection_confidence,
            'requires_manual_verification' => false,
            'verified_by' => $actor->user_id,
            'verified_at' => $validatedAt,
            'rejection_reason' => $data['decision'] === 'false_positive' ? $rejectionReason : null,
            'updated_at' => $validatedAt,
        ];

        if ($data['decision'] === 'corrected') {
            foreach ([
                'accepted_height_m' => 'final_height_meters',
                'accepted_age_years' => 'final_estimated_age_years',
            ] as $input => $column) {
                if (array_key_exists($input, $data) && $data[$input] !== null) {
                    $updates[$column] = $data[$input];
                }
            }
            if ($acceptedSpeciesId !== null) {
                $updates['final_species_id'] = $acceptedSpeciesId;
            }
        }

        DB::table('tree_observations')->where('tree_observation_id', $tree->tree_observation_id)->update($updates);

        DB::table('confidence_flags')
            ->where('result_type', 'detection')
            ->where('result_id', $tree->tree_observation_id)
            ->update([
                'status' => $data['decision'] === 'false_positive' ? 'dismissed' : 'resolved',
                'resolution_notes' => $data['decision'] === 'false_positive' ? $rejectionReason : ($data['notes'] ?? 'Verified during specialist review.'),
                'updated_at' => $validatedAt,
            ]);
        if ($data['decision'] === 'corrected' && isset($data['corrected_geometry'])) {
            $geoJson = json_encode($data['corrected_geometry'], JSON_THROW_ON_ERROR);
            if (DB::getDriverName() === 'pgsql') {
                DB::update(
                    'UPDATE tree_observations SET tree_location = ST_SetSRID(ST_GeomFromGeoJSON(?), 4326) WHERE tree_observation_id = ?',
                    [$geoJson, $tree->tree_observation_id],
                );
            } else {
                DB::table('tree_observations')->where('tree_observation_id', $tree->tree_observation_id)
                    ->update(['tree_location' => $geoJson]);
            }
        }
    }

    /** @param array<string, mixed>|null $geometry */
    private function insert(array $values, ?array $geometry): void
    {
        $geoJson = $geometry === null ? null : json_encode($geometry, JSON_THROW_ON_ERROR);
        if (DB::getDriverName() === 'pgsql') {
            DB::insert(<<<'SQL'
                INSERT INTO validation_matches (
                    validation_match_id, validation_session_id, ground_truth_id, tree_observation_id,
                    match_status, accepted_species_id, accepted_height_m, accepted_age_years,
                    corrected_geometry, notes, validation_evidence, distance_error_meters,
                    species_correct, height_error_meters, age_error_years, validated_by, validated_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ST_SetSRID(ST_GeomFromGeoJSON(?), 4326), ?, ?::jsonb, ?, ?, ?, ?, ?, ?)
                SQL, [
                $values['validation_match_id'], $values['validation_session_id'], $values['ground_truth_id'],
                $values['tree_observation_id'], $values['match_status'], $values['accepted_species_id'],
                $values['accepted_height_m'], $values['accepted_age_years'], $geoJson, $values['notes'],
                $values['validation_evidence'], $values['distance_error_meters'], $values['species_correct'],
                $values['height_error_meters'], $values['age_error_years'], $values['validated_by'],
                $values['validated_at'],
            ]);

            return;
        }

        DB::table('validation_matches')->insert($values + ['corrected_geometry' => $geoJson]);
    }

    /** @return array<string, mixed>|null */
    private function geometry(string $table, string $key, string $id, string $column): ?array
    {
        $value = DB::getDriverName() === 'pgsql'
            ? DB::table($table)->where($key, $id)->selectRaw("ST_AsGeoJSON($column)::json AS geometry")->value('geometry')
            : DB::table($table)->where($key, $id)->value($column);

        return is_string($value) ? json_decode($value, true, flags: JSON_THROW_ON_ERROR) : $value;
    }

    /** @param array<string, mixed>|null $from @param array<string, mixed>|null $to */
    private function distance(?array $from, ?array $to): ?float
    {
        if (($from['type'] ?? null) !== 'Point' || ($to['type'] ?? null) !== 'Point') {
            return null;
        }
        [$fromLon, $fromLat] = $from['coordinates'];
        [$toLon, $toLat] = $to['coordinates'];
        $latDelta = deg2rad((float) $toLat - (float) $fromLat);
        $lonDelta = deg2rad((float) $toLon - (float) $fromLon);
        $a = sin($latDelta / 2) ** 2
            + cos(deg2rad((float) $fromLat)) * cos(deg2rad((float) $toLat)) * sin($lonDelta / 2) ** 2;
        $a = min(1.0, max(0.0, $a));

        return round(6371008.8 * 2 * atan2(sqrt($a), sqrt(1 - $a)), 4);
    }
}
