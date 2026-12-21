<?php

namespace Chikara\Http\Controllers;

use Chikara\Actions\Action;
use Chikara\Actions\ActionGroup;
use Chikara\Embed\Allow;
use Chikara\Embed\Constraint;
use Chikara\Embed\Form;
use Chikara\Embed\Sign;
use Chikara\EntityDefinition;
use Chikara\Http\Entities\Screen;
use Chikara\Http\Lists\Context;
use Chikara\Http\Lists\EditsCells;
use Chikara\Http\Lists\Engine;
use Chikara\Http\Lists\ServesRows;
use Chikara\Support\Allowable;
use Chikara\Support\OperationGate;
use Chikara\Tables\Adapter;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use UnexpectedValueException;

/**
 * HTTP shared by every screen. The application controller names its Screen through entity().
 *
 * table() and rows() authorize list and delegate to the list engine. Application index controllers
 * write index() and Listing::of()->adapter()->forScreen() themselves.
 * inlineRecord() authorizes inline and, when the engine implements EditsCells, saves the cell.
 * listingContext() includes a URL only when that operation is allowed and the route exists, so the
 * button is absent without the permission. The in-list pencil requires inline and the inline route.
 * Destroy points at soft-delete when that is allowed and the model uses SoftDeletes, otherwise at
 * delete. indexHeading(), showHeading(), createHeading(), and editHeading() return the page-heading
 * ActionGroup already filled for that operation. Create, edit, show, and delete pages are not here:
 * the application controllers call authorizeOperation() and use the definition context.
 */
abstract class EntityController
{
    use Allowable;

    private ?Screen $screen = null;

    /**
     * Name the Screen this controller serves.
     *
     * @return class-string<Screen> The Screen class.
     */
    abstract protected function entity(): string;

    /**
     * Resolve the Screen once and keep it.
     *
     * @return Screen The Screen instance. Throws UnexpectedValueException when entity() does not implement Screen.
     */
    protected function screen(): Screen
    {
        if ($this->screen instanceof Screen) {
            return $this->screen;
        }

        $class = $this->entity();
        $screen = app()->make($class);

        if (! $screen instanceof Screen) {
            throw new UnexpectedValueException($class.' deve implementare '.Screen::class.'.');
        }

        return $this->screen = $screen;
    }

    /**
     * Abort with 403 unless the Screen allows the operation.
     *
     * Write operations (store, update, delete, softDelete) also accept a coherent form mark whose
     * allow lists the current user passes. GET pages ignore that mark and stay on the Screen gate.
     *
     * @param  string  $operation  Operation name passed to OperationGate, such as "list" or "update".
     */
    protected function authorizeOperation(string $operation): void
    {
        if (in_array($operation, ['store', 'update', 'delete', 'softDelete'], true)) {
            abort_unless($this->allowsWrite($operation), 403);

            return;
        }

        abort_unless($this->allows($operation), 403);
    }

    /**
     * Report whether the Screen allows the operation.
     *
     * @param  string  $operation  Operation name passed to OperationGate.
     * @return bool True when the gate allows it for the current user.
     */
    public function permitted(string $operation): bool
    {
        return $this->allows($operation);
    }

    /**
     * Ask OperationGate about this Screen and operation.
     *
     * @param  string  $operation  Operation name.
     * @return bool The gate answer.
     */
    protected function allows(string $operation): bool
    {
        return app(OperationGate::class)->allows($this->screen()::class, $operation);
    }

    /**
     * Authorize the rows endpoint.
     *
     * Without a listing token, or with a token that carries no allow, the Screen list gate is
     * required. A token with allow passes when that gate passes or the current user passes allow.
     * A bad token is 404.
     *
     * @param  Request  $request  Rows request that may carry _chikara_embed.
     */
    private function authorizeRows(Request $request): void
    {
        $token = $this->listingToken($request);

        if ($token === null) {
            $this->authorizeOperation('list');

            return;
        }

        $constraint = Constraint::decrypt($token);
        $definition = $this->screen()::definition();

        if (! is_string($definition) || $constraint->definition !== $definition) {
            abort(404);
        }

        if ($constraint->allow === null) {
            $this->authorizeOperation('list');

            return;
        }

        $allow = Allow::fromToken($constraint->allow);

        abort_unless($this->allows('list') || $this->declaredAllows($allow), 403);
    }

