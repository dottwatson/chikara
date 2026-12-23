<?php

namespace Chikara\Support;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Bridge from the panel ACL checks to the authorization system of the application.
 *
 * Access asks one adapter for a single role, a single permission, or the superadmin answer.
 * List checks such as any, all, and until stay in Access and Allowable. The adapter answers
 * only the dry question for the given user. It does not apply the panel superadmin bypass:
 * Access does that after superadmin() returns. A custom adapter extends this class and is
 * selected with config('chikara.acl'). Superadmin is whatever the adapter returns. Built-in
 * adapters deny superadmin. The application adapter decides who passes. A missing role or
 * permission is a denial: role() and permission() return false and do not throw.
 */
abstract class AclAdapter
{
    /**
     * Decide whether $user holds one role.
     *
     * A missing or unknown role is a denial. This method returns false and does not throw.
     *
     * @param  string  $role  Role name. An empty name is a denial.
     * @param  Authenticatable|null  $user  Guard user, or null when nobody is signed in.
     * @return bool True only when the adapter can confirm that $user holds $role.
     */
    abstract public static function role(string $role, ?Authenticatable $user): bool;

    /**
     * Decide whether $user passes one permission.
     *
     * A missing or unknown permission is a denial. This method returns false and does not throw.
     *
     * @param  string  $permission  Permission or ability name. An empty name is a denial.
     * @param  Authenticatable|null  $user  Guard user, or null when nobody is signed in.
     * @return bool True only when the adapter can confirm that $user passes $permission.
     */
    abstract public static function permission(string $permission, ?Authenticatable $user): bool;

    /**
     * Decide whether $user is a panel superadmin.
     *
     * A true answer lets Access grant later role and permission checks in the panel. It does
     * not skip the optional panel entry gate, and it does not skip a screen can*() override
     * that returns false.
     *
     * @param  Authenticatable|null  $user  Guard user, or null when nobody is signed in.
     * @return bool True when $user is a panel superadmin.
     */
    abstract public static function superadmin(?Authenticatable $user): bool;
}
