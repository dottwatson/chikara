<?php

namespace Chikara;

use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\Entities\FormLayout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

abstract class EntityContext
{
    public function __construct(protected EntityDefinition $definition) {}

    public function definition(): EntityDefinition
    {
        return $this->definition;
    }

    /**
     * @return class-string<Model>
     */
    public function getModel(): string
    {
        return $this->definition->getModel();
    }

    protected function singular(): string
    {
        $singular = $this->definition::$singular;

        if (! is_string($singular) || $singular === '') {
            throw new InvalidArgumentException('singular mancante.');
        }

        return $singular;
    }

    protected function routeName(string $action): string
    {
        return 'chikara.'.$this->routeSlug().'.'.$action;
    }

    protected function routeSlug(): string
    {
        $route = $this->definition::$route;

        if (! is_string($route) || $route === '') {
            throw new InvalidArgumentException('route mancante.');
        }

        return $route;
    }

    protected function newModel(): Model
    {
        $class = $this->getModel();

        return new $class;
    }

    protected function find(string $id): Model
    {
        $model = $this->newModel();

        return $model->newQuery()->where($model->getKeyName(), $id)->firstOrFail();
    }

    protected function guardReturn(Request $request): void
    {
        $target = $request->input('return');

        if (! is_string($target) || $target === '') {
            return;
        }

        abort_unless($this->isInternalReturn($request, $target), 422);
    }

    protected function redirectTo(Request $request, string $status, ?Model $model = null): RedirectResponse
    {
        $target = $request->input('return');

        if (is_string($target) && $target !== '') {
            if ($model instanceof Model) {
                $target = str_replace('__ID__', rawurlencode((string) $model->getKey()), $target);
            }

            abort_unless($this->isInternalReturn($request, $target), 422);

            return redirect()->to($target)->with('status', $status);
        }

        return redirect()->route($this->routeName('index'))->with('status', $status);
    }

    protected function isInternalReturn(Request $request, string $target): bool
    {
        $target = str_replace('__ID__', '0', $target);
        $origin = $request->getSchemeAndHttpHost();

        return $target === $origin || str_starts_with($target, $origin.'/');
    }

    public function layout(): ?FormLayout
    {
        return null;
    }

    protected function formView(): string
    {
        return 'chikara::form';
    }

    /**
     * @param  array<array-key, EntityBlueprintAttribute>  $attributes
     * @return list<EntityBlueprintAttribute>
     */
    protected function formAttributes(array $attributes): array
    {
        return array_values(array_filter(
            $attributes,
            fn (EntityBlueprintAttribute $attribute): bool => $attribute->onForm,
        ));
    }

    /**
     * @param  list<EntityBlueprintAttribute>  $attributes
     * @return list<EntityBlueprintAttribute>
     */
    protected function withRelationUrls(array $attributes): array
    {
        foreach ($attributes as $attribute) {
            $field = $attribute->field();

            if (is_string($attribute->relatedModel)) {
                $field->setting('url', route('chikara.relations', [
                    'screen' => $this->routeSlug(),
                    'column' => $attribute->name,
                ]));
            }
        }

        return $attributes;
    }

    /**
     * @param  list<EntityBlueprintAttribute>  $attributes
     * @return array<string, mixed>
     */
    protected function validateAttributes(Request $request, array $attributes): array
    {
        $rules = [];

        foreach ($attributes as $attribute) {
            if (! $attribute->manageable) {
                continue;
            }

            $rules[$attribute->name] = $attribute->rules();

            foreach ($attribute->itemRules() as $key => $itemRules) {
                $rules[$key] = $itemRules;
            }
        }

        return validator($request->all(), $rules)->validate();
    }
}
