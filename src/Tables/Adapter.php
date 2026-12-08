<?php

namespace Chikara\Tables;

use Chikara\Embed\Constraint;
use Chikara\Entities\AbilityChecker;
use Chikara\EntityDefinition;
use Chikara\EntityIndex;
use Chikara\EntityList;
use Chikara\Http\Lists\Context;
use Chikara\Http\Lists\Engine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Base list engine. The columns come from the Index.
 *
 * open() builds an adapter for a definition and binds its Index. forIndex() replaces that Index
 * and clears the cached list and query. useBuilder() makes query() clone the given builder instead
 * of the Index query. limitColumns() restricts the displayed columns. useRowActions() forces row
 * actions on or off. An embed token in the request can constrain the query, the columns, and the
 * actions, and can bind a different Index context. page() renders chikara::entity.index with the
 * table payload.
 */
abstract class Adapter implements Engine
{
    private ?EntityList $entityList = null;

    private ?EntityIndex $boundIndex = null;

    private ?Builder $forcedQuery = null;

    private ?Builder $baseQuery = null;

    private bool $columnLimitSet = false;

    /** @var list<string>|null */
    private ?array $columnLimit = null;

    private bool $rowActionsSet = false;

    private bool $rowActions = true;

    private bool $constraintResolved = false;

    private ?Constraint $constraint = null;

    /**
     * Build an adapter and bind the definition Index.
     *
     * @param  EntityDefinition  $definition  Definition whose Index is bound.
     * @param  class-string<self>  $class  Adapter class to instantiate.
     * @return self The bound adapter. Throws when the class does not extend Adapter.
     */
    public static function open(EntityDefinition $definition, string $class): self
    {
        $adapter = app()->make($class);

        if (! $adapter instanceof self) {
            throw new InvalidArgumentException($class.' deve estendere '.self::class.'.');
        }

        $adapter->forIndex($definition->getIndexDefinition());

        return $adapter;
    }

    /**
     * Bind an Index and drop the cached list and query.
     *
     * @param  EntityIndex  $index  Index whose scheme, order, filters, and query will be read.
     */
    public function forIndex(EntityIndex $index): void
    {
        $this->boundIndex = $index;
        $this->entityList = null;
        $this->baseQuery = null;
    }

    /**
     * Take rows from this builder instead of the Index query.
     *
     * @param  Builder  $query  Eloquent builder cloned by every query() call.
     */
    public function useBuilder(Builder $query): void
    {
        $this->forcedQuery = $query;
        $this->baseQuery = null;
    }

    /**
     * Show only these columns, in this order.
     *
     * @param  list<string>  $names  Column names. A name that is not on the list throws later, when the columns are resolved.
     */
    public function limitColumns(array $names): void
    {
        $this->columnLimitSet = true;
        $this->columnLimit = array_values($names);
    }

    /**
     * Force row actions on or off, ignoring the embed token.
     *
     * @param  bool  $actions  True shows the row links.
     */
    public function useRowActions(bool $actions): void
    {
        $this->rowActionsSet = true;
        $this->rowActions = $actions;
    }

    /**
     * Return a fresh query for one read.
     *
     * @return Builder A clone of the forced builder, or a clone of the Index query with the embed constraint applied once.
     */
    public function query(): Builder
    {
        if ($this->forcedQuery !== null) {
            return clone $this->forcedQuery;
        }

        if (! $this->baseQuery instanceof Builder) {
            $query = $this->entityList()->query();
            $this->requestConstraint()?->apply($query);
            $this->baseQuery = $query;
        }

        return clone $this->baseQuery;
    }

    /**
     * Return the Blade view this adapter renders inside x-chikara.table.
     *
     * @return string The view name. Each adapter implements it.
     */
    abstract public static function view(): string;

    /**
     * Build the data the table view consumes.
     *
     * @param  Context  $context  Title and URLs for this list.
     * @return array<string, mixed> The payload. Each adapter defines the keys.
     */
    abstract public function table(Context $context): array;

    /**
     * Render the entity index page around this table.
     *
     * @param  Context  $context  Title and URLs passed to table().
     * @return View chikara::entity.index, including the table payload and this adapter class.
     */
    public function page(Context $context): View
    {
        return view('chikara::entity.index', [
            ...$this->table($context),
            'adapter' => static::class,
        ]);
    }

