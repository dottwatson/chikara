<?php

namespace Chikara\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Default ACL adapter.
 *
 * Permissions go through Laravel Gate. Roles call hasRole() when that method exists on the
 * user. Superadmin is false: the application adapter decides the panel bypass. A missing user,
 * a missing hasRole() method, an empty name, or a failed lookup is a denial. Role and
 * permission checks return false and do not throw.
 */
class GateAclAdapter extends AclAdapter
{
    /**
     * Decide whether $user holds $role by calling hasRole() when the method exists.
     *
     * A throwable from hasRole() is a denial.
     *
     * @param  string  $role  Role name. An empty name is a denial.
     * @param  Authenticatable|null  $user  Guard user, or null when nobody is signed in.
     * @return bool True when hasRole() accepts $role.
     */
    public static function role(string $role, ?Authenticatable $user): bool
    {
        if ($user === null || $role === '' || ! method_exists($user, 'hasRole')) {
            return false;
        }

        try {
            return (bool) $user->hasRole($role);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Decide whether Gate accepts $permission for $user.
     *
     * A throwable from Gate is a denial.
     *
     * @param  string  $permission  Ability name. An empty name is a denial.
     * @param  Authenticatable|null  $user  Guard user, or null when nobody is signed in.
     * @return bool True when Gate::forUser($user)->check($permission) allows the ability.
     */
    public static function permission(string $permission, ?Authenticatable $user): bool
    {
        if ($user === null || $permission === '') {
            return false;
        }

        try {
            return Gate::forUser($user)->check($permission);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Deny the panel superadmin bypass.
     *
     * The application adapter overrides this method. GateAclAdapter does not read a role list.
     *
     * @param  Authenticatable|null  $user  Guard user, or null when nobody is signed in.
     * @return bool Always false.
     */
    public static function superadmin(?Authenticatable $user): bool
    {
        return false;
    }
}
