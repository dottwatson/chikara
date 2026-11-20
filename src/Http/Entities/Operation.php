<?php

namespace Chikara\Http\Entities;

use Chikara\Actions\EntityAction;
use Chikara\Form\Field;
use Chikara\Form\Layout;
use Chikara\Http\Lists\Context;
use Chikara\Http\Lists\EditsCells;
use Chikara\Http\Lists\Engine;
use Chikara\Http\Lists\ServesRows;
use Chikara\Http\Screen\Form;
use Chikara\Http\Screen\Record;
use Chikara\Support\Authorizes;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use UnexpectedValueException;

abstract class Operation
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

    public function form(?string $id = null): Form
    {
        if ($id === null) {
            $this->authorizeOperation('create');

            $fields = $this->visibleFields();

            return new Form(
                title: __('chikara::chikara.create').' '.$this->screen()->singular(),
                model: null,
                fields: $fields,
                layout: Layout::resolve($this->screen()->layout(), $fields),
                action: route($this->routeName('store')),
                method: 'POST',
            );
        }

        $this->authorizeOperation('update');

        $fields = $this->visibleFields();

        return new Form(
            title: __('chikara::chikara.edit').' '.$this->screen()->singular(),
            model: $this->find($id),
            fields: $fields,
            layout: Layout::resolve($this->screen()->layout(), $fields),
            action: route($this->routeName('update'), ['id' => $id]),
            method: 'PUT',
        );
    }

    public function record(string $id): Record
    {
        $this->authorizeOperation('show');

        return new Record(
            title: $this->screen()->singular(),
            model: $this->find($id),
            fields: $this->visibleFields(),
        );
    }

    public function storeRecord(Request $request): RedirectResponse
    {
        $this->authorizeOperation('create');

        $model = $this->query()->create($this->validateForm($request));
        $this->saved($request, $model);

        return $this->afterSave($request, $model, __('chikara::chikara.saved'));
    }

    public function updateRecord(Request $request, string $id): RedirectResponse
    {
        $this->authorizeOperation('update');

        $model = $this->find($id);
        $model->update($this->validateForm($request));
        $this->saved($request, $model);

        return $this->afterSave($request, $model, __('chikara::chikara.saved'));
    }

    public function inlineRecord(Request $request, string $id): Responsable
    {
        $this->authorizeOperation('update');

        $listing = $this->engine();

        abort_unless($listing instanceof EditsCells, 404);

        return $listing->saveCell($request, $this->find($id));
    }

    public function deleteRecord(Request $request, string $id): RedirectResponse
    {
        $this->authorizeOperation('delete');

        $model = $this->find($id);
        $this->deleting($model);

        if ($this->usesSoftDeletes()) {
            $model->forceDelete();
        } else {
            $model->delete();
        }

        return $this->redirectAway($request, __('chikara::chikara.deleted'));
    }

    public function softDeleteRecord(Request $request, string $id): RedirectResponse
    {
        $this->authorizeOperation('softDelete');

        abort_unless($this->usesSoftDeletes(), 404);

        $model = $this->find($id);
        $this->deleting($model);
        $model->delete();

        return $this->redirectAway($request, __('chikara::chikara.deleted'));
    }

    public function formPayload(?string $id = null): JsonResponse
    {
        $form = $this->form($id);

        return response()->json([
            'title' => $form->title,
            'action' => $form->action,
            'method' => $form->method,
            'fields' => array_map(
                fn (Field $field): array => $this->fieldPayload($field, $form->model),
                $form->fields,
            ),
        ]);
    }

    public function recordPayload(string $id): JsonResponse
    {
        $record = $this->record($id);

        return response()->json([
            'title' => $record->title,
            'id' => $record->model->getKey(),
            'fields' => array_map(
                fn (Field $field): array => $this->fieldPayload($field, $record->model),
                $record->fields,
            ),
        ]);
    }

    /**
     * @param  list<Field>  $fields
     * @return list<Field>
     */
    protected function alterFields(array $fields): array
    {
        return $fields;
    }

    protected function alterQuery(Builder $query): Builder
    {
        return $query;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected function alterAttributes(array $attributes): array
    {
        return $attributes;
    }

    protected function saved(Request $request, Model $model): void {}

    protected function deleting(Model $model): void {}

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

    /**
     * @return array<string, mixed>
     */
    protected function validateForm(Request $request): array
    {
        $class = $this->screen()::formRequest();
        $names = array_map(fn (Field $field) => $field->name, $this->visibleFields());

        if ($class === null) {
            return $this->alterAttributes($request->only($names));
        }

        /** @var FormRequest $form */
        $form = $class::createFrom($request, new $class);
        $form->setContainer(app())->setRedirector(app('redirect'));
        $form->validateResolved();

        return $this->alterAttributes($form->safe()->only($names));
    }

    protected function afterSave(Request $request, Model $model, string $status): RedirectResponse
    {
        $choice = (string) $request->input('after', 'index');

        if (! in_array($choice, ['index', 'stay', 'create'], true)) {
            $choice = 'index';
        }

        if ($choice === 'stay' && ! $this->allows('update')) {
            $choice = 'index';
        }

        if ($choice === 'create' && ! $this->allows('create')) {
            $choice = 'index';
        }

        $target = $request->input('return_'.$choice, $request->input('return'));

        abort_unless(is_string($target) && $target !== '', 422);

        $target = str_replace('__ID__', rawurlencode((string) $model->getKey()), $target);

        abort_unless($this->isInternalReturn($request, $target), 422);

        return redirect()->to($target)->with('status', $status);
    }

    protected function redirectAway(Request $request, string $status): RedirectResponse
    {
        $target = $request->input('return');

        if (is_string($target) && $target !== '') {
            abort_unless($this->isInternalReturn($request, $target), 422);

            return redirect()->to($target)->with('status', $status);
        }

        $previous = url()->previous();

        abort_unless(
            $this->isInternalReturn($request, $previous) && $previous !== $request->fullUrl(),
            422,
        );

        return redirect()->to($previous)->with('status', $status);
    }

    protected function query(): Builder
    {
        return $this->alterQuery($this->newModel()->newQuery());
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

    protected function engine(): Engine
    {
        $listing = app($this->screen()::listing());

        if (! $listing instanceof Engine) {
            throw new UnexpectedValueException('The listing must implement '.Engine::class.'.');
        }

        return $listing;
    }

    protected function listingContext(): Context
    {
        return new Context(
            title: $this->screen()->plural(),
            query: $this->query(),
            createUrl: $this->allows('create') ? $this->screenUrl('view.create') : null,
            showUrl: $this->allows('show') ? $this->screenUrl('view.show', true) : null,
            editUrl: $this->allows('update') ? $this->screenUrl('view.edit', true) : null,
            destroyUrl: $this->filteredDestroyUrl(),
            dataUrl: $this->screenUrl('list'),
            inlineUrl: $this->inlineUrl(),
        );
    }

    /**
     * @return list<Field>
     */
    protected function visibleFields(): array
    {
        return array_values(array_filter(
            $this->alterFields($this->screen()->fields()),
            fn (Field $field) => Authorizes::can($field->ability),
        ));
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

    /**
     * @return array{name: string, label: string, type: string, required: bool, options: array<int|string, string>, value: mixed}
     */
    protected function fieldPayload(Field $field, ?Model $model): array
    {
        return [
            'name' => $field->name,
            'label' => $field->label,
            'type' => $field->type,
            'required' => $field->required,
            'options' => $field->options,
            'value' => $model?->{$field->name},
        ];
    }

    protected function isInternalReturn(Request $request, string $target): bool
    {
        $target = str_replace('__ID__', '0', $target);
        $origin = $request->getSchemeAndHttpHost();

        return $target === $origin || str_starts_with($target, $origin.'/');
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