    /**
     * Authorize an inline cell save.
     *
     * Without a listing token the Screen inline gate is required. A token with allow passes when
     * that gate passes or the current user passes allow. Embed listings still leave inlineUrl null.
     *
     * @param  Request  $request  Inline request that may carry _chikara_embed.
     */
    private function authorizeInline(Request $request): void
    {
        $token = $this->listingToken($request);

        if ($token === null) {
            $this->authorizeOperation('inline');

            return;
        }

        $constraint = Constraint::decrypt($token);
        $definition = $this->screen()::definition();

        if (! is_string($definition) || $constraint->definition !== $definition) {
            abort(404);
        }

        if ($constraint->allow === null) {
            $this->authorizeOperation('inline');

            return;
        }

        $allow = Allow::fromToken($constraint->allow);

        abort_unless($this->allows('inline') || $this->declaredAllows($allow), 403);
    }

    /**
     * Decide a write operation, honoring a coherent form mark.
     *
     * @param  string  $operation  store, update, delete, or softDelete.
     * @return bool True when the Screen allows the operation, or the mark carries allow that the current user passes.
     */
    private function allowsWrite(string $operation): bool
    {
        $sign = Sign::fromRequest();

        if (! $sign instanceof Sign) {
            return $this->allows($operation);
        }

        $definition = $this->screen()::definition();

        if (! is_string($definition)) {
            abort(404);
        }

        $sign->assertFits($definition, $this->signOperation($operation), $this->signId($operation));

        return $this->allows($operation) || $this->declaredAllows($sign->allow);
    }

    /**
     * Decide whether the current guard user passes a stored embed declaration.
     *
     * @param  Allow|null  $allow  Declaration from a token or a form mark. Null is a denial.
     * @return bool True when allowDeclared() accepts the stored method and lists.
     */
    private function declaredAllows(?Allow $allow): bool
    {
        return $allow instanceof Allow
            && $this->allowDeclared($allow->method->value, $allow->permissions, $allow->roles);
    }

    /**
     * Map a write gate operation to the form-mark operation.
     *
     * @param  string  $operation  store, update, delete, or softDelete.
     * @return string create, update, or delete.
     */
    private function signOperation(string $operation): string
    {
        return match ($operation) {
            'store' => 'create',
            'update' => 'update',
            default => 'delete',
        };
    }

    /**
     * Record id expected on the form mark for this write.
     *
     * @param  string  $operation  store, update, delete, or softDelete.
     * @return string|null Null for store. The route id otherwise.
     */
    private function signId(string $operation): ?string
    {
        if ($operation === 'store') {
            return null;
        }

        $id = request()->route('id');

        return is_string($id) || is_int($id) ? (string) $id : null;
    }

    /**
     * Read the listing token from the query or the body.
     *
     * @param  Request  $request  Current request.
     * @return string|null The token, or null when the field is absent or empty.
     */
    private function listingToken(Request $request): ?string
    {
        $token = $request->query(Constraint::QUERY);

        if (! is_string($token) || $token === '') {
            $token = $request->input(Constraint::QUERY);
        }

        return is_string($token) && $token !== '' ? $token : null;
    }

    /**
     * Choose the list adapter used when the Screen has no listing() engine.
     *
     * An index controller may override it. The default is config("chikara.table").
     *
     * @return class-string<Adapter> The adapter class. Throws UnexpectedValueException when the config value is not an Adapter.
     */
    protected function tableAdapter(): string
    {
        $adapter = config('chikara.table');

        if (! is_string($adapter) || ! is_a($adapter, Adapter::class, true)) {
            throw new UnexpectedValueException('chikara.table deve essere un adapter di tabella.');
        }

        return $adapter;
    }

    /**
     * Build the list payload for a caller that already has header actions.
     *
     * @param  Action  ...$header  Header actions attached to the listing context.
     * @return array<string, mixed> The engine table payload. Requires list.
     */
    public function table(Action ...$header): array
    {
        $this->authorizeOperation('list');

        return $this->engine()->table($this->listingContext()->withHeader(...$header));
    }

