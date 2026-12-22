<?php

namespace Chikara\Embed;

use Chikara\EntityDefinition;
use Chikara\EntityIndex;
use Chikara\Http\Entities\Screens;
use Chikara\Http\Lists\Context;
use Chikara\Http\Lists\ServesRows;
use Chikara\Support\Allowable;
use Chikara\Support\OperationGate;
use Chikara\Tables\Adapter;
use Chikara\Tables\StaticAdapter;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;

/**
 * HTML embed of one entity list.
 *
 * of() binds a definition class. The fluent methods then limit columns, add where clauses, choose
 * an adapter, bind an Index context, and turn row actions on or off. Those calls change this
 * instance. Row-action groups are rebuilt for each record.
 * toHtml() authorizes list, applies the constraint to the adapter, and renders the listing embed.
 * fromToken() restores the same constraint from the encrypted token the rows request carries. A
 * new listing shows the Index columns, shows row actions, adds no where clauses, uses
 * StaticAdapter, and has no extra declaration. Actions column placement follows adapter and Index
 * settings(). allowAny(),
 * allowAll(), allowUntil(), and isSuperadmin()
 * add an extra Allowable check in OR with the Screen list gate. The last of those calls replaces
 * the previous declaration. with() stores a JSON-safe bag that toHtml() injects into Index and
 * Adapter, and that the rows token restores. forScreen() binds the Screen list context: the rows
 * URL has no token, inline follows that context, and create stays on the page heading. Screen
 * DataTables Ajax without a token sees an empty getWith() bag.
 */
final class Listing implements Htmlable
{
    private ?Allow $allow = null;

    /** @var array<string, mixed> */
    private array $with = [];

    private ?Context $pageContext = null;

    /** @var list<string> */
    private array $columns = [];

    private bool $columnsSet = false;

    /** @var list<array{column: string, operator: string, value: mixed}> */
    private array $wheres = [];

    private bool $actions = true;

    /** @var class-string<EntityIndex>|null */
    private ?string $contextClass = null;

    /** @var class-string<Adapter> */
    private string $adapterClass = StaticAdapter::class;

    /**
     * Store the definition class.
     *
     * The constructor is private. Columns start empty and unset, where clauses start empty, row
     * actions start enabled, no Index context is bound, and the adapter is StaticAdapter.
     *
     * @param  class-string<EntityDefinition>  $definition  Definition class the list resolves from the container.
     * @return void
     */
    private function __construct(private string $definition) {}

    /**
     * Start a listing for one definition class.
     *
     * @param  class-string<EntityDefinition>  $definition  Class name. Throws InvalidArgumentException when it is not EntityDefinition or a subclass.
     * @return self The new listing.
     */
    public static function of(string $definition): self
    {
        if (! is_a($definition, EntityDefinition::class, true)) {
            throw new InvalidArgumentException($definition.' non è una definizione.');
        }

        return new self($definition);
    }

    /**
     * Restore a listing from an encrypted embed token.
     *
     * Constraint::decrypt() aborts with 404 when the token is rejected. The adapter, row-action flag,
     * where clauses, Index context, and allow lists are copied from the constraint. When the
     * constraint's column list is not null, those columns are stored and the column limit is marked set.
     *
     * @param  string  $token  Encrypted constraint, normally the _chikara_embed query value.
     * @return self The restored listing.
     */
    public static function fromToken(string $token): self
    {
        $constraint = Constraint::decrypt($token);
        $listing = new self($constraint->definition);
        $listing->adapterClass = $constraint->adapter;
        $listing->actions = $constraint->actions;
        $listing->wheres = $constraint->wheres;
        $listing->contextClass = $constraint->context;
        $listing->allow = Allow::fromToken($constraint->allow);
        $listing->with = $constraint->with;

        if ($constraint->columns !== null) {
            $listing->columns = $constraint->columns;
            $listing->columnsSet = true;
        }

        return $listing;
    }

    /**
     * Accept an extra allowAny() check in addition to the Screen list gate.
     *
     * The last extra declaration replaces the previous one. A string becomes a one-item list.
     * At least one usable name is required. Names are not checked against the permission store.
     *
     * @param  string|array<mixed>|null  $permissions  Permission names, or null. Defaults to null.
     * @param  string|array<mixed>|null  $roles  Role names, or null. Defaults to null.
     * @return self This listing.
     */
    public function allowAny(string|array|null $permissions = null, string|array|null $roles = null): static
    {
        $this->allow = Allow::any($permissions, $roles);

        return $this;
    }

