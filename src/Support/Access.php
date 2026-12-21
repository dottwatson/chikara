<?php

namespace Chikara\Support;

use Chikara\Chikara;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;

/**
 * Single permission, role, and superadmin check inside the panel.
 *
 * Permission aliases stay Laravel Gate abilities. define() registers them with Gate::define().
 * permission() grants a configured superadmin role, otherwise it asks Gate::forUser()->check().
 * Roles are not Gate abilities: role() grants a superadmin, otherwise it asks RoleChecker.
 * Superadmin is a panel rule from config('chikara.superadmin_roles'), not a Gate::before hook.
 * A null user is a denial. This class does not extend Gate and does not import a permissions package.
 */
final class Access
{
    /**
     * Register a Gate ability.
     *
     * @param  string  $ability  Ability name.
     * @param  callable|array{0: class-string|object, 1: string}  $callback  Gate callback or class pair.
     */
    public static function define(string $ability, callable|array $callback): void
    {
        Gate::define($ability, $callback);
    }

    /**
     * Decide whether $user passes a named permission.
     *
     * @param  Authenticatable|null  $user  Guard user, or null when nobody is signed in.
     * @param  string  $ability  Ability name. An empty name is a denial.
     * @return bool True when $user is a superadmin, or Gate accepts the ability for $user.
     */
    public static function permission(?Authenticatable $user, string $ability): bool
    {
        if ($user === null || $ability === '') {
            return false;
        }

        if (self::superadmin($user)) {
            return true;
        }

        return Gate::forUser($user)->check($ability);
    }

    /**
     * Decide whether $user holds a named role.
     *
     * @param  Authenticatable|null  $user  Guard user, or null when nobody is signed in.
     * @param  string  $role  Role name. An empty name is a denial.
     * @return bool True when $user is a superadmin, or RoleChecker accepts the role.
     */
    public static function role(?Authenticatable $user, string $role): bool
    {
        if ($user === null || $role === '') {
            return false;
        }

        if (self::superadmin($user)) {
            return true;
        }

        return self::checker()->hasRole($user, $role);
    }

    /**
     * Decide whether $user holds one configured superadmin role.
     *
     * @param  Authenticatable|null  $user  Guard user, or null when nobody is signed in.
     * @return bool True when RoleChecker accepts one name from superadmin_roles.
     */
    public static function superadmin(?Authenticatable $user): bool
    {
        if ($user === null) {
            return false;
        }

        foreach (self::superadminRoles() as $role) {
            if (self::checker()->hasRole($user, $role)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Decide whether $user passes one of the named permissions.
     *
     * @param  Authenticatable|null  $user  Guard user, or null when nobody is signed in.
     * @param  list<string>  $abilities  Ability names. An empty list is a denial.
     * @return bool True when permission() accepts one name.
     */
    public static function anyPermission(?Authenticatable $user, array $abilities): bool
    {
        foreach ($abilities as $ability) {
            if (is_string($ability) && self::permission($user, $ability)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Decide whether $user holds one of the named roles.
     *
     * @param  Authenticatable|null  $user  Guard user, or null when nobody is signed in.
     * @param  list<string>  $roles  Role names. An empty list is a denial.
     * @return bool True when role() accepts one name.
     */
    public static function anyRole(?Authenticatable $user, array $roles): bool
    {
        foreach ($roles as $role) {
            if (is_string($role) && self::role($user, $role)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Decide whether $user passes every named permission.
     *
     * @param  Authenticatable|null  $user  Guard user, or null when nobody is signed in.
     * @param  list<string>  $abilities  Ability names. An empty list is a denial.
     * @return bool True when permission() accepts every name.
     */
    public static function allPermission(?Authenticatable $user, array $abilities): bool
    {
        if ($abilities === []) {
            return false;
        }

        foreach ($abilities as $ability) {
            if (! is_string($ability) || ! self::permission($user, $ability)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Decide whether $user holds every named role.
     *
     * @param  Authenticatable|null  $user  Guard user, or null when nobody is signed in.
     * @param  list<string>  $roles  Role names. An empty list is a denial.
     * @return bool True when role() accepts every name.
     */
    public static function allRole(?Authenticatable $user, array $roles): bool
    {
        if ($roles === []) {
            return false;
        }

        foreach ($roles as $role) {
            if (! is_string($role) || ! self::role($user, $role)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Decide whether the current guard user passes a named ability.
     *
     * A null or empty ability is allowed. A named ability with no signed-in user is denied.
     *
     * @param  string|null  $ability  Ability name. Null or "" is allowed without asking the user.
     * @return bool True when there is no ability, or permission() accepts it for the guard user.
     */
    public static function allowsPermission(?string $ability): bool
    {
        if ($ability === null || $ability === '') {
            return true;
        }

        $user = auth()->guard(Chikara::guardName())->user();

        return self::permission($user instanceof Authenticatable ? $user : null, $ability);
    }

    /**
     * Resolve the bound RoleChecker.
     *
     * @return RoleChecker The container RoleChecker.
     */
    private static function checker(): RoleChecker
    {
        return app(RoleChecker::class);
    }

    /**
     * Read the configured superadmin role names.
     *
     * @return list<string> Non-empty strings from superadmin_roles. Any other config shape yields an empty list.
     */
    private static function superadminRoles(): array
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