    /**
     * Answer the rows endpoint.
     *
     * @param  Request  $request  Rows request. The listing context is stored on its attributes for the engine.
     * @return Responsable The engine JSON. Requires list. Returns 404 when the engine does not implement ServesRows.
     */
    public function rows(Request $request): Responsable
    {
        $this->authorizeRows($request);

        $listing = $this->engine();

        abort_unless($listing instanceof ServesRows, 404);

        $request->attributes->set(Context::class, $this->listingContext());

        return $listing->rows($request);
    }

    /**
     * Save one list cell.
     *
     * @param  Request  $request  Inline request, including the column and the value.
     * @param  string  $id  Primary key of the row, loaded through find() so the definition scope applies.
     * @return Responsable The engine response. Requires inline. Returns 404 when the engine does not implement EditsCells.
     */
    public function inlineRecord(Request $request, string $id): Responsable
    {
        $this->authorizeInline($request);

        $listing = $this->engine();

        abort_unless($listing instanceof EditsCells, 404);

        return $listing->saveCell($request, $this->find($id));
    }

    /**
     * Header actions added to the list page. The default is none.
     *
     * @return list<Action> Extra heading actions. indexHeading() puts them in the page group. Empty by default.
     */
    protected function headerActions(): array
    {
        return [];
    }

    /**
     * Build the list page heading actions.
     *
     * The group starts with headerActions(). Create is added when create is allowed and the route exists.
     *
     * @return ActionGroup The heading group. The caller may add or remove actions before the view renders it.
     */
    protected function indexHeading(): ActionGroup
    {
        $actions = (new ActionGroup)->add(...$this->headerActions());
        $createUrl = $this->allows('create') ? $this->screenUrl('create') : null;

        if (is_string($createUrl) && $createUrl !== '') {
            $actions->add(Action::create($createUrl));
        }

        return $actions;
    }

    /**
     * Build the detail page heading actions.
     *
     * @param  string  $id  Record id placed in the edit URL.
     * @return ActionGroup The heading group. Edit is present when edit is allowed and the route exists.
     */
    protected function showHeading(string $id): ActionGroup
    {
        $actions = new ActionGroup;
        $editUrl = $this->allows('edit') ? $this->screenUrl('edit', $id) : null;

        if (is_string($editUrl) && $editUrl !== '') {
            $actions->add(Action::edit($editUrl));
        }

        return $actions;
    }

    /**
     * Build the create page heading actions.
     *
     * @param  Form  $form  Screen form whose id and after-save choices the save action uses.
     * @return ActionGroup Cancel, when the index route exists, and save.
     */
    protected function createHeading(Form $form): ActionGroup
    {
        return $this->formHeading($form);
    }

    /**
     * Build the edit page heading actions.
     *
     * @param  Form  $form  Screen form whose id and after-save choices the save action uses.
     * @return ActionGroup Cancel, when the index route exists, and save.
     */
    protected function editHeading(Form $form): ActionGroup
    {
        return $this->formHeading($form);
    }

    /**
     * Build the heading actions shared by the create and edit pages.
     *
     * @param  Form  $form  Screen form whose id and after-save choices the save action uses.
     * @return ActionGroup Cancel, when the index route exists, and save.
     */
    private function formHeading(Form $form): ActionGroup
    {
        $actions = new ActionGroup;
        $cancelUrl = $this->screenUrl('index');

        if (is_string($cancelUrl) && $cancelUrl !== '') {
            $actions->add(Action::cancel($cancelUrl));
        }

        $choices = array_keys($form->returns());

        if ($choices !== []) {
            $actions->add(Action::save($form->id(), $choices));
        }

        return $actions;
    }

    /**
     * Load one row by primary key inside the definition scope.
     *
     * @param  string  $id  Primary key value.
     * @return Model The row. A screen with no definition is not scoped. A missing row raises the query's not-found exception.
     */
    protected function find(string $id): Model
    {
        $model = $this->newModel();
        $query = $model->newQuery();
        $this->screenDefinition()?->scopeRecords($query);

        return $query->where($model->getKeyName(), $id)->firstOrFail();
    }

