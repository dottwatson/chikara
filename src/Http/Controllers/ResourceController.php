<?php

namespace Chikara\Http\Controllers;

use Chikara\Form\Field;
use Chikara\Form\Layout;
use Chikara\Support\Authorizes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

abstract class ResourceController
{
    protected string $slug;

    /** @var class-string<Model> */
    protected string $model;

    /** @var class-string */
    protected string $dataTable;

    protected string $singular;

    protected string $plural;

    public function __construct()
    {
        $this->initialize();
    }

    abstract protected function initialize(): void;

    /**
     * @return list<Field>
     */
    abstract protected function fields(): array;

    protected function layout(): ?string
    {
        return null;
    }

    protected function permission(): ?string
    {
        return null;
    }

    /**
     * @return array<string, ?string>
     */
    protected function abilities(): array
    {
        $ability = $this->permission();

        return [
            'list' => $ability,
            'create' => $ability,
            'update' => $ability,
            'delete' => $ability,
            'softDelete' => $ability,
            'show' => $ability,
        ];
    }

    /**
     * @return class-string<FormRequest>|null
     */
    protected function formRequest(): ?string
    {
        return null;
    }

    protected function query(): Builder
    {
        return $this->newModel()->newQuery();
    }

    public function list(): View
    {
        $this->authorizeOperation('list');

        $table = $this->makeDataTable();
        $columns = $this->tableColumns($table);

        return view('chikara::resource.index', [
            'title' => $this->plural,
            'columns' => $columns,
            'filters' => collect($table->filters())
                ->filter(fn (array $filter): bool => collect($columns)->contains('name', $filter['name']))
                ->values()
                ->all(),
            'dataUrl' => route($this->routeName('data')),
            'createUrl' => $this->allows('create') ? route($this->routeName('create')) : null,
            'showUrl' => $this->allows('show') ? route($this->routeName('show'), ['id' => '__ID__']) : null,
            'editUrl' => $this->allows('update') ? route($this->routeName('edit'), ['id' => '__ID__']) : null,
            'destroyUrl' => $this->allows('softDelete') && $this->usesSoftDeletes()
                ? route($this->routeName('softDelete'), ['id' => '__ID__'])
                : ($this->allows('delete') ? route($this->routeName('delete'), ['id' => '__ID__']) : null),
            'editors' => $this->inlineUrl() === null ? [] : $table->editors(),
            'editorAssets' => $this->inlineUrl() === null ? '' : $table->editorAssets(),
            'inlineUrl' => $this->inlineUrl(),
        ]);
    }

    public function data(): JsonResponse
    {
        $this->authorizeOperation('list');

        return $this->makeDataTable()->ajax();
    }

