<?php

namespace App\Console\Commands;

use App\Http\Requests\Species\SpeciesPhotoRequest;
use App\Http\Requests\Species\SpeciesWriteRequest;
use App\Models\User;
use App\Services\Auth\EffectiveAccessService;
use App\Services\Species\SpeciesCatalog;
use App\Services\Species\SpeciesPhotos;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ImportSpeciesReference extends Command
{
    protected $signature = 'species:import {--manifest=} {--photo-dir=} {--actor=} {--dry-run}';

    protected $description = 'Import source-verified species records and locally staged reference photographs';

    public function handle(SpeciesCatalog $catalog, SpeciesPhotos $photos, EffectiveAccessService $access): int
    {
        $path = $this->option('manifest') ?: database_path('reference/species-philippines.json');
        $document = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (! is_array($document) || ! is_array($document['species'] ?? null)) {
            $this->error('The research manifest is unreadable.');

            return self::FAILURE;
        }
        $dryRun = (bool) $this->option('dry-run');
        $actorId = $this->option('actor');
        $actor = is_string($actorId) && Str::isUuid($actorId) ? User::query()->find($actorId) : null;
        if (! $dryRun && (! $actor || $actor->status !== 'active'
            || ! in_array('species.manage', $access->rolesAndPermissions($actor)['permissions'], true))) {
            $this->error('Provide --actor with the UUID of an active species manager.');

            return self::FAILURE;
        }
        $request = Request::create('/species/import', 'POST');
        $request->setUserResolver(fn () => $actor);
        $counts = ['inserted' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0, 'photos' => 0, 'photos_retained' => 0, 'photos_failed' => 0];
        $seen = [];
        foreach ($document['species'] as $entry) {
            try {
                $entry = Validator::make($entry, [
                    'scientific_name' => ['required', 'string', 'max:150'],
                    'aliases' => ['sometimes', 'array'],
                    'aliases.*' => ['string', 'max:150'],
                    'taxonomy_url' => ['required', 'url:https', 'max:1600'],
                    'field_source_url' => ['required', 'url:https', 'max:1600'],
                    'regional_source_url' => ['sometimes', 'url:https', 'max:1600'],
                    'description_supersedes_sha256' => ['sometimes', 'regex:/^[a-f0-9]{64}$/D'],
                    'accessed_on' => ['required', 'date_format:Y-m-d'],
                    'fields' => ['sometimes', 'array'],
                    'photos' => ['sometimes', 'array'],
                ])->validate();
                $name = Str::squish($entry['scientific_name']);
                foreach ([$name, ...($entry['aliases'] ?? [])] as $candidate) {
                    $key = Str::lower(Str::squish($candidate));
                    if (isset($seen[$key])) {
                        throw new RuntimeException('The manifest repeats an accepted name or alias.');
                    }
                    $seen[$key] = true;
                }
                $input = (new SpeciesWriteRequest)->rules();
                unset($input['is_active']);
                $fields = Validator::make(['scientific_name' => $name] + ($entry['fields'] ?? []), $input)->validate();
                $fields['description'] = trim(strip_tags($fields['description'] ?? ''))."\n\n## References\n\n"
                    .'- [Taxonomic record]('.$entry['taxonomy_url'].")\n"
                    .'- [Philippine botanical evidence]('.$entry['field_source_url'].")\n";
                if (isset($entry['regional_source_url'])) {
                    $fields['description'] .= '- [Regional botanical evidence]('.$entry['regional_source_url'].")\n";
                }
                [$record, $outcome] = $catalog->mergeReference(
                    $fields, $entry['aliases'] ?? [], $dryRun, $request, $entry['description_supersedes_sha256'] ?? null,
                );
                $counts[$outcome]++;
                $this->line($outcome.' '.$name);
                foreach ($entry['photos'] ?? [] as $photo) {
                    try {
                        $directory = $this->option('photo-dir');
                        $file = $photo['local_file'] ?? '';
                        $checksum = $photo['sha256'] ?? '';
                        if (! is_string($file) || ! preg_match('/^[a-z0-9][a-z0-9._-]*\.(jpg|png|webp)$/iD', $file)
                            || ! is_string($checksum) || ! preg_match('/^[a-f0-9]{64}$/D', $checksum)) {
                            throw new RuntimeException('Invalid photograph file or checksum in the manifest.');
                        }
                        $gallery = $record->species_id ? $photos->gallery($record->species_id) : ['photos' => []];
                        if (in_array($checksum, array_column($gallery['photos'], 'sha256'), true)) {
                            $counts['photos_retained']++;

                            continue;
                        }
                        $local = is_string($directory) ? rtrim($directory, '/\\').DIRECTORY_SEPARATOR.$file : '';
                        if (! is_file($local) || hash_file('sha256', $local) !== $checksum) {
                            throw new RuntimeException('Photograph is missing or its SHA-256 differs from the reviewed file.');
                        }
                        $image = new UploadedFile($local, $file, test: true);
                        $photoRequest = SpeciesPhotoRequest::create('/species/import', 'POST', [], [], ['image' => $image]);
                        $metadata = Validator::make(['image' => $image] + $photo, $photoRequest->rules())->validate();
                        if (! $dryRun) {
                            $photos->mutate($record->species_id, null, 'import', $metadata, $image, $request);
                        }
                        $counts['photos']++;
                    } catch (Throwable $failure) {
                        $this->warn($name.' photograph: '.$failure->getMessage());
                        $counts['photos_failed']++;
                    }
                }
            } catch (Throwable $failure) {
                $this->warn(($entry['scientific_name'] ?? 'Unnamed entry').': '.$failure->getMessage());
                $counts['failed']++;
            }
        }
        $this->info(($dryRun ? 'Dry run: ' : 'Import: ').json_encode($counts, JSON_THROW_ON_ERROR));

        return $counts['failed'] + $counts['photos_failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