    /**
     * Resolve the list engine.
     *
     * @return Engine The Screen listing() instance, or the definition adapter when listing() is null. Throws when the listing does not implement Engine or the Screen has no definition.
     */
    protected function engine(): Engine
    {
        $listing = $this->screen()::listing();

        if ($listing === null) {
            return $this->definitionEngine();
        }

        $engine = app($listing);

        if (! $engine instanceof Engine) {
            throw new UnexpectedValueException('The listing must implement '.Engine::class.'.');
        }

        return $engine;
    }

    /**
     * Open the configured table adapter for the Screen definition.
     *
     * @return Adapter The adapter bound to the definition. Throws when the Screen has no EntityDefinition.
     */
    private function definitionEngine(): Adapter
    {
        $class = $this->screen()::definition();

        if ($class === null || ! is_a($class, EntityDefinition::class, true)) {
            throw new UnexpectedValueException($this->screen()::class.' non indica una definizione.');
        }

        return Adapter::open(app()->make($class), $this->tableAdapter());
    }

    /**
     * Build the title and the URLs the list view may render.
     *
     * @return Context Plural title, and a URL for each operation that is both allowed and routed. dataUrl is the rows route when that route exists.
     */
    protected function listingContext(): Context
    {
        return new Context(
            title: $this->screen()->plural(),
            createUrl: $this->allows('create') ? $this->screenUrl('create') : null,
            showUrl: $this->allows('show') ? $this->screenUrl('show', true) : null,
            editUrl: $this->allows('edit') ? $this->screenUrl('edit', true) : null,
            destroyUrl: $this->filteredDestroyUrl(),
            dataUrl: $this->screenUrl('rows'),
            inlineUrl: $this->inlineUrl(),
        );
    }

    /**
     * Return the inline-edit URL when inline is allowed and the route exists.
     *
     * @return string|null The inline route with an __ID__ token, or null.
     */
    protected function inlineUrl(): ?string
    {
        $name = $this->routeName('inline');

        if (! $this->allows('inline') || ! Route::has($name)) {
            return null;
        }

        return route($name, ['id' => '__ID__']);
    }

    /**
     * Build one named route of this screen.
     *
     * @param  string  $action  Route suffix.
     * @return string chikara.{slug}.{action}.
     */
    protected function routeName(string $action): string
    {
        return 'chikara.'.$this->screen()::slug().'.'.$action;
    }

    /**
     * Return a route URL when the route exists.
     *
     * @param  string  $action  Route suffix.
     * @param  bool|string  $id  False omits the id. True appends an __ID__ token. A string is that record id.
     * @return string|null The URL, or null when the named route is not registered.
     */
    protected function screenUrl(string $action, bool|string $id = false): ?string
    {
        $name = $this->routeName($action);

        if (! Route::has($name)) {
            return null;
        }

        if ($id === false) {
            return route($name);
        }

        return route($name, ['id' => $id === true ? '__ID__' : $id]);
    }

    /**
     * Choose the destroy URL.
     *
     * @return string|null The soft-delete route when soft-delete is allowed and the model uses SoftDeletes. Otherwise the delete route when delete is allowed. Null when neither is available.
     */
    protected function filteredDestroyUrl(): ?string
    {
        if ($this->allows('softDelete') && $this->screenDefinition()?->isSoftDelete()) {
            return $this->screenUrl('soft-delete', true);
        }

        if (! $this->allows('delete')) {
            return null;
        }

        return $this->screenUrl('delete', true);
    }

    /**
     * Make an unsaved model of the Screen.
     *
     * @return Model A new instance of Screen::model().
     */
    protected function newModel(): Model
    {
        $class = $this->screen()::model();

        return new $class;
    }

    /**
     * Instantiate the Screen definition, when it has one.
     *
     * @return EntityDefinition|null The definition, or null when the Screen has none or the class is not an EntityDefinition.
     */
    private function screenDefinition(): ?EntityDefinition
    {
        $class = $this->screen()::definition();

        if (! is_string($class) || ! is_a($class, EntityDefinition::class, true)) {
            return null;
        }

        $definition = app()->make($class);

        return $definition instanceof EntityDefinition ? $definition : null;
    }
}
