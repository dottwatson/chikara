<?php

namespace Chikara\Http\Screen;

use Chikara\Form\Field;
use Illuminate\Database\Eloquent\Model;

final class Record
{
    /**
     * @param  list<Field>  $fields
     */
    public function __construct(
        public string $title,
        public Model $model,
        public array $fields,
    ) {}
}
