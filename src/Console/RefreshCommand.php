<?php

namespace Chikara\Console;

use Chikara\Entities\EntitiesDescriptor;
use Chikara\Http\Entities\Screens;
use Illuminate\Console\Command;

/**
 * Artisan command chikara:refresh.
 *
 * Rebuilds bootstrap/chikara-entities.php from the Screen classes discover() finds and from the
 * operation classes next to each Screen. The route file is not read. The result is saved through
 * EntitiesDescriptor. The command is not part of optimize.
 */
class RefreshCommand extends Command
{
    protected $signature = 'chikara:refresh';

    protected $description = 'Rebuild the entity directory from the Screen classes';

    /**
     * Replace the entity directory with one entry per discovered Screen.
     *
     * @param  Screens  $screens  Scanner used by discover(). The directory itself is not read here.
     * @param  EntitiesDescriptor  $entities  The only writer of the directory file.
     * @return int Command::SUCCESS.
     */
    public function handle(Screens $screens, EntitiesDescriptor $entities): int
    {
        $entries = [];

        foreach ($screens->discover() as $slug => $class) {
            $discovered = EntityRoutes::discovered($class);

            $entries[$slug] = [
                'screen' => $class,
                'model' => $class::model(),
                'definition' => $class::definition(),
                'listing' => $class::listing(),
                'operations' => $discovered['operations'],
                'soft_deletes' => $discovered['soft_deletes'],
            ];
        }

        $entities->write($entries);
        $this->components->info('Entity directory rebuilt.');

        return self::SUCCESS;
    }
}
