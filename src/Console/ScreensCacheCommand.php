<?php

namespace Chikara\Console;

use Chikara\Http\Entities\Screens;
use Illuminate\Console\Command;

/**
 * Artisan command chikara:screens:cache.
 *
 * Rebuilds bootstrap/cache/chikara-screens.php from a fresh discovery. An existing cache file is
 * deleted first so discover() does not read it back. The in-memory map is flushed before and after
 * the write.
 */
class ScreensCacheCommand extends Command
{
    protected $signature = 'chikara:screens:cache';

    protected $description = 'Memorizza la mappa delle Screen';

    /**
     * Rewrite the Screen cache from a fresh discovery.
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
        $map = $screens->discover();
        file_put_contents($path, '<?php return '.var_export($map, true).";\n");
        $screens->flush();

        $this->components->info('Screen memorizzate.');

        return self::SUCCESS;
    }
}
