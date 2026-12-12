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

    /** The shipped YOLO26 foreground labels include both genus and species names. */
    private const MODEL_LABELS = ['avicennia', 'bruguiera', 'ceriops', 'nypa fruticans', 'rhizophora', 'sonneratia'];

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
            if ($state === '23503' || ($state === '23000' && str_contains($failure->getMessage(), 'FOREIGN KEY constraint failed'))) {
                throw new WorkflowConflictException('Scientific records still reference this species. Keep it archived.');
            }
            throw $failure;
        }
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
        // Still-image inference also uses the genus as a scientific-name prefix.
        return $this->isModelLabel(Str::before($name, ' ')) || $this->isModelLabel($name) || $this->isModelLabel($species->common_name);
    }

    private function isModelLabel(?string $value): bool
    {
        return in_array(Str::lower($value ?? ''), self::MODEL_LABELS, true);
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