    public function create(): View
    {
        $this->authorizeOperation('create');

        $fields = $this->visibleFields();

        return view('chikara::resource.form', [
            'title' => __('chikara::chikara.create').' '.$this->singular,
            'model' => null,
            'fields' => $fields,
            'layout' => Layout::resolve($this->layout(), $fields),
            'action' => route($this->routeName('store')),
            'method' => 'POST',
            'cancelUrl' => route($this->routeName('list')),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeOperation('create');

        $model = $this->query()->create($this->validateForm($request));

        return $this->afterSave($request, $model, __('chikara::chikara.saved'));
    }

    public function show(string $id): View
    {
        $this->authorizeOperation('show');

        return view('chikara::resource.show', [
            'title' => $this->singular,
            'model' => $this->find($id),
            'fields' => $this->visibleFields(),
            'editUrl' => $this->allows('update') ? route($this->routeName('edit'), ['id' => $id]) : null,
            'backUrl' => route($this->routeName('list')),
        ]);
    }

    public function edit(string $id): View
    {
        $this->authorizeOperation('update');

        $fields = $this->visibleFields();

        return view('chikara::resource.form', [
            'title' => __('chikara::chikara.edit').' '.$this->singular,
            'model' => $this->find($id),
            'fields' => $fields,
            'layout' => Layout::resolve($this->layout(), $fields),
            'action' => route($this->routeName('update'), ['id' => $id]),
            'method' => 'PUT',
            'cancelUrl' => route($this->routeName('list')),
        ]);
    }

    public function inline(Request $request, string $id): JsonResponse
    {
        $this->authorizeOperation('update');

        $name = (string) $request->input('column');
        $table = $this->makeDataTable();
        $editor = collect($table->editors())->firstWhere('name', $name);

        abort_unless(is_array($editor), 404);

        $model = $this->find($id);
        abort_unless($model->isFillable($name), 404);

        $value = $request->input('value');
        $inline = $table->inlineEditor($name);

        if ($inline !== null) {
            $validated = Validator::make(
                ['value' => $value],
                ['value' => $inline->validate()],
            )->validate();

            $inline->save($model, $validated['value']);
        } else {
            if ($value === '') {
                $value = null;
            }

            $validated = Validator::make(
                ['value' => $value],
                ['value' => $this->inlineRules($editor)],
            )->validate();

            $model->update([$name => $validated['value']]);
        }

        $model->refresh();

        return response()->json([
            'data' => $table->inlinePayload($model, $name),
        ]);
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $this->authorizeOperation('update');

        $model = $this->find($id);
        $model->update($this->validateForm($request));

        return $this->afterSave($request, $model, __('chikara::chikara.saved'));
    }

    public function delete(string $id): RedirectResponse
    {
        $this->authorizeOperation('delete');

        $model = $this->find($id);

        if ($this->usesSoftDeletes()) {
            $model->forceDelete();
        } else {
            $model->delete();
        }

        return redirect()
            ->route($this->routeName('list'))
            ->with('status', __('chikara::chikara.deleted'));
    }

    public function softDelete(string $id): RedirectResponse
    {
        $this->authorizeOperation('softDelete');

        abort_unless($this->usesSoftDeletes(), 404);

        $this->find($id)->delete();

        return redirect()
            ->route($this->routeName('list'))
            ->with('status', __('chikara::chikara.deleted'));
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
        $class = $this->formRequest();

        if ($class === null) {
            return $request->only(array_map(fn (Field $field) => $field->name, $this->visibleFields()));
        }

        /** @var FormRequest $form */
        $form = $class::createFrom($request, new $class);
        $form->setContainer(app())->setRedirector(app('redirect'));
        $form->validateResolved();

        return $form->safe()->only(array_map(fn (Field $field) => $field->name, $this->visibleFields()));
    }

    protected function afterSave(Request $request, Model $model, string $status): RedirectResponse
    {
        $redirect = match ($request->input('after')) {
            'stay' => redirect()->route($this->routeName('edit'), ['id' => $model->getKey()]),
            'create' => redirect()->route($this->routeName('create')),
            default => redirect()->route($this->routeName('list')),
        };

        return $redirect->with('status', $status);
    }

    protected function authorizeOperation(string $operation): void
    {
        abort_unless($this->allows($operation), 403);
    }

    protected function allows(string $operation): bool
    {
        return Authorizes::can($this->abilities()[$operation] ?? null);
    }

    protected function makeDataTable(): object
    {
        return app($this->dataTable);
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function tableColumns(object $table): array
    {
        $columns = collect($table->columns())
            ->filter(fn (object $column): bool => $column->isAuthorized());

        return $columns
            ->map(function (object $column): array {
                $attributes = $column->toArray();
                $mapped = [
                    'data' => $attributes['data'],
                    'name' => $attributes['name'] ?? $attributes['data'],
                    'title' => $attributes['title'] ?? $attributes['data'],
                    'orderable' => (bool) ($attributes['orderable'] ?? true),
                    'searchable' => (bool) ($attributes['searchable'] ?? true),
                ];

                $class = trim((string) ($attributes['className'] ?? ''));

                if ($column->exportable === false) {
                    $class = trim($class.' chikara-no-export');
                }

                if ($column->printable === false) {
                    $class = trim($class.' chikara-no-print');
                }

                if ($class !== '') {
                    $mapped['className'] = $class;
                }

                if (isset($attributes['width']) && $attributes['width'] !== '') {
                    $mapped['width'] = $attributes['width'];
                }

                if (isset($attributes['responsivePriority'])) {
                    $mapped['responsivePriority'] = $attributes['responsivePriority'];
                }

                return $mapped;
            })
            ->values()
            ->all();
    }

    /**
     * @return list<Field>
     */
    protected function visibleFields(): array
    {
        return array_values(array_filter(
            $this->fields(),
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

    /**
     * @param  array{type: string, nullable: bool, max: ?int, options: list<array{value: string, label: string}>}  $editor
     * @return list<mixed>
     */
    protected function inlineRules(array $editor): array
    {
        $rules = match ($editor['type']) {
            'number' => ['numeric'],
            'date' => ['date_format:Y-m-d'],
            'datetime' => ['date'],
            'time' => ['date_format:H:i'],
            'boolean' => ['boolean'],
            'select' => [Rule::in(array_map(fn (array $option): string => $option['value'], $editor['options']))],
            default => ['string'],
        };

        if ($editor['nullable']) {
            array_unshift($rules, 'nullable');
        } else {
            array_unshift($rules, 'required');
        }

        if (in_array($editor['type'], ['text', 'textarea'], true) && is_int($editor['max'])) {
            $rules[] = 'max:'.$editor['max'];
        }

        return $rules;
    }

    protected function routeName(string $action): string
    {
        return 'chikara.'.$this->slug.'.'.$action;
    }

    protected function newModel(): Model
    {
        $class = $this->model;

        return new $class;
    }

    protected function usesSoftDeletes(): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive($this->newModel()), true);
    }
}
