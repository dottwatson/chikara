<?php

namespace Chikara\Embed;

use Chikara\EntityDefinition;
use Chikara\EntityIndex;
use Chikara\Tables\Adapter;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;
use JsonException;

/**
 * Signed constraint of an embedded list. It travels in the DataTable ajax request as the
 * _chikara_embed query value.
 *
 * The token carries the definition class, an optional column list, where clauses, whether row
 * actions are shown, the adapter class, an optional Index context class, an optional allow list,
 * the optional with() bag, and an expiry 24 hours ahead. decrypt() rejects a bad, expired, or
 * inconsistent token with 404. A missing allow key is treated as no extra access. A malformed
 * allow key is 404. A missing with key is an empty bag. A malformed with key is 404. A leftover
 * actionsAtStart or perRowActions key from an older token is ignored. apply() adds each where to
 * the query. Column names are a bare identifier or a relation.column pair. Operators are =, !=,
 * <>, <, >, <=, >=, like, and not like.
 */
final class Constraint
{
    public const QUERY = '_chikara_embed';

    /** @var list<string> */
    private const OPERATORS = ['=', '!=', '<>', '<', '>', '<=', '>=', 'like', 'not like'];

    /**
     * Store one verified constraint.
     *
     * @param  class-string<EntityDefinition>  $definition  Definition the list belongs to.
     * @param  list<string>|null  $columns  Columns to show, or null to show the Index columns.
     * @param  list<array{column: string, operator: string, value: mixed}>  $wheres  Where clauses applied to the query.
     * @param  bool  $actions  True shows row actions.
     * @param  class-string<Adapter>  $adapter  Adapter that renders the list.
     * @param  class-string<EntityIndex>|null  $context  Index class to bind, or null to use the definition Index. Defaults to null.
     * @param  array{method: string, permissions: list<string>, roles: list<string>}|null  $allow  Extra declaration from allowAny(), allowAll(), allowUntil(), or isSuperadmin(), or null when none was called. Defaults to null.
     * @param  array<string, mixed>  $with  JSON-safe bag from Listing::with(). Defaults to an empty bag.
     * @return void
     */
    public function __construct(
        public string $definition,
        public ?array $columns,
        public array $wheres,
        public bool $actions,
        public string $adapter,
        public ?string $context = null,
        public ?array $allow = null,
        public array $with = [],
    ) {}

    /**
     * Encrypt this constraint for 24 hours.
     *
     * @return string The encrypted JSON payload.
     */
    public function token(): string
    {
        $payload = json_encode([
            'definition' => $this->definition,
            'columns' => $this->columns,
            'wheres' => $this->wheres,
            'actions' => $this->actions,
            'adapter' => $this->adapter,
            'context' => $this->context,
            'allow' => $this->allow,
            'with' => $this->with,
            'exp' => now()->addHours(24)->getTimestamp(),
        ], JSON_THROW_ON_ERROR);

        return Crypt::encryptString($payload);
    }

    /**
     * Read a token back into a constraint.
     *
     * @param  string  $token  Encrypted payload from the request.
     * @return self The constraint. Aborts 404 when the token cannot be decrypted, is expired, or does not match the expected shape.
     */
    public static function decrypt(string $token): self
    {
        try {
            $decoded = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            abort(404);
        }

        $payload = $decoded;

        if (! is_array($payload)) {
            abort(404);
        }

        $expires = $payload['exp'] ?? null;

        if (! is_numeric($expires) || (int) $expires < now()->getTimestamp()) {
            abort(404);
        }

        $definition = $payload['definition'] ?? null;
        $adapter = $payload['adapter'] ?? null;
        $actions = $payload['actions'] ?? null;
        $columns = $payload['columns'] ?? null;
        $wheres = $payload['wheres'] ?? null;
        $context = array_key_exists('context', $payload) ? $payload['context'] : null;
        $allow = array_key_exists('allow', $payload) ? $payload['allow'] : null;
        $with = array_key_exists('with', $payload) ? $payload['with'] : null;

        if (! is_string($definition) || ! is_a($definition, EntityDefinition::class, true)) {
            abort(404);
        }

        if ($context !== null && ! is_string($context)) {
            abort(404);
        }

        if (! is_string($adapter) || ! is_a($adapter, Adapter::class, true)) {
            abort(404);
        }

        if (! is_bool($actions) || ! is_array($wheres) || ($columns !== null && ! is_array($columns))) {
            abort(404);
        }

        try {
            $normalized = self::wheres($wheres);
            $names = self::columns($columns);
            $lists = Allow::fromToken($allow);
            $bag = Bag::fromToken($with);
        } catch (InvalidArgumentException) {
            abort(404);
        }

        if (is_string($context) && ! self::contextFits($context, $definition)) {
            abort(404);
        }

        return new self($definition, $names, $normalized, $actions, $adapter, $context, $lists?->payload(), $bag);
    }

