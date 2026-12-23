<?php

namespace Chikara\Support;

use Chikara\Chikara;
use Illuminate\Contracts\Auth\Authenticatable;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * Convenience ACL adapter for spatie/laravel-permission.
 *
 * Select it with config('chikara.acl'). The package is optional: Chikara does not require it.
 * Permissions call hasPermissionTo(), roles call hasRole(), and both pass the panel guard when
 * one is configured. Superadmin is false: the application adapter decides the panel bypass.
 * A missing user, a user without the Spatie methods, an empty name, a missing grant, or a
 * failed lookup is a denial. Role and permission checks return false and do not throw.
 * Using this adapter without Spatie installed throws, so a wrong class name cannot silently
 * deny every check.
 */
class SpatieAclAdapter extends AclAdapter
{
    /**
     * Decide whether $user holds $role through Spatie.
     *
     * A throwable from hasRole() is a denial.
     *
     * @param  string  $role  Role name. An empty name is a denial.
     * @param  Authenticatable|null  $user  Guard user, or null when nobody is signed in.
     * @return bool True when hasRole() accepts $role for the panel guard.
     */
    public static function role(string $role, ?Authenticatable $user): bool
    {
        self::ensureInstalled();

        if ($user === null || $role === '' || ! method_exists($user, 'hasRole')) {
            return false;
        }

        try {
            return (bool) $user->hasRole($role, Chikara::guardName());
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Decide whether $user holds $permission through Spatie.
     *
     * A throwable from hasPermissionTo() is a denial.
     *
     * @param  string  $permission  Permission name. An empty name is a denial.
     * @param  Authenticatable|null  $user  Guard user, or null when nobody is signed in.
     * @return bool True when hasPermissionTo() accepts $permission for the panel guard.
     */
    public static function permission(string $permission, ?Authenticatable $user): bool
    {
        self::ensureInstalled();

        if ($user === null || $permission === '' || ! method_exists($user, 'hasPermissionTo')) {
            return false;
        }

        try {
            return (bool) $user->hasPermissionTo($permission, Chikara::guardName());
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Deny the panel superadmin bypass.
     *
     * The application adapter overrides this method. SpatieAclAdapter does not read a role list.
     *
     * @param  Authenticatable|null  $user  Guard user, or null when nobody is signed in.
     * @return bool Always false.
     */
    public static function superadmin(?Authenticatable $user): bool
    {
        self::ensureInstalled();

        return false;
    }

    /**
     * Fail when the Spatie permission package is not installed.
     *
     * @throws RuntimeException When Spatie\Permission\PermissionRegistrar is absent.
     */
    private static function ensureInstalled(): void
    {
        if (! class_exists(PermissionRegistrar::class)) {
            throw new RuntimeException('chikara.acl SpatieAclAdapter requires spatie/laravel-permission.');
        }
    }
}
