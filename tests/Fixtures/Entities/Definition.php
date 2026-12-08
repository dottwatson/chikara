<?php

namespace Chikara\Tests\Fixtures\Entities;

use Chikara\Entities\EntityBlueprint;
use Chikara\EntityDefinition;

class Definition extends EntityDefinition
{
    public static ?string $model = Widget::class;

    public static ?string $label = 'name';

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();
        $scheme->foreignId('widget_id')->belongsTo('widget', Widget::class);

        return $scheme;
    }
}