    /**
     * Accept an extra allowAll() check in addition to the Screen list gate.
     *
     * The last extra declaration replaces the previous one. A string becomes a one-item list.
     * At least one usable name is required. Names are not checked against the permission store.
     *
     * @param  string|array<mixed>|null  $permissions  Permission names, or null. Defaults to null.
     * @param  string|array<mixed>|null  $roles  Role names, or null. Defaults to null.
     * @return self This listing.
     */
    public function allowAll(string|array|null $permissions = null, string|array|null $roles = null): static
    {
        $this->allow = Allow::all($permissions, $roles);

        return $this;
    }

    /**
     * Accept an extra allowUntil() check in addition to the Screen list gate.
     *
     * The last extra declaration replaces the previous one. At least one usable name is required,
     * so an empty allowUntil() cannot open the embed to a guest.
     *
     * @param  string|array<mixed>|null  $permissions  Permission names, or null. Defaults to null.
     * @param  string|array<mixed>|null  $roles  Role names, or null. Defaults to null.
     * @return self This listing.
     */
    public function allowUntil(string|array|null $permissions = null, string|array|null $roles = null): static
    {
        $this->allow = Allow::until($permissions, $roles);

        return $this;
    }

    /**
     * Accept an extra isSuperadmin() check in addition to the Screen list gate.
     *
     * The last extra declaration replaces the previous one.
     *
     * @return self This listing.
     */
    public function isSuperadmin(): static
    {
        $this->allow = Allow::superadmin();

        return $this;
    }

    /**
     * Store a JSON-safe bag that Index, Adapter, and later rows requests can read with getWith().
     *
     * A second call merges keys. The later value wins on the same key. Objects, resources, and
     * closures are rejected.
     *
     * @param  array<mixed>  $data  Associative bag of scalars, null, and nested arrays.
     * @return self This listing.
     */
    public function with(array $data): static
    {
        $this->with = Bag::merge($this->with, $data);

        return $this;
    }

    /**
     * Bind an Index class that belongs to this definition.
     *
     * The class is resolved with this definition so the ownership check can read it. The resolved
     * object must be an EntityIndex whose definition class is this listing's definition.
     *
     * @param  class-string<EntityIndex>  $class  Index class. Throws InvalidArgumentException when the class does not exist, is not a subclass of EntityIndex, or belongs to another definition.
     * @return self This listing.
     */
    public function context(string $class): self
    {
        if (! class_exists($class)) {
            throw new InvalidArgumentException($class.' non esiste.');
        }

        if (! is_subclass_of($class, EntityIndex::class)) {
            throw new InvalidArgumentException($class.' deve estendere '.EntityIndex::class.'.');
        }

        $context = app()->make($class, ['definition' => $this->definition()]);

        if (! $context instanceof EntityIndex || $context->definition()::class !== $this->definition) {
            throw new InvalidArgumentException($class.' non appartiene a '.$this->definition.'.');
        }

        $this->contextClass = $class;

        return $this;
    }

    /**
     * Limit the listing to the named columns.
     *
     * Each name must be a bare identifier, or one relation identifier, a dot, and a column identifier.
     * An empty argument list throws InvalidArgumentException, as does a name
     * Constraint::assertColumn() rejects.
     *
     * @param  string  ...$names  Column names, in display order. At least one is required.
     * @return self This listing.
     */
    public function columns(string ...$names): self
    {
        if ($names === []) {
            throw new InvalidArgumentException('columns() richiede almeno una colonna.');
        }

        foreach ($names as $name) {
            Constraint::assertColumn($name);
        }

        $this->columns = array_values($names);
        $this->columnsSet = true;

        return $this;
    }

    /**
     * Append one where clause and keep the normalized clause list.
     *
     * Two arguments mean the second is the value and the operator is =. Three arguments use the second
     * as the operator and the third as the value. The stored clauses are replaced by the result of
     * Constraint::wheres(), which throws InvalidArgumentException for an incomplete clause, an unsafe
     * column, or an operator other than =, !=, <>, <, >, <=, >=, like, and not like.
     *
     * @param  string  $column  Column name checked by the constraint normalizer.
     * @param  mixed  $operator  Comparison operator, or the value when only two arguments are passed.
     * @param  mixed  $value  Compared value. Defaults to null, which is the value only when the caller passes the third argument.
     * @return self This listing.
     */
    public function where(string $column, mixed $operator, mixed $value = null): self
    {
        if (func_num_args() === 2) {
            $value = $operator;
            $operator = '=';
        }

        $this->wheres = Constraint::wheres([
            ...$this->wheres,
            [
                'column' => $column,
                'operator' => $operator,
                'value' => $value,
            ],
        ]);

        return $this;
    }

