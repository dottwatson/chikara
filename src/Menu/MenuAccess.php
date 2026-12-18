<?php

namespace Chikara\Menu;

use Chikara\Chikara;
use Chikara\Support\Superadmin;
use Illuminate\Contracts\Auth\Authenticatable;
use Throwable;

/**
 * Role check for one menu entry.
 *
 * allowsScreen() calls canList() or canCreate() on the Screen for the guard user, then anyRole().
 * anyRole() reads the guard user and calls hasRole() when that method exists. An empty list allows
 * the entry. A user who holds a role from config('chikara.superadmin_roles') is allowed before the
 * list is checked. A missing user, or a user without hasRole(), denies it. A throwable whose class is
 * Spatie\Permission\Exceptions\RoleDoesNotExist is ignored. Any other throwable is rethrown. This
 * class does not import a permissions package.
 */
final class MenuAccess
{
    /**
     * Decide whether the guard user may open one Screen route.
     *
     * @param  class-string  $screen  Screen class. The named method receives the guard user, or null when nobody is signed in.
     * @param  string  $ability  "canList" or "canCreate".
     * @param  list<string>  $roles  Roles required in addition to the Screen gate. An empty list adds no role check.
     * @return bool True when the Screen method returns true and anyRole() allows the roles.
     */
    public static function allowsScreen(string $screen, string $ability, array $roles): bool
    {
        $user = auth()->guard(Chikara::guardName())->user();
        $authenticatable = $user instanceof Authenticatable ? $user : null;

        if (! app($screen)->{$ability}($authenticatable)) {
            return false;
        }

        return self::anyRole($roles);
    }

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
