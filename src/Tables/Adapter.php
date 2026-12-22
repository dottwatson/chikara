<?php

namespace Chikara\Tables;

use Chikara\Actions\ActionGroup;
use Chikara\Embed\Constraint;
use Chikara\EntityDefinition;
use Chikara\EntityIndex;
use Chikara\EntityList;
use Chikara\Http\Lists\Context;
use Chikara\Http\Lists\Engine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Base list engine. The columns come from the Index.
 *
 * open() builds an adapter for a definition and binds its Index. forIndex() replaces that Index
 * and clears the cached list and query. useBuilder() makes query() clone the given builder instead
 * of the Index query. limitColumns() restricts the displayed columns. useRowActions() forces row
 * actions on or off. rowActions() is the hook a subclass may override after Index::rowActions().
 * The adapter rebuilds a fresh row group for each record. plugins() and settings() are the
 * optional overrides a subclass may return. availablePlugins() and availableSettings() list the
 * names that subclass accepts. This class returns empty lists and does not know plugin names or
 * setting keys. Settings resolution applies adapter settings() first, then Index settings()
 * replace the same keys. The Actions column sits at the end unless the resolved actions setting
 * is head. An embed token in the request can constrain the query, the columns, and the
 * actions, and can bind a different Index context. getWith() returns the embed bag bound for this
 * list. Screen DataTables Ajax without a token sees an empty Collection. page() renders
 * chikara::embed.listing with the table payload.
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

    private bool $settingsResolved = false;

    /** @var array<string, mixed> */
    private array $appliedSettings = [];

    private bool $constraintResolved = false;

    private ?Constraint $constraint = null;

    private bool $withResolved = false;

    /** @var array<string, mixed> */
    private array $with = [];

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
        $adapter->hydrateWith();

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
        $this->settingsResolved = false;
        $this->appliedSettings = [];

        if ($this->withResolved) {
            $index->useWith($this->with);
        }
    }

    /**
     * Bind the embed bag used by getWith() on this adapter and on the bound Index.
     *
     * Listing::toHtml() calls this before the table is rendered. App code does not call this method.
     *
     * @param  array<string, mixed>  $bag  JSON-safe associative bag already accepted by the embed.
     */
    public function useWith(array $bag): void
    {
        $this->with = $bag;
        $this->withResolved = true;
        $this->index()?->useWith($bag);
    }

    /**
     * Return the embed bag bound to this list.
     *
     * @return Collection<string, mixed> The bag from Listing::with(). Empty when with() was never called and the request has no listing token.
     */
    public function getWith(): Collection
    {
        $this->hydrateWith();

        return collect($this->with);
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
     * Adjust the actions shown in the row column.
     *
     * DatatablesAdapter and StaticAdapter call this after the default show, edit, and delete
     * actions and after Index::rowActions(), so a subclass can still change what the Index did.
     * layout() changes how the column draws them. add() and prepend() append or insert actions
     * and nested groups. remove() drops one by name. The default leaves the group unchanged.
     * Hidden row actions do not build the group and do not call this method.
     *
     * The adapter rebuilds a fresh group for each record and passes that record. An override
     * declares `?object $row = null` to stay compatible with this signature. A DataTables column
     * probe calls this method with null.
     *
     * @param  ActionGroup  $actions  Row-column group. The method may change its layout and its list.
     * @param  object|null  $row  Current record. Null in a DataTables column probe.
     */
    protected function rowActions(ActionGroup $actions, ?object $row = null): void {}

    /**
     * Name the plugins this adapter should keep on.
     *
     * Null leaves the concrete adapter's defaults. An array is the set that stays on among the
     * names that adapter knows. A known name missing from the array is off. A name it does not
     * know is ignored. An Index plugins() array replaces this one. A null Index list falls
     * through to this method.
     *
     * @return list<string>|null Null keeps the adapter defaults.
     */
    public function plugins(): ?array
    {
        return null;
    }

    /**
     * Override settings the concrete adapter recognizes.
     *
     * An empty array leaves every setting at that adapter's default. A key it knows replaces the
     * default. A key it does not know is ignored. Keys from an Index settings() replace these
     * keys. Keys the Index omits stay as returned here.
     *
     * @return array<string, mixed> Setting values keyed by name. The default is an empty array.
     */
    public function settings(): array
    {
        return [];
    }

    /**
     * List the plugins this adapter can turn on or off.
     *
     * The keys are the names plugins() may return. The boolean is the default: true starts on.
     * A subclass replaces this list. The base list is empty, so a name is ignored until an adapter
     * declares it.
     *
     * @return array<string, bool> Plugin name and whether it starts on.
     */
    public static function availablePlugins(): array
    {
        return [];
    }

    /**
     * List the settings this adapter reads, with the values it accepts.
     *
     * Each key is a name settings() may return. default is the value used when that key is omitted.
     * values are the only ones that replace it. A subclass replaces this list. The base list is
     * empty, so a key is ignored until an adapter declares it.
     *
     * @return array<string, array{default: mixed, values: list<mixed>}> Setting name, its default, and the accepted values.
     */
    public static function availableSettings(): array
    {
        return [];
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
     * Render the list table.
     *
     * @param  Context  $context  Title and URLs passed to table().
     * @return View chikara::embed.listing, including the table payload and this adapter class.
     */
    public function page(Context $context): View
    {
        return view('chikara::embed.listing', [
            'token' => '',
            'adapter' => static::class,
            ...$this->table($context),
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
     * Decide whether the Actions column sits before the other displayed columns.
     *
     * @return bool True when the resolved actions setting is head. tail and an adapter that does not list the setting keep the column at the end.
     */
    protected function actionsAtStart(): bool
    {
        return $this->resolvedSetting('actions') === 'head';
    }

    /**
     * Store the recognized setting overrides.
     *
     * Adapter settings() is applied first. Index settings() then replace the same keys. The cache
     * lasts until forIndex().
     *
     * @return void The cache is filled once.
     */
    protected function resolveSettings(): void
    {
        if ($this->settingsResolved) {
            return;
        }

        $this->settingsResolved = true;
        $this->appliedSettings = $this->acceptedSettings($this->settings());
        $index = $this->index();

        if ($index instanceof EntityIndex) {
            $this->appliedSettings = array_replace(
                $this->appliedSettings,
                $this->acceptedSettings($index->settings()),
            );
        }
    }

    /**
     * Keep the setting keys this adapter knows.
     *
     * A key is kept when availableSettings() lists it and the value is one of that setting's values.
     * Every other key, and any other value, is dropped.
     *
     * @param  array<mixed>  $settings  Values returned by settings().
     * @return array<string, mixed> The recognized keys.
     */
    protected function acceptedSettings(array $settings): array
    {
        $accepted = [];

        foreach (static::availableSettings() as $name => $setting) {
            $value = $settings[$name] ?? null;

            if (in_array($value, $setting['values'], true)) {
                $accepted[$name] = $value;
            }
        }

        return $accepted;
    }

    /**
     * Return one resolved setting, or its catalog default.
     *
     * @param  string  $name  A key of availableSettings(). An adapter that does not list the key returns null.
     * @return mixed The accepted override, or the catalog default when the key was omitted or rejected.
     */
    protected function resolvedSetting(string $name): mixed
    {
        $this->resolveSettings();

        if (array_key_exists($name, $this->appliedSettings)) {
            return $this->appliedSettings[$name];
        }

        return static::availableSettings()[$name]['default'] ?? null;
    }

    /**
     * Call Index::rowActions() and then Adapter::rowActions().
     *
     * Both hooks receive the current record. A DataTables column probe passes null.
     *
     * @param  ActionGroup  $group  Fresh row group for this call.
     * @param  object|null  $row  Current record. Null in a DataTables column probe.
     */
    protected function applyRowActionHooks(ActionGroup $group, ?object $row = null): void
    {
        $index = $this->index();

        if ($index !== null) {
            $index->rowActions($group, $row);
        }

        $this->rowActions($group, $row);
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
     * Bind the bag from an explicit useWith() call, or from the listing token on the request.
     *
     * A Screen rows request without a token leaves the bag empty. The bound Index receives the
     * same bag so Index::rowActions() can call getWith().
     */
    private function hydrateWith(): void
    {
        if (! $this->withResolved) {
            $this->with = $this->requestConstraint()?->with ?? [];
            $this->withResolved = true;
        }

        $this->index()?->useWith($this->with);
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
        $this->hydrateWith();
        $index = $this->index();

        if (! $index instanceof EntityIndex) {
            throw new InvalidArgumentException('Manca l\'indice.');
        }

        $this->entityList = EntityList::fromIndex($index);

        return $this->entityList;
    }
}