    /**
     * Check that a context class is an Index of this definition.
     *
     * @param  string  $class  Context class named by the token.
     * @param  class-string<EntityDefinition>  $definition  Definition class the context must belong to.
     * @return bool True when the class is an EntityIndex and its definition class is $definition.
     */
    private static function contextFits(string $class, string $definition): bool
    {
        if (! class_exists($class) || ! is_subclass_of($class, EntityIndex::class)) {
            return false;
        }

        $entity = app()->make($definition);
        $context = app()->make($class, ['definition' => $entity]);

        return $context instanceof EntityIndex
            && $context->definition()::class === $definition;
    }

    /**
     * Add every stored where to the query.
     *
     * @param  Builder  $query  Eloquent query the clauses are added to.
     */
    public function apply(Builder $query): void
    {
        foreach ($this->wheres as $where) {
            $query->where($where['column'], $where['operator'], $where['value']);
        }
    }

    /**
     * Normalize where clauses.
     *
     * @param  list<mixed>  $wheres  Raw clauses. Each one needs column, operator, and value.
     * @return list<array{column: string, operator: string, value: mixed}> The accepted clauses. Throws InvalidArgumentException when a clause is incomplete, a column is not a safe name, or the operator is not allowed.
     */
    public static function wheres(array $wheres): array
    {
        $normalized = [];

        foreach ($wheres as $where) {
            if (! is_array($where) || ! isset($where['column'], $where['operator']) || ! array_key_exists('value', $where)) {
                throw new InvalidArgumentException('Vincolo incompleto.');
            }

            $column = $where['column'];
            $operator = $where['operator'];

            if (! is_string($column) || ! is_string($operator)) {
                throw new InvalidArgumentException('Vincolo incompleto.');
            }

            self::assertColumn($column);

            if (! in_array($operator, self::OPERATORS, true)) {
                throw new InvalidArgumentException('Operatore non ammesso.');
            }

            $normalized[] = [
                'column' => $column,
                'operator' => $operator,
                'value' => $where['value'],
            ];
        }

        return $normalized;
    }

    /**
     * Normalize a column list.
     *
     * @param  list<mixed>|null  $columns  Raw names, or null when the list is not limited.
     * @return list<string>|null The names, or null when the input was null. Throws when a name is empty or not a safe column.
     */
    public static function columns(?array $columns): ?array
    {
        if ($columns === null) {
            return null;
        }

        $names = [];

        foreach ($columns as $column) {
            if (! is_string($column) || $column === '') {
                throw new InvalidArgumentException('Colonna non valida.');
            }

            self::assertColumn($column);
            $names[] = $column;
        }

        return $names;
    }

    /**
     * Accept a bare column or a relation.column name.
     *
     * @param  string  $column  Candidate name.
     * @return void Throws InvalidArgumentException when the name does not match that pattern.
     */
    public static function assertColumn(string $column): void
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$/', $column) !== 1) {
            throw new InvalidArgumentException("La colonna [{$column}] non è valida.");
        }
    }
}
