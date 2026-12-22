<?php

namespace Chikara\Embed;

use BadMethodCallException;
use Chikara\EntityContext;
use Chikara\EntityCreate;
use Chikara\EntityDefinition;
use Chikara\EntityDelete;
use Chikara\EntityEdit;
use Chikara\EntityShow;
use Chikara\Support\Allowable;
use Chikara\Support\OperationGate;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;

/**
 * HTML embed of one entity operation.
 *
 * create(), update(), delete(), and show() bind a definition class, and the last three also bind a
 * record id. The factories reject a definition that does not provide the operation. refresh()
 * returns a copy that tells the form or delete embed which selector to refresh. toHtml()
 * authorizes the operation and renders the matching embed view. show has no refresh().
 * allowAny(), allowAll(), allowUntil(), and isSuperadmin() add an extra Allowable check in OR
 * with the Screen gate. Create, update, and delete put a signed mark on the form so later writes
 * can honor that declaration. with() stores a JSON-safe bag that toHtml() injects into the
 * operation context, and that the form Sign restores on persist. forScreen() renders the same
 * operation as the Screen page: no mark, no fragment, and show includes the attachment boards.
 * A Screen POST without a Sign sees an empty getWith() bag. Show embed has no Sign, so the bag
 * is available only during that render.
 */
final class Form implements Htmlable
{
    private ?string $refresh = null;

    private ?Allow $allow = null;

    /** @var array<string, mixed> */
    private array $with = [];

    private bool $screen = false;

    private ?\Chikara\Entities\Form $entityForm = null;

    /**
     * Store the operation, the definition class, and the optional record id.
     *
     * The constructor is private. The factories and make() are the only callers. refresh starts null.
     *
     * @param  string  $operation  Operation name: create, update, delete, or show.
     * @param  class-string<EntityDefinition>  $definition  Definition class the embed resolves from the container.
     * @param  string|null  $id  Record id for update, delete, and show. Null for create. Defaults to null.
     * @return void
     */
    private function __construct(
        private string $operation,
        private string $definition,
        private ?string $id = null,
    ) {}

    /**
     * Start a create embed and require the definition to provide create.
     *
     * @param  class-string<EntityDefinition>  $definition  Definition class. A class that is not an EntityDefinition throws InvalidArgumentException from make(). A definition without create throws InvalidArgumentException from context().
     * @return self The create embed.
     */
    public static function create(string $definition): self
    {
        $form = self::make('create', $definition);
        $form->context();

        return $form;
    }

    /**
     * Start an update embed for one record and require the definition to provide update.
     *
     * @param  class-string<EntityDefinition>  $definition  Definition class. A class that is not an EntityDefinition throws InvalidArgumentException.
     * @param  string|int  $id  Record id. An int is stored as its decimal string. A definition without update throws InvalidArgumentException.
     * @return self The update embed.
     */
    public static function update(string $definition, string|int $id): self
    {
        $form = self::make('update', $definition, $id);
        $form->context();

        return $form;
    }

    /**
     * Start a delete embed for one record and require the definition to provide delete.
     *
     * @param  class-string<EntityDefinition>  $definition  Definition class. A class that is not an EntityDefinition throws InvalidArgumentException.
     * @param  string|int  $id  Record id. An int is stored as its decimal string. A definition without delete throws InvalidArgumentException.
     * @return self The delete embed.
     */
    public static function delete(string $definition, string|int $id): self
    {
        $form = self::make('delete', $definition, $id);
        $form->context();

        return $form;
    }

    /**
     * Start a show embed for one record and require the definition to provide show.
     *
     * @param  class-string<EntityDefinition>  $definition  Definition class. A class that is not an EntityDefinition throws InvalidArgumentException.
     * @param  string|int  $id  Record id. An int is stored as its decimal string. A definition without show throws InvalidArgumentException.
     * @return self The show embed.
     */
    public static function show(string $definition, string|int $id): self
    {
        $form = self::make('show', $definition, $id);
        $form->context();

        return $form;
    }

