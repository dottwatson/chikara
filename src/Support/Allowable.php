<?php

namespace Chikara\Support;

use Chikara\Chikara;
use Illuminate\Contracts\Auth\Authenticatable;
use InvalidArgumentException;

/**
 * Contextual permission and role check for a class that decides access.
 *
 * Each method returns a boolean. The caller chooses abort, hide, or another response. The engine
 * is Access: a configured superadmin passes allowAny() and allowAll(). An omitted user is the
 * panel guard user. An explicit null user is a guest.
 *
 * allowAny() is OR of the named permissions and roles. allowAll() requires every named permission
 * and every named role. Both lists absent is a denial for those two methods. allowUntil() allows
 * when both lists are absent, otherwise it follows allowAny(). isSuperadmin() asks Access for the
 * resolved user. allowDeclared() runs one of those four checks by name.
 */
trait Allowable
{
    /**
     * Decide whether the user passes one of the named permissions or roles.
     *
     * A string becomes a one-item list. Null or an empty list means that side is absent. Both
     * sides absent is a denial. A non-string item, an empty string, or a string of only spaces
     * throws InvalidArgumentException. Duplicates are kept once.
     *
     * @param  string|array<mixed>|null  $permissions  Permission names, or null.
     * @param  string|array<mixed>|null  $roles  Role names, or null.
     * @param  Authenticatable|false|null  $user  false uses the panel guard user. Null is a guest.
     * @return bool True when the resolved user is a superadmin, holds one named role, or passes one named permission.
     */
    public function allowAny(
        string|array|null $permissions = null,
        string|array|null $roles = null,
        Authenticatable|false|null $user = false,
    ): bool {
        $permissionNames = $this->allowNames($permissions, 'permessi', 'allowAny');
        $roleNames = $this->allowNames($roles, 'ruoli', 'allowAny');

        if ($permissionNames === [] && $roleNames === []) {
            return false;
        }

        $actor = $this->allowUser($user);

        if ($actor === null) {
            return false;
        }

        if (Access::superadmin($actor)) {
            return true;
        }

        if ($roleNames !== [] && Access::anyRole($actor, $roleNames)) {
            return true;
        }

        return $permissionNames !== [] && Access::anyPermission($actor, $permissionNames);
    }

    /**
     * Decide whether the user passes every named permission and every named role.
     *
     * A string becomes a one-item list. Null or an empty list means that side is absent. Both
     * sides absent is a denial. A present side must pass in full. A non-string item, an empty
     * string, or a string of only spaces throws InvalidArgumentException. Duplicates are kept once.
     *
     * @param  string|array<mixed>|null  $permissions  Permission names, or null.
     * @param  string|array<mixed>|null  $roles  Role names, or null.
     * @param  Authenticatable|false|null  $user  false uses the panel guard user. Null is a guest.
     * @return bool True when the resolved user is a superadmin, or holds every named role and passes every named permission.
     */
    public function allowAll(
        string|array|null $permissions = null,
        string|array|null $roles = null,
        Authenticatable|false|null $user = false,
    ): bool {
        $permissionNames = $this->allowNames($permissions, 'permessi', 'allowAll');
        $roleNames = $this->allowNames($roles, 'ruoli', 'allowAll');

        if ($permissionNames === [] && $roleNames === []) {
            return false;
        }

        $actor = $this->allowUser($user);

        if ($actor === null) {
            return false;
        }

        if (Access::superadmin($actor)) {
            return true;
        }

        if ($permissionNames !== [] && ! Access::allPermission($actor, $permissionNames)) {
            return false;
        }

        if ($roleNames !== [] && ! Access::allRole($actor, $roleNames)) {
            return false;
        }

        return true;
    }

    /**
     * Decide whether an optional permission or role list allows the user.
     *
     * Both lists absent is allowed, including for a guest. Otherwise the result is allowAny().
     *
     * @param  string|array<mixed>|null  $permissions  Permission names, or null.
     * @param  string|array<mixed>|null  $roles  Role names, or null.
     * @param  Authenticatable|false|null  $user  false uses the panel guard user. Null is a guest.
     * @return bool True when both lists are absent, or allowAny() accepts the names.
     */
    public function allowUntil(
        string|array|null $permissions = null,
        string|array|null $roles = null,
        Authenticatable|false|null $user = false,
    ): bool {
        $permissionNames = $this->allowNames($permissions, 'permessi', 'allowUntil');
        $roleNames = $this->allowNames($roles, 'ruoli', 'allowUntil');

        if ($permissionNames === [] && $roleNames === []) {
            return true;
        }

        return $this->allowAny($permissionNames, $roleNames, $user);
    }

    /**
     * Decide whether the user holds a configured superadmin role.
     *
     * @param  Authenticatable|false|null  $user  false uses the panel guard user. Null is a guest.
     * @return bool True when Access::superadmin() accepts the resolved user.
     */
    public function isSuperadmin(Authenticatable|false|null $user = false): bool
    {
        return Access::superadmin($this->allowUser($user));
    }

    /**
     * Run the Allowable check named by an embed declaration.
     *
     * @param  string  $method  allowAny, allowAll, allowUntil, or isSuperadmin.
     * @param  string|array<mixed>|null  $permissions  Permission names, or null.
     * @param  string|array<mixed>|null  $roles  Role names, or null.
     * @param  Authenticatable|false|null  $user  false uses the panel guard user. Null is a guest.
     * @return bool The result of the named check. An unknown method throws InvalidArgumentException.
     */
    public function allowDeclared(
        string $method,
        string|array|null $permissions = null,
        string|array|null $roles = null,
        Authenticatable|false|null $user = false,
    ): bool {
        return match ($method) {
            'allowAny' => $this->allowAny($permissions, $roles, $user),
            'allowAll' => $this->allowAll($permissions, $roles, $user),
            'allowUntil' => $this->allowUntil($permissions, $roles, $user),
            'isSuperadmin' => $this->isSuperadmin($user),
            default => throw new InvalidArgumentException('allowDeclared() ha un metodo non valido.'),
        };
    }

    /**
     * Resolve the user for an Allowable check.
     *
     * @param  Authenticatable|false|null  $user  false uses the panel guard user. Null stays a guest.
     * @return Authenticatable|null The actor, or null when nobody is signed in.
     */
    private function allowUser(Authenticatable|false|null $user): ?Authenticatable
    {
        if ($user !== false) {
            return $user;
        }

        $guardUser = auth()->guard(Chikara::guardName())->user();

        return $guardUser instanceof Authenticatable ? $guardUser : null;
    }

    /**
     * Normalize one side of an Allowable check.
     *
     * @param  string|array<mixed>|null  $value  A name, a list of names, or null.
     * @param  string  $label  Word used in the exception when an item is not a usable name.
     * @param  string  $method  Method name used in the exception.
     * @return list<string> Unique names in first-seen order. Empty when the side is absent.
     */
    private function allowNames(string|array|null $value, string $label, string $method): array
    {
        if ($value === null) {
            return [];
        }

        $items = is_string($value) ? [$value] : $value;

        if ($items === []) {
            return [];
        }

        $names = [];

        foreach ($items as $item) {
            if (! is_string($item) || trim($item) === '') {
                throw new InvalidArgumentException($method.'() ha '.$label.' non validi.');
            }

            $name = trim($item);

            if (! in_array($name, $names, true)) {
                $names[] = $name;
            }
        }

        return $names;
    }
}
