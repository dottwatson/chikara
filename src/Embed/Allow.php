<?php

namespace Chikara\Embed;

use Chikara\Chikara;
use Chikara\Entities\AbilityChecker;
use Chikara\Support\Superadmin;
use InvalidArgumentException;
use Throwable;

/**
 * Extra permissions and roles an embed may accept in addition to the Screen gate.
 *
 * declare() normalizes the lists passed to allow(). passes() answers for the current guard user:
 * a missing user is a denial, a superadmin role passes, then one declared role accepted by
 * hasRole(), then one declared permission accepted by AbilityChecker. Permissions and roles
 * together are OR. Names are not checked against the permission store at declaration.
 */
final class Allow
{
    /**
     * Store the normalized permission and role lists.
     *
     * @param  list<string>  $permissions  Permission names, unique, in declaration order.
     * @param  list<string>  $roles  Role names, unique, in declaration order.
     */
    public function __construct(
        public array $permissions,
        public array $roles,
    ) {}

    /**
     * Normalize the arguments of allow().
     *
     * A string becomes a one-item list. Null and an empty list mean that side is absent. Both
     * sides absent, a non-string item, an empty string, or a string of only spaces throws
     * InvalidArgumentException. Duplicates are kept once, in the order they first appear.
     *
     * @param  string|array<mixed>|null  $permissions  Permission names, or null.
     * @param  string|array<mixed>|null  $roles  Role names, or null.
     * @return self The normalized lists.
     */
    public static function declare(string|array|null $permissions, string|array|null $roles): self
    {
        $permissionNames = self::names($permissions, 'permessi');
        $roleNames = self::names($roles, 'ruoli');

        if ($permissionNames === [] && $roleNames === []) {
            throw new InvalidArgumentException('allow() richiede almeno un permesso o un ruolo.');
        }

        return new self($permissionNames, $roleNames);
    }

    /**
     * Read an allow payload from a decrypted token.
     *
     * Null stays null. Any other value must be an array with permissions and roles lists that
     * declare() would accept, including the case where both lists are empty, which is rejected.
     *
     * @param  mixed  $payload  Value stored under allow in the token.
     * @return self|null The lists, or null when the token carries no allow. Throws InvalidArgumentException when the shape is wrong.
     */
    public static function fromToken(mixed $payload): ?self
    {
        if ($payload === null) {
            return null;
        }

        if (! is_array($payload) || ! array_key_exists('permissions', $payload) || ! array_key_exists('roles', $payload)) {
            throw new InvalidArgumentException('allow non è valido.');
        }

        $permissions = $payload['permissions'];
        $roles = $payload['roles'];

        if (! is_array($permissions) || ! is_array($roles)) {
            throw new InvalidArgumentException('allow non è valido.');
        }

        return self::declare($permissions, $roles);
    }

    /**
     * Return the payload stored in a token.
     *
     * @return array{permissions: list<string>, roles: list<string>} The two lists.
     */
    public function payload(): array
    {
        return [
            'permissions' => $this->permissions,
            'roles' => $this->roles,
        ];
    }

    /**
     * Decide whether the current guard user passes this allow.
     *
     * @return bool True when a user is signed in and is a superadmin, holds one declared role, or passes one declared permission.
     */
    public function passes(): bool
    {
        $user = auth()->guard(Chikara::guardName())->user();

        if ($user === null) {
            return false;
        }

        if (Superadmin::allows($user)) {
            return true;
        }

        if ($this->roles !== [] && is_object($user) && method_exists($user, 'hasRole')) {
            foreach ($this->roles as $role) {
                try {
                    if ($user->hasRole($role)) {
                        return true;
                    }
                } catch (Throwable $exception) {
                    if ($exception::class !== 'Spatie\\Permission\\Exceptions\\RoleDoesNotExist') {
                        throw $exception;
                    }
                }
            }
        }

        $checker = app(AbilityChecker::class);

        foreach ($this->permissions as $permission) {
            if ($checker->allows($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalize one side of allow().
     *
     * @param  string|array<mixed>|null  $value  A name, a list of names, or null.
     * @param  string  $label  Word used in the exception when an item is not a usable name.
     * @return list<string> Unique names in first-seen order. Empty when the side is absent.
     */
    private static function names(string|array|null $value, string $label): array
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
                throw new InvalidArgumentException('allow() ha '.$label.' non validi.');
            }

            $name = trim($item);

            if (! in_array($name, $names, true)) {
                $names[] = $name;
            }
        }

        return $names;
    }
}
