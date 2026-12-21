<?php

namespace Chikara\Embed;

use InvalidArgumentException;

/**
 * Extra Allowable declaration an embed may accept in addition to the Screen gate.
 *
 * Listing and Form store one of allowAny(), allowAll(), allowUntil(), or isSuperadmin().
 * The token keeps the method name and the normalized lists. Names are not checked against
 * the permission store at declaration. Authorization asks Allowable for the stored method.
 */
final class Allow
{
    /**
     * Store the declared check and the normalized lists.
     *
     * @param  AllowMethod  $method  Check that authorization will run.
     * @param  list<string>  $permissions  Permission names, unique, in declaration order.
     * @param  list<string>  $roles  Role names, unique, in declaration order.
     */
    public function __construct(
        public AllowMethod $method,
        public array $permissions,
        public array $roles,
    ) {}

    /**
     * Declare an OR check of permissions and roles.
     *
     * @param  string|array<mixed>|null  $permissions  Permission names, or null.
     * @param  string|array<mixed>|null  $roles  Role names, or null.
     * @return self The declaration. Throws when both sides are absent or a name is invalid.
     */
    public static function any(string|array|null $permissions, string|array|null $roles): self
    {
        return self::lists(AllowMethod::Any, $permissions, $roles);
    }

    /**
     * Declare an AND check of permissions and roles.
     *
     * @param  string|array<mixed>|null  $permissions  Permission names, or null.
     * @param  string|array<mixed>|null  $roles  Role names, or null.
     * @return self The declaration. Throws when both sides are absent or a name is invalid.
     */
    public static function all(string|array|null $permissions, string|array|null $roles): self
    {
        return self::lists(AllowMethod::All, $permissions, $roles);
    }

    /**
     * Declare an allowUntil() check of permissions and roles.
     *
     * Embed declarations still require at least one name, so an empty allowUntil() cannot open
     * the embed to a guest.
     *
     * @param  string|array<mixed>|null  $permissions  Permission names, or null.
     * @param  string|array<mixed>|null  $roles  Role names, or null.
     * @return self The declaration. Throws when both sides are absent or a name is invalid.
     */
    public static function until(string|array|null $permissions, string|array|null $roles): self
    {
        return self::lists(AllowMethod::Until, $permissions, $roles);
    }

    /**
     * Declare an isSuperadmin() check.
     *
     * @return self The declaration with empty lists.
     */
    public static function superadmin(): self
    {
        return new self(AllowMethod::Superadmin, [], []);
    }

    /**
     * Read an allow payload from a decrypted token.
     *
     * Null stays null. A payload without method is treated as allowAny(), so a token issued
     * before the method key still authorizes. Any other value must carry a known method and
     * lists that the matching declaration would accept.
     *
     * @param  mixed  $payload  Value stored under allow in the token.
     * @return self|null The declaration, or null when the token carries no allow. Throws InvalidArgumentException when the shape is wrong.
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
        $method = array_key_exists('method', $payload) ? $payload['method'] : AllowMethod::Any->value;

        if (! is_array($permissions) || ! is_array($roles) || ! is_string($method)) {
            throw new InvalidArgumentException('allow non è valido.');
        }

        $declared = AllowMethod::tryFrom($method);

        if ($declared === null) {
            throw new InvalidArgumentException('allow non è valido.');
        }

        return match ($declared) {
            AllowMethod::Any => self::any($permissions, $roles),
            AllowMethod::All => self::all($permissions, $roles),
            AllowMethod::Until => self::until($permissions, $roles),
            AllowMethod::Superadmin => self::superadminFromToken($permissions, $roles),
        };
    }

    /**
     * Return the payload stored in a token.
     *
     * @return array{method: string, permissions: list<string>, roles: list<string>} The method and the two lists.
     */
    public function payload(): array
    {
        return [
            'method' => $this->method->value,
            'permissions' => $this->permissions,
            'roles' => $this->roles,
        ];
    }

    /**
     * Normalize lists for a declaration that requires at least one name.
     *
     * @param  AllowMethod  $method  Check stored with the lists.
     * @param  string|array<mixed>|null  $permissions  Permission names, or null.
     * @param  string|array<mixed>|null  $roles  Role names, or null.
     * @return self The declaration.
     */
    private static function lists(AllowMethod $method, string|array|null $permissions, string|array|null $roles): self
    {
        $permissionNames = self::names($permissions, 'permessi', $method->value);
        $roleNames = self::names($roles, 'ruoli', $method->value);

        if ($permissionNames === [] && $roleNames === []) {
            throw new InvalidArgumentException($method->value.'() richiede almeno un permesso o un ruolo.');
        }

        return new self($method, $permissionNames, $roleNames);
    }

    /**
     * Accept a superadmin payload only when both lists are empty.
     *
     * @param  array<mixed>  $permissions  Permission names from the token.
     * @param  array<mixed>  $roles  Role names from the token.
     * @return self The superadmin declaration.
     */
    private static function superadminFromToken(array $permissions, array $roles): self
    {
        if ($permissions !== [] || $roles !== []) {
            throw new InvalidArgumentException('allow non è valido.');
        }

        return self::superadmin();
    }

    /**
     * Normalize one side of a declaration.
     *
     * @param  string|array<mixed>|null  $value  A name, a list of names, or null.
     * @param  string  $label  Word used in the exception when an item is not a usable name.
     * @param  string  $method  Method name used in the exception.
     * @return list<string> Unique names in first-seen order. Empty when the side is absent.
     */
    private static function names(string|array|null $value, string $label, string $method): array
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
