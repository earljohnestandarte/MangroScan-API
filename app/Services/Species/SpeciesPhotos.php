<?php

namespace App\Services\Species;

use App\Exceptions\WorkflowConflictException;
use App\Models\MangroveSpecies;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class SpeciesPhotos
{
    private const FORMATS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function gallery(string $species): array
    {
        return $this->read($this->folder($species));
    }

    public function present(string $species, array $photo): array
    {
        return array_diff_key($photo, ['filename' => true]) + [
            'file_path' => '/species/'.$species.'/photos/'.$photo['photo_id'].'/file',
        ];
    }

    public function file(string $species, string $id): array
    {
        $gallery = $this->gallery($species);
        $photo = $gallery['photos'][$id] ?? null;
        abort_unless(is_array($photo) && preg_match('/^[a-f0-9-]{36}\.(jpg|png|webp)$/D', $photo['filename']), 404);
        $path = $this->folder($species).DIRECTORY_SEPARATOR.$photo['filename'];
        abort_unless(is_file($path), 404);

        return [$path, $photo['mime_type']];
    }

    public function mutate(string $species, ?string $id, string $action, array $details, ?UploadedFile $image, Request $request): ?array
    {
        $folder = $this->folder($species);
        if (! is_dir($folder) && ! @mkdir($folder, 0750, true) && ! is_dir($folder)) {
            throw new RuntimeException('Species photo storage is unavailable.');
        }
        $lock = fopen($folder.DIRECTORY_SEPARATOR.'.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Species photo storage is unavailable.');
        }
        $newFile = null;
        $previous = null;
        $manifestWritten = false;
        try {
            if (! flock($lock, LOCK_EX)) {
                throw new RuntimeException('Could not obtain the species photo lock.');
            }
            $result = DB::transaction(function () use ($species, $id, $action, $details, $image, $request, $folder, &$newFile, &$previous, &$manifestWritten): ?array {
                $record = MangroveSpecies::query()->lockForUpdate()->findOrFail($species);
                $previous = $this->read($folder);
                $manifest = $previous;
                if ($action === 'import' && $image !== null) {
                    $checksum = hash_file('sha256', $image->getPathname());
                    foreach ($manifest['photos'] as $stored) {
                        if ($stored['sha256'] === $checksum) {
                            return $stored;
                        }
                    }
                }
                $photoId = $id ?? (string) Str::uuid();
                $existing = $previous['photos'][$photoId] ?? null;
                abort_if($id !== null && $existing === null, 404);
                $photo = $existing;
                if ($action === 'delete') {
                    unset($manifest['photos'][$photoId]);
                    if ($manifest['cover_photo_id'] === $photoId) {
                        $manifest['cover_photo_id'] = array_key_first($manifest['photos']);
                    }
                    $photo = null;
                } else {
                    $makeCover = (bool) ($details['is_cover'] ?? false);
                    unset($details['is_cover'], $details['image']);
                    $photo = array_replace($existing ?? ['photo_id' => $photoId], $details);
                    if ($image !== null) {
                        $mime = $image->getMimeType();
                        $type = self::FORMATS[$mime] ?? null;
                        $size = @getimagesize($image->getPathname());
                        if ($type === null || $size === false || ($size['mime'] ?? '') !== $mime) {
                            throw ValidationException::withMessages(['image' => ['Select a valid JPEG, PNG or WebP photograph.']]);
                        }
                        $filename = Str::uuid().'.'.$type;
                        $newFile = $folder.DIRECTORY_SEPARATOR.$filename;
                        if (! copy($image->getPathname(), $newFile)) {
                            throw new RuntimeException('Could not save the photograph.');
                        }
                        $photo = array_replace($photo, [
                            'filename' => $filename, 'mime_type' => $mime, 'width' => $size[0], 'height' => $size[1],
                            'sha256' => hash_file('sha256', $newFile), 'recorded_at' => now('UTC')->toIso8601String(),
                        ]);
                    }
                    $manifest['photos'][$photoId] = $photo;
                    if ($manifest['cover_photo_id'] === null || $makeCover) {
                        $manifest['cover_photo_id'] = $photoId;
                    }
                }
                if (count($manifest['photos']) > 40) {
                    throw new WorkflowConflictException('Remove a photograph before adding another.');
                }
                $manifest['species_id'] = $species;
                $manifest['scientific_name'] = $record->scientific_name;
                $this->audit->record('species.photo.'.$action, 'mangrove_species', $species, $request->user()->user_id,
                    $existing, $photo, $request->ip(), $request->userAgent(), $request->attributes->get('request_id'));
                $this->write($folder, $manifest);
                $manifestWritten = true;

                return $photo;
            });

            try {
                $oldFile = $previous['photos'][$id]['filename'] ?? null;
                if (is_string($oldFile) && preg_match('/^[a-f0-9-]{36}\.(jpg|png|webp)$/D', $oldFile)
                    && ($result['filename'] ?? null) !== $oldFile) {
                    $retired = $folder.DIRECTORY_SEPARATOR.$oldFile;
                    if (is_file($retired)) {
                        @touch($retired);
                    }
                }
                $this->pruneSuperseded($folder, false);
            } catch (Throwable $cleanupFailure) {
                report($cleanupFailure);
            }

            return $result;
        } catch (Throwable $failure) {
            if ($manifestWritten) {
                $this->write($folder, $previous);
            }
            if ($newFile !== null && is_file($newFile)) {
                @unlink($newFile);
            }
            throw $failure;
        } finally {
            fclose($lock);
        }
    }

    private function folder(string $species): string
    {
        abort_unless(Str::isUuid($species), 404);

        return Storage::disk('local')->path('species-reference/'.Str::lower($species));
    }

    private function read(string $folder): array
    {
        $path = $folder.DIRECTORY_SEPARATOR.'manifest.json';
        if (! is_file($path)) {
            return ['cover_photo_id' => null, 'photos' => []];
        }
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('Could not read the photograph manifest.');
        }

        return json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
    }

    private function write(string $folder, array $manifest): void
    {
        $path = $folder.DIRECTORY_SEPARATOR.'manifest.json';
        $temp = $path.'.'.Str::uuid().'.tmp';
        try {
            $data = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if (file_put_contents($temp, $data) !== strlen($data) || ! rename($temp, $path)) {
                throw new RuntimeException('Could not save the photograph manifest.');
            }
        } finally {
            if (is_file($temp)) {
                @unlink($temp);
            }
        }
    }

    public function prune(bool $dryRun): int
    {
        $root = Storage::disk('local')->path('species-reference');
        if (! is_dir($root)) {
            return 0;
        }
        $count = 0;
        foreach (new \FilesystemIterator($root, \FilesystemIterator::SKIP_DOTS) as $directory) {
            if (! $directory->isDir() || $directory->isLink() || ! Str::isUuid($directory->getFilename())) {
                continue;
            }
            $lock = fopen($directory->getPathname().DIRECTORY_SEPARATOR.'.lock', 'c');
            if ($lock === false) {
                continue;
            }
            try {
                if (flock($lock, LOCK_EX | LOCK_NB)) {
                    $count += $this->pruneSuperseded($directory->getPathname(), $dryRun);
                }
            } finally {
                fclose($lock);
            }
        }

        return $count;
    }

    private function pruneSuperseded(string $folder, bool $dryRun): int
    {
        // Leave a grace interval for readers holding the previous manifest.
        $files = array_column($this->read($folder)['photos'], 'filename');
        $count = 0;
        foreach (new \FilesystemIterator($folder, \FilesystemIterator::SKIP_DOTS) as $entry) {
            if ($entry->isFile() && ! $entry->isLink()
                && preg_match('/^(?:[a-f0-9-]{36}\.(?:jpg|png|webp)|manifest\.json\.[a-f0-9-]{36}\.tmp)$/D', $entry->getFilename())
                && ! in_array($entry->getFilename(), $files, true) && $entry->getMTime() < time() - 3600) {
                if ($dryRun || @unlink($entry->getPathname())) {
                    $count++;
                }
            }
        }

        return $count;
    }
}
