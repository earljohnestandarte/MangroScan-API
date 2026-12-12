<?php

namespace App\Console\Commands;

use App\Services\Species\SpeciesPhotos;
use Illuminate\Console\Command;

class PruneSpeciesPhotos extends Command
{
    protected $signature = 'species:photos:prune {--dry-run}';

    protected $description = 'Remove superseded or abandoned species photo files after the read grace interval';

    public function handle(SpeciesPhotos $photos): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $count = $photos->prune($dryRun);
        $this->info(($dryRun ? 'Eligible files: ' : 'Removed files: ').$count);

        return self::SUCCESS;
    }
}
