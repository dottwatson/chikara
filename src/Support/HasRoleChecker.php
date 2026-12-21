<?php

namespace Chikara\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Throwable;

/**
 * Default RoleChecker.
 *
 * It calls hasRole() when that method exists on the user. A missing user, a missing method, an
 * empty role, or a missing-role failure is a denial. Any other throwable is rethrown. This class
 * does not import a permissions package.
 */
final class HasRoleChecker implements RoleChecker
{
    /**
     * Decide whether $user holds $role by calling hasRole() when the method exists.
     *
     * @param  Authenticatable|null  $user  Guard user, or null when nobody is signed in.
     * @param  string  $role  Role name. An empty name is a denial.
     * @return bool True when hasRole() accepts $role.
     */
    public function hasRole(?Authenticatable $user, string $role): bool
    {
        if ($user === null || $role === '' || ! method_exists($user, 'hasRole')) {
            return false;
        }

        try {
            return (bool) $user->hasRole($role);
        } catch (Throwable $exception) {
            if ($this->missingRole($exception)) {
                return false;
            }

            throw $exception;
        }
    }

    /**
     * Report whether a throwable means the role name is unknown.
     *
     * The short class name RoleDoesNotExist is treated as a missing role. The permissions package
     * is not imported, and the fully qualified class is not compared.
     *
     * @param  Throwable  $exception  Failure thrown by hasRole().
     * @return bool True when the failure is a missing-role style answer.
     */
    private function missingRole(Throwable $exception): bool
    {
        $name = $exception::class;
        $slash = strrpos($name, '\\');
        $short = $slash === false ? $name : substr($name, $slash + 1);

        return $short === 'RoleDoesNotExist';
    }
}
