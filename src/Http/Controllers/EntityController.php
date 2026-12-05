<?php

namespace Chikara\Http\Controllers;

use Chikara\Actions\EntityAction;
use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\EntityCreate;
use Chikara\EntityDefinition;
use Chikara\EntityUpdate;
use Chikara\Http\Entities\Screen;
use Chikara\Http\Lists\Context;
use Chikara\Http\Lists\EditsCells;
use Chikara\Http\Lists\Engine;
use Chikara\Http\Lists\ServesRows;
use Chikara\Support\Authorizes;
use Chikara\Tables\Adapter;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use UnexpectedValueException;

abstract class EntityController
{
    private ?Screen $screen = null;

    /**
     * @return class-string<Screen>
     */
    abstract protected function entity(): string;

    protected function screen(): Screen
    {
        if ($this->screen instanceof Screen) {
            return $this->screen;
        }

        $class = $this->entity();
        $screen = new $class;

        if (! $screen instanceof Screen) {
            throw new UnexpectedValueException($class.' deve implementare '.Screen::class.'.');
        }

        return $this->screen = $screen;
    }

    protected function authorizeOperation(string $operation): void
    {
        abort_unless($this->allows($operation), 403);
    }

    public function permitted(string $operation): bool
    {
        return $this->allows($operation);
    }

    protected function allows(string $operation): bool
    {
        $operations = $this->screen()::operations();

        if ($operations !== null && ! in_array($operation, $operations, true)) {
            return false;
        }

        return Authorizes::can($this->abilities()[$operation] ?? null);
    }

    /**
     * @return array<string, ?string>
     */
    protected function abilities(): array
    {
        $ability = $this->screen()::permission();

        return [
            'list' => $ability,
            'create' => $ability,
            'update' => $ability,
            'delete' => $ability,
            'softDelete' => $ability,
            'show' => $ability,
        ];
    }

    public function relations(Request $request, string $column): JsonResponse
    {
        abort_unless($this->allows('create') || $this->allows('update'), 403);

        $class = $this->screen()::definition();

        if ($class === null || ! is_a($class, EntityDefinition::class, true)) {
            abort(404);
        }

        $attribute = $this->searchableAttribute(new $class, $column);

        abort_unless($attribute instanceof EntityBlueprintAttribute, 404);

        $term = trim((string) $request->query('q', ''));

        if (mb_strlen($term) < 2) {
            $term = '';
        }

        return response()->json($attribute->field()->relationMatches($term));
    }

    private function searchableAttribute(EntityDefinition $definition, string $column): ?EntityBlueprintAttribute
    {
        $namespace = substr($definition::class, 0, (int) strrpos($definition::class, '\\'));

        $schemes = [];

        if (is_subclass_of($namespace.'\\Create', EntityCreate::class)) {
            $schemes[] = $definition->getCreateDefinition()->scheme();
        }

        if (is_subclass_of($namespace.'\\Update', EntityUpdate::class)) {
            $schemes[] = $definition->getEditDefinition()->scheme();
        }

        foreach ($schemes as $attributes) {
            foreach ($attributes as $attribute) {
                if ($attribute->name === $column && $attribute->field()->type() === 'relation_search') {
                    return $attribute;
                }
            }
        }

        return null;
    }

    public function index(): View|Responsable
    {
        $this->authorizeOperation('list');

        return $this->engine()->page(
            $this->listingContext()->withHeader(...$this->headerActions()),
        );
    }

    /**
     * Adapter della lista quando listing() è null. Il controller dell'indice lo sovrascrive.
     *
     * @return class-string<Adapter>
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
     * @return array<string, mixed>
     */
    public function table(EntityAction ...$header): array
    {
        $this->authorizeOperation('list');

        return $this->engine()->table($this->listingContext()->withHeader(...$header));
    }

    public function rows(Request $request): Responsable
    {
        $this->authorizeOperation('list');

        $listing = $this->engine();

        abort_unless($listing instanceof ServesRows, 404);

        $request->attributes->set(Context::class, $this->listingContext());

        return $listing->rows($request);
    }

    public function inlineRecord(Request $request, string $id): Responsable
    {
        $this->authorizeOperation('update');

        $listing = $this->engine();

        abort_unless($listing instanceof EditsCells, 404);

        return $listing->saveCell($request, $this->find($id));
    }

    /**
     * @return list<EntityAction>
     */
    protected function headerActions(): array
    {
        return [];
    }

    protected function find(string $id): Model
    {
        return $this->query()->where($this->newModel()->getKeyName(), $id)->firstOrFail();
    }

    protected function query(): Builder
    {
        return $this->alterQuery($this->newModel()->newQuery());
    }

    protected function alterQuery(Builder $query): Builder
    {
        return $query;
    }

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

    private function definitionEngine(): Adapter
    {
        $class = $this->screen()::definition();

        if ($class === null || ! is_a($class, EntityDefinition::class, true)) {
            throw new UnexpectedValueException($this->screen()::class.' non indica una definizione.');
        }

        return Adapter::open(new $class, $this->tableAdapter());
    }

    protected function listingContext(): Context
    {
        return new Context(
            title: $this->screen()->plural(),
            query: $this->query(),
            createUrl: $this->allows('create') ? $this->screenUrl('create') : null,
            showUrl: $this->allows('show') ? $this->screenUrl('show', true) : null,
            editUrl: $this->allows('update') ? $this->screenUrl('edit', true) : null,
            destroyUrl: $this->filteredDestroyUrl(),
            dataUrl: $this->screenUrl('rows'),
            inlineUrl: $this->inlineUrl(),
        );
    }

    protected function inlineUrl(): ?string
    {
        $name = $this->routeName('inline');

        if (! $this->allows('update') || ! Route::has($name)) {
            return null;
        }

        return route($name, ['id' => '__ID__']);
    }

    protected function routeName(string $action): string
    {
        return 'chikara.'.$this->screen()::slug().'.'.$action;
    }

    protected function screenUrl(string $action, bool $id = false): ?string
    {
        $name = $this->routeName($action);

        if (! Route::has($name)) {
            return null;
        }

        return $id
            ? route($name, ['id' => '__ID__'])
            : route($name);
    }

    protected function filteredDestroyUrl(): ?string
    {
        if ($this->allows('softDelete') && $this->usesSoftDeletes()) {
            return $this->screenUrl('soft-delete', true);
        }

        if (! $this->allows('delete')) {
            return null;
        }

        return $this->screenUrl('delete', true);
    }

    protected function newModel(): Model
    {
        $class = $this->screen()::model();

        return new $class;
    }

    protected function usesSoftDeletes(): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive($this->newModel()), true);
    }
}
