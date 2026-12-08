<?php

namespace Chikara\Console;

use Chikara\Http\Entities\Screens;
use Illuminate\Console\Command;

/**
 * Artisan command chikara:screens:clear.
 *
 * Deletes the stored Screen map at Screens::cachePath() when that file exists, then forgets the
 * in-memory map. Discovery goes back to reading the Screen classes.
 */
class ScreensClearCommand extends Command
{
    protected $signature = 'chikara:screens:clear';

    protected $description = 'Cancella la mappa memorizzata delle Screen';

    /**
     * Delete the Screen cache file and flush the in-memory map.
     *
     * @return int Command::SUCCESS.
     */
    public function handle(): int
    {
        $screens = $this->laravel->make(Screens::class);
        $path = $screens->cachePath();

        if (is_file($path)) {
            unlink($path);
        }

        $screens->flush();
        $this->components->info('Cache delle Screen cancellata.');

        return self::SUCCESS;
    }
}
