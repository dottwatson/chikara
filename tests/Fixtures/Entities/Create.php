<?php

namespace Chikara\Tests\Fixtures\Entities;

use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\EntityCreate;
use Illuminate\Support\HtmlString;

class Create extends EntityCreate
{
    /**
     * @return list<EntityBlueprintAttribute>
     */
    public function scheme(): array
    {
        $scheme = $this->definition()->scheme();

        $scheme->attribute('widget_id')->field('relation_search')
            ->setting('label', 'name')
            ->setting('text', function (Widget $widget): HtmlString|string {
                if ($widget->name === 'Safe') {
                    return new HtmlString('<span class="text-danger">'.e($widget->name).'</span>');
                }

                return (string) $widget->name;
            });

        return $scheme->all();
    }
}
