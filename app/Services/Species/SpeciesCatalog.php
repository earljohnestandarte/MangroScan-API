<?php

namespace App\Services\Species;

use App\Exceptions\WorkflowConflictException;
use App\Models\MangroveSpecies;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SpeciesCatalog
{
    public function __construct(private readonly AuditLogger $audit, private readonly SpeciesPhotos $photos) {}

    public function write(?string $id, array $data, Request $request): MangroveSpecies
    {
        return DB::transaction(function () use ($id, $data, $request): MangroveSpecies {
            $this->lockNames();
            $record = $id === null ? new MangroveSpecies : MangroveSpecies::query()->lockForUpdate()->findOrFail($id);
            $before = $record->exists ? $record->getAttributes() : null;
            if (isset($data['scientific_name'])) {
                $name = Str::lower($data['scientific_name']);
                $duplicate = MangroveSpecies::query()->whereRaw('LOWER(scientific_name) = ?', [$name])
                    ->when($id !== null, fn ($query) => $query->whereKeyNot($id))->exists();
                if ($duplicate) {
                    throw ValidationException::withMessages(['scientific_name' => ['This scientific name is already in the catalog.']]);
                }
                if ($record->exists && $name !== Str::lower($record->scientific_name) && $this->mapped($record)) {
                    throw new WorkflowConflictException('This name is mapped to an inference label.');
                }
            }
            if ($record->exists && array_key_exists('common_name', $data)
                && $data['common_name'] !== $record->common_name && $this->isModelLabel($record->common_name)) {
                throw new WorkflowConflictException('This common name is mapped to an inference label.');
            }

            $record->fill($data)->save();
            $action = $before === null ? 'create' : 'update';
            if ($before !== null && $record->wasChanged('is_active')) {
                $action = $record->is_active ? 'restore' : 'archive';
            }
            $record->refresh();
            $this->record($action, $record, $before, $record->getAttributes(), $request);

            return $record;
        });
    }

    public function delete(string $id, string $confirmedName, Request $request): void
    {
        try {
            DB::transaction(function () use ($id, $confirmedName, $request): void {
                $record = MangroveSpecies::query()->lockForUpdate()->findOrFail($id);
                if ($confirmedName !== $record->scientific_name) {
                    throw ValidationException::withMessages(['confirm_name' => ['Type the scientific name exactly as displayed.']]);
                }
                if ($record->is_active) {
                    throw new WorkflowConflictException('Archive the species before requesting permanent deletion.');
                }
                if ($this->mapped($record)) {
                    throw new WorkflowConflictException('An inference label still references this species. Keep it archived.');
                }
                if ($this->photos->gallery($id)['photos'] !== []) {
                    throw new WorkflowConflictException('Remove the species photographs before permanently deleting it.');
                }

                $before = $record->getAttributes();
                $record->delete();
                $this->record('delete', $record, $before, null, $request);
            });
        } catch (QueryException $failure) {
            $state = (string) ($failure->errorInfo[0] ?? '');
            if (in_array($state, ['23503', '23001'], true)
                || ($state === '23000' && str_contains($failure->getMessage(), 'FOREIGN KEY constraint failed'))) {
                throw new WorkflowConflictException('Scientific records still reference this species. Keep it archived.');
            }
            throw $failure;
        }
    }

    /** Import verified fields only where the catalog has no curated value. */
    public function mergeReference(array $fields, array $aliases, bool $dryRun, Request $request, ?string $previousDescriptionHash = null): array
    {
        return DB::transaction(function () use ($fields, $aliases, $dryRun, $request, $previousDescriptionHash): array {
            $this->lockNames();
            $names = array_map(fn (string $name): string => Str::lower(Str::squish($name)), [$fields['scientific_name'], ...$aliases]);
            $matches = MangroveSpecies::query()->whereIn(DB::raw('LOWER(scientific_name)'), $names)->lockForUpdate()->get();
            if ($matches->count() > 1) {
                throw new WorkflowConflictException('Multiple catalog rows match this accepted name or its aliases.');
            }
            $record = $matches->first() ?? new MangroveSpecies(['scientific_name' => $fields['scientific_name'], 'is_active' => true]);
            $insert = ! $record->exists;
            $before = $insert ? null : $record->getAttributes();
            $placeholder = in_array($record->description, [
                'Auto-registered dynamically from YOLO26 Instance Segmentation model classes.',
                'QA reference mangrove species.',
            ], true);
            $previousReference = $previousDescriptionHash !== null && is_string($record->description)
                && hash('sha256', $record->description) === $previousDescriptionHash;
            foreach (['common_name', 'local_name', 'description', 'typical_growth_rate_cm_per_year'] as $key) {
                $knownPlaceholder = $placeholder && ($key === 'description'
                    || ($key === 'common_name' && $record->common_name === $record->scientific_name));
                if (filled($fields[$key] ?? null) && (blank($record->{$key}) || $knownPlaceholder || ($key === 'description' && $previousReference))) {
                    $record->{$key} = $fields[$key];
                }
            }
            $outcome = $insert ? 'inserted' : ($record->isDirty() ? 'updated' : 'skipped');
            if (! $dryRun && $outcome !== 'skipped') {
                $record->save();
                $this->record('import', $record, $before, $record->getAttributes(), $request);
            }

            return [$record, $outcome];
        });
    }

    private function lockNames(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::selectOne("SELECT pg_advisory_xact_lock(hashtext('mangroscan.species.catalog'))");
        }
    }

    private function mapped(MangroveSpecies $species): bool
    {
        $name = Str::lower($species->scientific_name);

        return $this->isModelLabel($name) || $this->isModelLabel(Str::before($name, ' spp.')) || $this->isModelLabel($species->common_name);
    }

    private function isModelLabel(?string $value): bool
    {
        return in_array(Str::lower($value ?? ''), [...ModelSpeciesLabels::GENERA, ...ModelSpeciesLabels::SPECIES], true);
    }

    private function record(string $action, MangroveSpecies $record, ?array $before, ?array $after, Request $request): void
    {
        /** @var User $actor */
        $actor = $request->user();
        $this->audit->record(
            'species.'.$action, 'mangrove_species', $record->species_id, $actor->user_id,
            $before, $after, $request->ip(), $request->userAgent(), $request->attributes->get('request_id'),
        );
    }
}
