<?php

namespace Chikara\Console;

use Chikara\Entities\EntitiesDescriptor;
use Illuminate\Console\Command;

/**
 * Artisan command chikara:permissions.
 *
 * Prints one permission name per line, sorted. Names come from the entity directory: each entry's
 * operations and soft-delete flag expand through EntityRoutes::permissionNamesFor(). The command
 * does not create permissions and does not know which package stores them.
 */
class PermissionsCommand extends Command
{
    protected $signature = 'chikara:permissions';

    protected $description = 'List the {slug}_entity_{operation} permissions of the entities in the directory';

    /**
     * Print the permission names stored in the entity directory.
     *
     * @param  EntitiesDescriptor  $entities  The directory. Each entry expands to permission names.
     * @return int Command::SUCCESS. The names are written to the command output.
     */
    public function handle(EntitiesDescriptor $entities): int
    {
        $names = [];

        foreach ($entities->read() as $slug => $entry) {
            foreach (EntityRoutes::permissionNamesFor($slug, $entry['operations'], $entry['soft_deletes']) as $name) {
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
