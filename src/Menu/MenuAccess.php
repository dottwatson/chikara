<?php

namespace Chikara\Menu;

use Chikara\Chikara;
use Chikara\Support\Allowable;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Role check for one menu entry.
 *
 * allowsScreen() calls canList() or canCreate() on the Screen for the guard user, then anyRole().
 * anyRole() asks allowAny() for the guard user. An empty list allows the entry. A missing user denies
 * a non-empty list. allowAny() grants a superadmin and asks Access for each name.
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
     * @return bool True when the list is empty, or allowAny() accepts one name for the guard user.
     */
    public static function anyRole(array $roles): bool
    {
        if ($roles === []) {
            return true;
        }

        return self::checker()->allowAny(roles: $roles);
    }

    /**
     * Hold one Allowable instance for the static role check.
     *
     * @return object An object that uses Allowable.
     */
    private static function checker(): object
    {
        static $checker = null;

        if ($checker === null) {
            $checker = new class
            {
                use Allowable;
            };
        }

        return $checker;
    }
}
