<?php

namespace Chikara\Entities;

use Illuminate\Database\Eloquent\Model;

final class Form
{
    /**
     * @param  list<EntityBlueprintAttribute>  $attributes
     * @param  array<string, string>  $returns
     */
    public function __construct(
        public FormOperation $operation,
        public string $action,
        public string $method,
        public array $attributes,
        public ?FormLayout $layout = null,
        public ?Model $model = null,
        public array $returns = [],
        public string $view = 'chikara::form',
    ) {}

    public function enctype(): ?string
    {
        foreach ($this->attributes as $attribute) {
            if ($attribute->field()->type() === 'file') {
                return 'multipart/form-data';
            }
        }

        return null;
    }

    public function fieldView(EntityBlueprintAttribute $attribute): string
    {
        return $attribute->field()->view();
    }

    public function tree(): FormLayout
    {
        $layout = $this->layout ?? FormLayout::build(...array_map(
            fn (EntityBlueprintAttribute $attribute): string => $attribute->name,
            array_values($this->attributes),
        ));

        return $layout->placed($this->attributes);
    }
}