    /**
     * Return a copy that refreshes a selector after the embed is submitted.
     *
     * Show throws BadMethodCallException. A selector that contains a newline or a carriage return
     * throws InvalidArgumentException. The receiver is left unchanged.
     *
     * @param  string  $selector  CSS selector stored for the embed view. The default is an empty string, and that empty string is still sent in the fragment metadata.
     * @return self The cloned embed.
     */
    public function refresh(string $selector = ''): self
    {
        if ($this->operation === 'show') {
            throw new BadMethodCallException('Lo show non ha refresh().');
        }

        if (str_contains($selector, "\n") || str_contains($selector, "\r")) {
            throw new InvalidArgumentException('Il selettore non è valido.');
        }

        $form = clone $this;
        $form->refresh = $selector;

        return $form;
    }

    /**
     * Accept an extra allowAny() check in addition to the Screen operation gate.
     *
     * The last extra declaration replaces the previous one. A string becomes a one-item list.
     * At least one usable name is required. Names are not checked against the permission store.
     *
     * @param  string|array<mixed>|null  $permissions  Permission names, or null. Defaults to null.
     * @param  string|array<mixed>|null  $roles  Role names, or null. Defaults to null.
     * @return self This embed.
     */
    public function allowAny(string|array|null $permissions = null, string|array|null $roles = null): static
    {
        $this->allow = Allow::any($permissions, $roles);

        return $this;
    }

    /**
     * Accept an extra allowAll() check in addition to the Screen operation gate.
     *
     * The last extra declaration replaces the previous one. A string becomes a one-item list.
     * At least one usable name is required. Names are not checked against the permission store.
     *
     * @param  string|array<mixed>|null  $permissions  Permission names, or null. Defaults to null.
     * @param  string|array<mixed>|null  $roles  Role names, or null. Defaults to null.
     * @return self This embed.
     */
    public function allowAll(string|array|null $permissions = null, string|array|null $roles = null): static
    {
        $this->allow = Allow::all($permissions, $roles);

        return $this;
    }

    /**
     * Accept an extra allowUntil() check in addition to the Screen operation gate.
     *
     * The last extra declaration replaces the previous one. At least one usable name is required,
     * so an empty allowUntil() cannot open the embed to a guest.
     *
     * @param  string|array<mixed>|null  $permissions  Permission names, or null. Defaults to null.
     * @param  string|array<mixed>|null  $roles  Role names, or null. Defaults to null.
     * @return self This embed.
     */
    public function allowUntil(string|array|null $permissions = null, string|array|null $roles = null): static
    {
        $this->allow = Allow::until($permissions, $roles);

        return $this;
    }

    /**
     * Accept an extra isSuperadmin() check in addition to the Screen operation gate.
     *
     * The last extra declaration replaces the previous one.
     *
     * @return self This embed.
     */
    public function isSuperadmin(): static
    {
        $this->allow = Allow::superadmin();

        return $this;
    }

    /**
     * Store a JSON-safe bag that Create, Edit, Delete, and Show can read with getWith().
     *
     * A second call merges keys. The later value wins on the same key. Objects, resources, and
     * closures are rejected. The cached form is dropped so the next render reads the bag.
     *
     * @param  array<mixed>  $data  Associative bag of scalars, null, and nested arrays.
     * @return self This embed.
     */
    public function with(array $data): static
    {
        $this->with = Bag::merge($this->with, $data);
        $this->entityForm = null;

        return $this;
    }

    /**
     * Render this operation as the Screen page body.
     *
     * The signed mark, the fragment fields, and any extra allow declaration are left off. Create
     * and update post to the Screen store and update routes and then redirect. Show prints the
     * read-only fields and the attachment boards. Delete stays an embed: the Screen has no delete
     * page.
     *
     * @return self This embed.
     */
    public function forScreen(): self
    {
        if ($this->operation === 'delete') {
            throw new BadMethodCallException('Il delete non ha forScreen().');
        }

        $this->screen = true;
        $this->allow = null;
        $this->refresh = null;

        return $this;
    }

    /**
     * Return the HTML id of the Screen form.
     *
     * Heading save buttons use this id in the form attribute. Show and delete have no form id.
     *
     * @return string The id written on the rendered form.
     */
    public function id(): string
    {
        $form = $this->entityForm();

        return 'chikara-form-'.substr(sha1($form->action.'|'.$form->method), 0, 8);
    }

