<?php

namespace Chikara\Http\Screen;

use Chikara\Form\Field;
use Illuminate\Database\Eloquent\Model;

final class Form
{
    /**
     * @param  list<Field>  $fields
     * @param  list<list<list<list<Field>>>>|null  $layout
     */
    public function __construct(
        public string $title,
        public ?Model $model,
        public array $fields,
        public ?array $layout,
        public string $action,
        public string $method,
    ) {}
}