    /**
     * Turn row action links on or off.
     *
     * @param  bool  $enabled  True shows the show, edit, and destroy links when those operations are allowed. False omits them. Defaults to true.
     * @return self This listing.
     */
    public function actions(bool $enabled = true): self
    {
        $this->actions = $enabled;

        return $this;
    }

    /**
     * Select the adapter class that renders the list.
     *
     * @param  class-string<Adapter>  $class  Adapter class or subclass. Throws InvalidArgumentException when it is not an Adapter.
     * @return self This listing.
     */
    public function adapter(string $class): self
    {
        if (! is_a($class, Adapter::class, true)) {
            throw new InvalidArgumentException($class.' deve estendere '.Adapter::class.'.');
        }

        $this->adapterClass = $class;

        return $this;
    }

    /**
     * Render this list as the Screen index table.
     *
     * The stored context supplies show, edit, destroy, rows, and inline URLs. Create stays off the
     * table: the page heading owns $actions. Rows are requested without an embed token, so the
     * Screen list gate applies and the URL does not expire. Extra allow declarations are ignored
     * in this mode.
     *
     * @param  Context  $context  Title and operation URLs from EntityController::listingContext().
     * @return self This listing.
     */
    public function forScreen(Context $context): self
    {
        $this->pageContext = $context;
        $this->allow = null;

        return $this;
    }

    /**
     * Authorize list and render the listing embed.
     *
     * The adapter is opened for the definition. A bound Index context replaces the adapter's Index.
     * Each where clause is added to the adapter query, and that query is given back to the adapter. A
     * set column list limits the columns. Row actions are forced to the stored flag. The same choices
     * are sealed into a constraint token. The table context uses the screen plural as its title.
     * inline URL is null. Show, edit, and destroy URLs are set only when row actions are
     * enabled and the gate and route allow them. The rows URL is set only when the adapter implements
     * ServesRows. The view receives the token, the adapter class, and the adapter's table payload.
     *
     * @return string HTML from chikara::embed.listing. Without an extra declaration, OperationGate aborts with 403 when list is refused. With a declaration, the list gate or the stored Allowable check must pass. A rows URL whose route is missing throws InvalidArgumentException.
     */
    public function toHtml(): string
    {
        $this->authorizeList();

        $definition = $this->definition();
        $adapter = Adapter::open($definition, $this->adapterClass);

        if ($this->contextClass !== null) {
            $adapter->forIndex(app()->make($this->contextClass, ['definition' => $definition]));
        }

        $adapter->useWith($this->with);

        $query = $adapter->query();

        foreach ($this->wheres as $where) {
            $query->where($where['column'], $where['operator'], $where['value']);
        }

        $adapter->useBuilder($query);

        if ($this->columnsSet) {
            $adapter->limitColumns($this->columns);
        }

        $adapter->useRowActions($this->actions);

        if ($this->pageContext instanceof Context) {
            $context = clone $this->pageContext;

            if (! $this->actions) {
                $context->showUrl = null;
                $context->editUrl = null;
                $context->destroyUrl = null;
            }

            return view('chikara::embed.listing', [
                'token' => '',
                'adapter' => $this->adapterClass,
                ...$adapter->table($context),
            ])->render();
        }

        $constraint = new Constraint(
            definition: $this->definition,
            columns: $this->columnsSet ? $this->columns : null,
            wheres: $this->wheres,
            actions: $this->actions,
            adapter: $this->adapterClass,
            context: $this->contextClass,
            allow: $this->allow?->payload(),
            with: $this->with,
        );
        $token = $constraint->token();
        $context = new Context(
            title: $this->title($definition),
            showUrl: $this->actions ? $this->operationUrl($definition, 'show', 'show', true) : null,
            editUrl: $this->actions ? $this->operationUrl($definition, 'edit', 'edit', true) : null,
            destroyUrl: $this->actions ? $this->destroyUrl($definition) : null,
            dataUrl: is_a($this->adapterClass, ServesRows::class, true) ? $this->rowsUrl($definition, $token) : null,
            inlineUrl: null,
        );

        return view('chikara::embed.listing', [
            'token' => $token,
            'adapter' => $this->adapterClass,
            ...$adapter->table($context),
        ])->render();
    }

    /**
     * Render the listing by calling toHtml().
     *
     * @return string Rendered HTML. Throws the same exceptions as toHtml().
     */
    public function __toString(): string
    {
        return $this->toHtml();
    }

    /**
     * Abort with 403 unless the Screen list gate passes, or an extra declaration was stored and the current user passes it.
     */
    private function authorizeList(): void
    {
        $gate = app(OperationGate::class);

        if ($this->allow === null) {
            $gate->authorizeDefinition($this->definition, 'list');

            return;
        }

        abort_unless($gate->allowsDefinition($this->definition, 'list') || $this->declaredAllows(), 403);
    }