    /**
     * Return the URLs the Screen form can send the user back to.
     *
     * @return array<string, string> Present keys among index, stay, and create.
     */
    public function returns(): array
    {
        return $this->entityForm()->returns;
    }

    /**
     * Return the row loaded for update or show.
     *
     * Create has no row. The same model instance is reused when the form is rendered.
     *
     * @return Model|null The loaded row, or null on create.
     */
    public function record(): ?Model
    {
        if ($this->operation === 'create' || $this->operation === 'delete') {
            return null;
        }

        if ($this->operation === 'show') {
            return $this->find($this->definition());
        }

        return $this->entityForm()->model;
    }

    /**
     * Restore the extra declaration from a verified form mark.
     *
     * @param  Allow|null  $allow  Lists from the mark, or null to leave allow absent.
     * @return self This embed.
     */
    public function restoreAllow(?Allow $allow): self
    {
        $this->allow = $allow;

        return $this;
    }

    /**
     * Restore the with() bag from a verified form mark.
     *
     * @param  array<string, mixed>  $with  Bag from the mark. An empty array leaves getWith() empty.
     * @return self This embed.
     */
    public function restoreWith(array $with): self
    {
        $this->with = $with;
        $this->entityForm = null;

        return $this;
    }

    /**
     * Authorize the operation and render its embed view.
     *
     * The gate operation is edit when this embed is an update, and the stored operation otherwise.
     * Without an extra declaration, OperationGate aborts with 403 when the operation is refused. With a declaration,
     * the operation gate or the stored Allowable check must pass. create and update render the Screen form
     * after forScreen(), otherwise the form embed. delete renders the delete embed, and show renders the
     * show embed. Any other stored operation throws InvalidArgumentException.
     *
     * @return string Rendered HTML.
     */
    public function toHtml(): string
    {
        $this->authorizeEmbed();

        $definition = $this->definition();

        return match ($this->operation) {
            'create', 'update' => $this->renderForm($this->entityForm()),
            'delete' => $this->renderDelete($definition),
            'show' => $this->renderShow($definition),
            default => throw new InvalidArgumentException('Operazione sconosciuta.'),
        };
    }

    /**
     * Render the embed by calling toHtml().
     *
     * @return string Rendered HTML. Throws the same exceptions as toHtml().
     */
    public function __toString(): string
    {
        return $this->toHtml();
    }

    /**
     * Build an embed after checking that the definition class is an EntityDefinition.
     *
     * @param  string  $operation  Operation stored on the embed.
     * @param  class-string<EntityDefinition>  $definition  Class name. Throws InvalidArgumentException when it is not EntityDefinition or a subclass.
     * @param  string|int|null  $id  Record id cast to string, or null. Defaults to null.
     * @return self The new embed, before the factory calls context().
     */
    private static function make(string $operation, string $definition, string|int|null $id = null): self
    {
        if (! is_a($definition, EntityDefinition::class, true)) {
            throw new InvalidArgumentException($definition.' non è una definizione.');
        }

        return new self($operation, $definition, $id === null ? null : (string) $id);
    }

    /**
     * Return the operation name passed to the authorization gate.
     *
     * @return string edit when the embed operation is update, otherwise the stored operation.
     */
    private function gateOperation(): string
    {
        return $this->operation === 'update' ? 'edit' : $this->operation;
    }

