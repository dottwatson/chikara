<?php

namespace App\Acl;

use Chikara\Support\GateAclAdapter;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Application ACL adapter created by chikara:install.
 *
 * Roles and permissions stay on GateAclAdapter. Superadmin currently accepts every user so the
 * panel is usable immediately after install. Restrict superadmin() before production.
 * chikara:doctor reports an adapter whose superadmin() accepts ten random users.
 */
class AclAdapter extends GateAclAdapter
{
    /**
     * Decide whether $user is a panel superadmin.
     *
     * The install stub returns true for every user, including a guest. Access still denies a
     * null user before this method runs. Replace this body with the application's own rule.
     *
     * @param  Authenticatable|null  $user  Guard user, or null when nobody is signed in.
     * @return bool True for every user in the install stub.
     */
    public static function superadmin(?Authenticatable $user): bool
    {
        return true;
    }
}