    /**
     * Decide whether the current guard user passes the stored extra declaration.
     *
     * @return bool True when allowDeclared() accepts the stored method and lists.
     */
    private function declaredAllows(): bool
    {
        if (! $this->allow instanceof Allow) {
            return false;
        }

        $check = new class
        {
            use Allowable;
        };

        return $check->allowDeclared($this->allow->method->value, $this->allow->permissions, $this->allow->roles);
    }

    /**
     * Resolve the stored definition class from the container.
     *
     * @return EntityDefinition The container instance of the definition class.
     */
    private function definition(): EntityDefinition
    {
        $class = $this->definition;

        return app()->make($class);
    }

    /**
     * Return one operation URL when the gate allows it and the route exists.
     *
     * @param  EntityDefinition  $definition  Definition whose slug builds the route name.
     * @param  string  $action  Route suffix passed to namedUrl(), such as show or edit.
     * @param  string  $operation  Gate operation passed to allowsDefinition(), such as show or edit.
     * @param  bool  $id  True asks for the URL with the __ID__ placeholder. False asks for the URL with no parameters.
     * @return string|null The URL, or null when the gate refuses the operation or the route is not registered.
     */
    private function operationUrl(EntityDefinition $definition, string $action, string $operation, bool $id): ?string
    {
        if (! app(OperationGate::class)->allowsDefinition($this->definition, $operation)) {
            return null;
        }

        return $this->namedUrl($definition, $action, $id);
    }

    /**
     * Return the archive URL when soft delete is available, otherwise the delete URL.
     *
     * When the definition uses soft deletes and the gate allows softDelete, the soft-delete route is
     * returned if it exists. If that route is missing, or soft delete is not allowed, the delete route
     * is returned when the gate allows delete. Otherwise the result is null.
     *
     * @param  EntityDefinition  $definition  Definition whose soft-delete flag and slug are read.
     * @return string|null The URL with the __ID__ placeholder, or null when no destroy route is allowed and registered.
     */
    private function destroyUrl(EntityDefinition $definition): ?string
    {
        if ($definition->isSoftDelete() && app(OperationGate::class)->allowsDefinition($this->definition, 'softDelete')) {
            $soft = $this->namedUrl($definition, 'soft-delete', true);

            if ($soft !== null) {
                return $soft;
            }
        }

        if (! app(OperationGate::class)->allowsDefinition($this->definition, 'delete')) {
            return null;
        }

        return $this->namedUrl($definition, 'delete', true);
    }

    /**
     * Build one entity route when it is registered.
     *
     * The route name is chikara.{slug}.{action}. A missing route returns null instead of throwing.
     *
     * @param  EntityDefinition  $definition  Definition whose slug is the middle of the route name.
     * @param  string  $action  Route suffix, such as show, edit, delete, or soft-delete.
     * @param  bool  $id  True generates the route with the id placeholder __ID__. False generates it with no parameters.
     * @return string|null The URL, or null when the router does not have the name.
     */
    private function namedUrl(EntityDefinition $definition, string $action, bool $id): ?string
    {
        $name = 'chikara.'.$this->slug($definition).'.'.$action;

        if (! Route::has($name)) {
            return null;
        }

        return $id ? route($name, ['id' => '__ID__']) : route($name);
    }

    /**
     * Build the rows route URL that carries this listing's token.
     *
     * @param  EntityDefinition  $definition  Definition whose slug names the rows route.
     * @param  string  $token  Encrypted constraint placed in the _chikara_embed query parameter.
     * @return string The rows URL. Throws InvalidArgumentException when the rows route is not registered.
     */
    private function rowsUrl(EntityDefinition $definition, string $token): string
    {
        $name = 'chikara.'.$this->slug($definition).'.rows';

        if (! Route::has($name)) {
            throw new InvalidArgumentException($definition::class.' non ha la rotta delle righe.');
        }

        return route($name, [Constraint::QUERY => $token]);
    }

    /**
     * Return the plural label of the screen registered for this definition.
     *
     * @param  EntityDefinition  $definition  Definition whose class is looked up in the screen map.
     * @return string The screen plural, or an empty string when no screen is registered.
     */
    private function title(EntityDefinition $definition): string
    {
        $screen = Screens::forDefinition($definition::class);

        return $screen === null ? '' : app($screen)->plural();
    }

    /**
     * Return the definition slug used in route names.
     *
     * @param  EntityDefinition  $definition  Definition asked for its slug.
     * @return string The slug.
     */
    private function slug(EntityDefinition $definition): string
    {
        return $definition->slug();
    }
}