    /**
     * Abort with 403 unless the Screen operation gate passes, or an extra declaration was stored and the current user passes it.
     */
    private function authorizeEmbed(): void
    {
        $gate = app(OperationGate::class);
        $operation = $this->gateOperation();

        if ($this->allow === null) {
            $gate->authorizeDefinition($this->definition, $operation);

            return;
        }

        abort_unless($gate->allowsDefinition($this->definition, $operation) || $this->declaredAllows(), 403);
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
     * Build the signed mark placed on create, update, and delete embeds.
     *
     * @return string The encrypted mark.
     */
    private function sign(): string
    {
        return (new Sign(
            definition: $this->definition,
            operation: $this->operation,
            id: $this->id,
            allow: $this->allow,
            with: $this->with,
        ))->token();
    }

    /**
     * Resolve the operation context, which also checks that the definition provides it.
     *
     * create, update, delete, and show each return that operation's context. The factories call this
     * and discard the result so a missing operation fails before the embed is returned. Any other
     * operation throws InvalidArgumentException.
     *
     * @return EntityContext The create, edit, delete, or show context.
     */
    private function context(): EntityContext
    {
        $definition = $this->definition();

        $context = match ($this->operation) {
            'create' => $this->createContext($definition),
            'update' => $this->updateContext($definition),
            'delete' => $this->deleteContext($definition),
            'show' => $this->showContext($definition),
            default => throw new InvalidArgumentException('Operazione sconosciuta.'),
        };

        $context->useWith($this->with);

        return $context;
    }

    /**
     * Render the form embed view.
     *
     * @param  \Chikara\Entities\Form  $form  Form built by the create or edit context.
     * @return string HTML from chikara::embed.screen-form on a Screen page, otherwise chikara::embed.form with the fragment metadata.
     */
    private function renderForm(\Chikara\Entities\Form $form): string
    {
        if ($this->screen) {
            return view('chikara::embed.screen-form', [
                'form' => $form,
                'id' => $this->id(),
                'cancelUrl' => $form->returns['index'] ?? null,
            ])->render();
        }

        $sign = $this->sign();
        $this->bindRelationUrls($form, $sign);
        Sign::hold($sign);

        try {
            return view('chikara::embed.form', [
                'form' => $form,
                'fragment' => $this->fragmentMeta(),
                'embed' => $sign,
            ])->render();
        } finally {
            Sign::hold(null);
        }
    }

    /**
     * Render the delete embed view.
     *
     * The form action is the entity delete route including the stored id. A missing route throws
     * InvalidArgumentException from route().
     *
     * @param  EntityDefinition  $definition  Definition whose slug names the route.
     * @return string HTML from chikara::embed.delete, including the fragment metadata.
     */
    private function renderDelete(EntityDefinition $definition): string
    {
        return view('chikara::embed.delete', [
            'action' => $this->route($definition, 'delete', true),
            'fragment' => $this->fragmentMeta(),
            'embed' => $this->sign(),
        ])->render();
    }

    /**
     * Point relation fields at the held form mark.
     *
     * @param  \Chikara\Entities\Form  $form  Form whose relation fields receive the query mark.
     * @param  string  $sign  Encrypted mark appended to each relation URL.
     */
    private function bindRelationUrls(\Chikara\Entities\Form $form, string $sign): void
    {
        foreach ($form->attributes as $attribute) {
            if (! is_string($attribute->relatedModel)) {
                continue;
            }

            $url = $attribute->field()->relationUrl();
            $attribute->field()->setting('url', $url.(str_contains($url, '?') ? '&' : '?').http_build_query([Sign::FIELD => $sign]));
        }
    }

    /**
     * Render the show embed view for the stored id.
     *
     * @param  EntityDefinition  $definition  Definition used to find the model and to build the show fields.
     * @return string HTML from chikara::embed.show. find() throws when no row has the stored id.
     */
    private function renderShow(EntityDefinition $definition): string
    {
        $model = $this->find($definition);
        $show = $this->showContext($definition);
        $show->useWith($this->with);

        return view('chikara::embed.show', [
            'model' => $model,
            'fields' => $show->fields(),
            'boards' => $this->screen ? $show->boards($model) : [],
            'screen' => $this->screen,
        ])->render();
    }

    /**
     * Build the create or update form once and reuse it.
     *
     * @return \Chikara\Entities\Form The form built by the create or edit context.
     */
    private function entityForm(): \Chikara\Entities\Form
    {
        if ($this->entityForm instanceof \Chikara\Entities\Form) {
            return $this->entityForm;
        }

        $definition = $this->definition();

        $this->entityForm = match ($this->operation) {
            'create' => $this->createContext($definition)->buildForm(),
            'update' => $this->updateContext($definition)->buildForm((string) $this->id),
            default => throw new BadMethodCallException('Questa operazione non ha un form.'),
        };

        return $this->entityForm;
    }

    /**
     * Return the refresh metadata for the form and delete embeds.
     *
     * @return array<string, string> An empty array when refresh() was not called. Otherwise the single key refresh mapped to the selector, including when the selector is empty.
     */
    private function fragmentMeta(): array
    {
        if ($this->refresh === null) {
            return [];
        }

        return ['refresh' => $this->refresh];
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
     * Return the definition's create context.
     *
     * @param  EntityDefinition  $definition  Definition asked for its create operation.
     * @return EntityCreate The create context. An InvalidArgumentException from the definition is replaced by one that names the missing create operation, with the original as its previous exception.
     */
    private function createContext(EntityDefinition $definition): EntityCreate
    {
        try {
            $create = $definition->getCreateDefinition();
            $create->useWith($this->with);

            return $create;
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException($definition::class.' non ha l\'operazione create.', previous: $exception);
        }
    }

    /**
     * Return the definition's edit context.
     *
     * @param  EntityDefinition  $definition  Definition asked for its edit operation.
     * @return EntityEdit The edit context. An InvalidArgumentException from the definition is replaced by one that names the missing update operation, with the original as its previous exception.
     */
    private function updateContext(EntityDefinition $definition): EntityEdit
    {
        try {
            $edit = $definition->getEditDefinition();
            $edit->useWith($this->with);

            return $edit;
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException($definition::class.' non ha l\'operazione update.', previous: $exception);
        }
    }

    /**
     * Return the definition's delete context.
     *
     * @param  EntityDefinition  $definition  Definition asked for its delete operation.
     * @return EntityDelete The delete context. An InvalidArgumentException from the definition is replaced by one that names the missing delete operation, with the original as its previous exception.
     */
    private function deleteContext(EntityDefinition $definition): EntityDelete
    {
        try {
            $delete = $definition->getDeleteDefinition();
            $delete->useWith($this->with);

            return $delete;
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException($definition::class.' non ha l\'operazione delete.', previous: $exception);
        }
    }

    /**
     * Return the definition's show context.
     *
     * @param  EntityDefinition  $definition  Definition asked for its show operation.
     * @return EntityShow The show context. An InvalidArgumentException from the definition is replaced by one that names the missing show operation, with the original as its previous exception.
     */
    private function showContext(EntityDefinition $definition): EntityShow
    {
        try {
            $show = $definition->getShowDefinition();
            $show->useWith($this->with);

            return $show;
        } catch (InvalidArgumentException $exception) {
            throw new InvalidArgumentException($definition::class.' non ha l\'operazione show.', previous: $exception);
        }
    }

    /**
     * Load the model row for the stored id.
     *
     * The query is a new query for the definition model, passed through scopeRecords(), then
     * constrained to the model key.
     *
     * @param  EntityDefinition  $definition  Definition whose model and record scope are used.
     * @return Model The matching row. firstOrFail() throws when the id matches no row.
     */
    private function find(EntityDefinition $definition): Model
    {
        $class = $definition->getModel();
        $model = new $class;
        $query = $model->newQuery();
        $definition->scopeRecords($query);

        return $query->where($model->getKeyName(), $this->id)->firstOrFail();
    }

    /**
     * Build a named entity route, optionally including the stored id.
     *
     * The route name is chikara.{slug}.{action}. A name the router does not have throws
     * InvalidArgumentException.
     *
     * @param  EntityDefinition  $definition  Definition whose slug is the middle of the route name.
     * @param  string  $action  Route suffix, such as delete.
     * @param  bool  $id  True generates the route with the stored id. False generates it with no parameters.
     * @return string The generated URL.
     */
    private function route(EntityDefinition $definition, string $action, bool $id): string
    {
        $name = 'chikara.'.$definition->slug().'.'.$action;

        if (! Route::has($name)) {
            throw new InvalidArgumentException($definition::class.' non ha la rotta '.$action.'.');
        }

        return $id
            ? route($name, ['id' => $this->id])
            : route($name);
    }
}
