<?php

namespace Chikara\Support;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Answer whether a user holds one role.
 *
 * Roles are not Laravel Gate abilities. The service provider binds HasRoleChecker. Replace it by
 * rebinding this interface. A missing user, a missing answer, or an unknown role is a denial.
 */
interface RoleChecker
{
    /**
     * Decide whether $user holds $role.
     *
     * @param  Authenticatable|null  $user  Guard user, or null when nobody is signed in.
     * @param  string  $role  Role name. An empty name is a denial.
     * @return bool True only when the checker can confirm that $user holds $role.
     */
    public function hasRole(?Authenticatable $user, string $role): bool;
}
