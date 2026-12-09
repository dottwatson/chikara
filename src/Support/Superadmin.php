<?php

namespace Chikara\Support;

use Throwable;

/**
 * Roles that pass every check inside the panel.
 *
 * allows() reads config('chikara.superadmin_roles') and calls hasRole() when that method exists.
 * An empty list, a missing user, or a user without hasRole() does not pass. A throwable whose
 * class is Spatie\Permission\Exceptions\RoleDoesNotExist is ignored. Any other throwable is
 * rethrown. This class does not import a permissions package and does not create the role.
 */
final class Superadmin
{
    /**
     * Decide whether the user holds one configured role.
     *
     * @param  mixed  $user  Guard user, or null when nobody is signed in.
     * @return bool True when hasRole() accepts one name from superadmin_roles.
     */
    public static function allows(mixed $user): bool
    {
        if (! is_object($user) || ! method_exists($user, 'hasRole')) {
            return false;
        }

        foreach (self::roles() as $role) {
            try {
                if ($user->hasRole($role)) {
                    return true;
                }
            } catch (Throwable $e) {
                if ($e::class !== 'Spatie\\Permission\\Exceptions\\RoleDoesNotExist') {
                    throw $e;
                }
            }
        }

        return false;
    }

    /**
     * Read the configured role names.
     *
     * @return list<string> Non-empty strings from superadmin_roles. Any other config shape yields an empty list.
     */
    private static function roles(): array
    {
        $roles = config('chikara.superadmin_roles');

        if (! is_array($roles)) {
            return [];
        }

        $names = [];

        foreach ($roles as $role) {
            if (is_string($role) && $role !== '') {
                $names[] = $role;
            }
        }

        return $names;
    }
}
