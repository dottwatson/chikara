<?php

namespace Chikara\Tests\Fixtures\Entities;

use Chikara\Http\Entities\EntityScreen;
use Chikara\Tests\Support\AllowsAllOperations;

class WidgetEntity extends EntityScreen
{
    use AllowsAllOperations;

    public static function slug(): string
    {
        return 'widgets';
    }

    public static function model(): string
    {
        return Widget::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return Definition::class;
    }

    public function singular(): string
    {
        return 'Widget';
    }

    public function plural(): string
    {
        return 'Widgets';
    }
}