    /**
     * Return the columns to render, after the column limit.
     *
     * @return list<array<string, mixed>> Visible columns. When a limit is set, only those names, in that order. A missing name throws.
     */
    protected function displayColumns(): array
    {
        $columns = $this->entityList()->columns();
        $only = $this->limitedColumnNames();

        if ($only === null) {
            return $columns;
        }

        $byName = [];

        foreach ($columns as $column) {
            $byName[$column['name']] = $column;
        }

        $limited = [];

        foreach ($only as $name) {
            if (! isset($byName[$name])) {
                throw new InvalidArgumentException("La colonna [{$name}] non è in lista.");
            }

            $limited[] = $byName[$name];
        }

        return $limited;
    }

    /**
     * Decide whether row links are rendered.
     *
     * @return bool The forced flag when one was set, otherwise the embed token flag, otherwise true.
     */
    protected function showsRowActions(): bool
    {
        if ($this->rowActionsSet) {
            return $this->rowActions;
        }

        return $this->requestConstraint()?->actions ?? true;
    }

    /**
     * Return the column-name limit, from the adapter or from the embed token.
     *
     * @return list<string>|null The names, or null when neither source limited the columns. An explicit empty list is returned as an empty list.
     */
    private function limitedColumnNames(): ?array
    {
        if ($this->columnLimitSet) {
            return $this->columnLimit;
        }

        return $this->requestConstraint()?->columns;
    }

    /**
     * Read and verify the embed token on the current request.
     *
     * @return Constraint|null The token constraint, or null when there is no request or no token. Aborts 404 when the token definition or context does not match this list. The result is cached.
     */
    private function requestConstraint(): ?Constraint
    {
        if ($this->constraintResolved) {
            return $this->constraint;
        }

        $this->constraintResolved = true;

        if (! app()->bound('request')) {
            return null;
        }

        $token = request()->query(Constraint::QUERY);

        if (! is_string($token) || $token === '') {
            $token = request()->input(Constraint::QUERY);
        }

        if (! is_string($token) || $token === '') {
            return null;
        }

        $constraint = Constraint::decrypt($token);
        $definition = $this->index()?->definition();

        if (! $definition instanceof EntityDefinition || $constraint->definition !== $definition::class) {
            abort(404);
        }

        if ($constraint->context !== null && ! $this->tokenContextMatches($constraint->context, $definition)) {
            abort(404);
        }

        return $this->constraint = $constraint;
    }

    /**
     * Check that a token context belongs to this definition.
     *
     * @param  string  $class  Context class named by the token.
     * @param  EntityDefinition  $definition  Definition this adapter is bound to.
     * @return bool True when the class is an EntityIndex and its definition class is this definition.
     */
    private function tokenContextMatches(string $class, EntityDefinition $definition): bool
    {
        if (! class_exists($class) || ! is_subclass_of($class, EntityIndex::class)) {
            return false;
        }

        $context = app()->make($class, ['definition' => $definition]);

        return $context instanceof EntityIndex
            && $context->definition()::class === $definition::class;
    }

    /**
     * Bind the Index named by the embed token before the list is built.
     *
     * forIndex() clears the list cache, so this runs only while the list is being created. A token
     * without a context does nothing. A context that is already bound is left as it is.
     *
     * @return void Aborts 404 when the token context is not an EntityIndex for this definition.
     */
    private function bindTokenContext(): void
    {
        $class = $this->requestConstraint()?->context;

        if ($class === null) {
            return;
        }

        if ($this->boundIndex instanceof EntityIndex && $class === $this->boundIndex::class) {
            return;
        }

        $definition = $this->index()?->definition();

        if (! $definition instanceof EntityDefinition || ! is_subclass_of($class, EntityIndex::class)) {
            abort(404);
        }

        $context = app()->make($class, ['definition' => $definition]);

        if (! $context instanceof EntityIndex) {
            abort(404);
        }

        $this->forIndex($context);
    }

    /**
     * Return the bound Index.
     *
     * @return EntityIndex|null The Index passed to forIndex(), or null before that call.
     */
    protected function index(): ?EntityIndex
    {
        return $this->boundIndex;
    }

    /**
     * Build the EntityList from the bound Index, once.
     *
     * @return EntityList The cached list. Throws when no Index is bound. A token context is bound first.
     */
    protected function entityList(): EntityList
    {
        if ($this->entityList !== null) {
            return $this->entityList;
        }

        $this->bindTokenContext();
        $index = $this->index();

        if (! $index instanceof EntityIndex) {
            throw new InvalidArgumentException('Manca l\'indice.');
        }

        $this->entityList = EntityList::fromIndex($index, $this->access());

        return $this->entityList;
    }

    /**
     * Resolve the named-ability checker.
     *
     * @return AbilityChecker The container AbilityChecker.
     */
    protected function access(): AbilityChecker
    {
        return app(AbilityChecker::class);
    }
}
