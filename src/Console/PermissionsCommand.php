<?php

namespace Chikara\Console;

use Chikara\Entities\EntitiesDescriptor;
use Illuminate\Console\Command;

/**
 * Artisan command chikara:permissions.
 *
 * Prints a table of entity slug and permission name, sorted by slug and then by name. Names come
 * from the entity directory: each entry's operations and soft-delete flag expand through
 * EntityRoutes::permissionNamesFor(). The command does not create permissions and does not know
 * which package stores them.
 */
class PermissionsCommand extends Command
{
    protected $signature = 'chikara:permissions';

    protected $description = 'List the {slug}_entity_{operation} permissions of the entities in the directory';

    /**
     * Print the permission names stored in the entity directory, each next to its entity slug.
     *
     * @param  EntitiesDescriptor  $entities  The directory. Each entry expands to permission names.
     * @return int Command::SUCCESS. The table is written to the command output.
     */
    public function handle(EntitiesDescriptor $entities): int
    {
        $rows = [];

        foreach ($entities->read() as $slug => $entry) {
            foreach (EntityRoutes::permissionNamesFor($slug, $entry['operations'], $entry['soft_deletes']) as $name) {
                $rows[$name] = [$slug, $name];
            }
        }

        $list = array_values($rows);
        usort($list, static function (array $left, array $right): int {
            return [$left[0], $left[1]] <=> [$right[0], $right[1]];
        });

        $this->table(['Entity', 'Permission'], $list);

        return self::SUCCESS;
    }
}
