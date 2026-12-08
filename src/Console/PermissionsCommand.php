<?php

namespace Chikara\Console;

use Chikara\Http\Entities\Screens;
use Illuminate\Console\Command;

/**
 * Artisan command chikara:permissions.
 *
 * Prints one permission name per line, sorted. Names come from EntityRoutes::permissionNames() for
 * each discovered Screen, so only operations that have a route are listed. The command does not
 * create permissions and does not know which package stores them.
 */
class PermissionsCommand extends Command
{
    protected $signature = 'chikara:permissions';

    protected $description = 'Elenca i permessi {slug}_entity_{operazione} delle Screen, solo per le operazioni che hanno una rotta';

    /**
     * Print the permission names of every discovered Screen.
     *
     * @param  Screens  $screens  The Screen map. Each slug is passed to EntityRoutes::permissionNames().
     * @return int Command::SUCCESS. The names are written to the command output.
     */
    public function handle(Screens $screens): int
    {
        $names = [];

        foreach ($screens->map() as $screen) {
            foreach (EntityRoutes::permissionNames($screen::slug()) as $name) {
                $names[$name] = true;
            }
        }

        $list = array_keys($names);
        sort($list, SORT_STRING);

        foreach ($list as $name) {
            $this->line($name);
        }

        return self::SUCCESS;
    }
}
