<?php

namespace Chikara\Menu;

use Chikara\Chikara;
use Chikara\Support\Superadmin;
use Throwable;

/**
 * Role check for one menu entry.
 *
 * anyRole() reads the guard user and calls hasRole() when that method exists. An empty list allows
 * the entry. A user who holds a role from config('chikara.superadmin_roles') is allowed before the
 * list is checked. A missing user, or a user without hasRole(), denies it. A throwable whose class is
 * Spatie\Permission\Exceptions\RoleDoesNotExist is ignored. Any other throwable is rethrown. This
 * class does not import a permissions package.
 */
final class MenuAccess
{
    /**
     * Decide whether the guard user has one of the roles.
     *
     * @param  list<string>  $roles  Role names. An empty list allows the entry without reading the user.
     * @return bool True when the list is empty, the user holds a superadmin role, or hasRole() accepts one name.
     */
    public static function anyRole(array $roles): bool
    {
        if ($roles === []) {
            return true;
        }

        $user = auth()->guard(Chikara::guardName())->user();

        if ($user === null || ! method_exists($user, 'hasRole')) {
            return false;
        }

        if (Superadmin::allows($user)) {
            return true;
        }

        foreach ($roles as $role) {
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
}
