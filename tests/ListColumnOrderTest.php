<?php

namespace Chikara\Tests;

use Chikara\Entities\Column;
use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\Filters;
use Chikara\Entities\Listing;
use Chikara\EntityDefinition;
use Chikara\EntityIndex;
use Chikara\EntityList;
use Chikara\Tests\Fixtures\User;
use Illuminate\Database\Eloquent\Builder;

class ListColumnOrderTest extends TestCase
{
    public function test_index_list_returns_custom_and_scheme_columns_in_mixed_order(): void
    {
        $blueprint = new EntityBlueprint;
        $blueprint->string('status');
        $blueprint->dateTime('published_at');

        $definition = new ColumnOrderProbeDefinition($blueprint);
        $index = new ColumnOrderProbeIndex($definition);
        $list = EntityList::fromIndex($index);

        $this->assertSame(
            ['cover', 'title', 'status', 'published_at'],
            array_column($list->columns(), 'name'),
        );
    }
}

class ColumnOrderProbeDefinition extends EntityDefinition
{
    public static ?string $model = User::class;

    public function __construct(private EntityBlueprint $blueprint) {}

    public function scheme(): EntityBlueprint
    {
        return $this->blueprint;
    }
}

class ColumnOrderProbeIndex extends EntityIndex
{
    public function scheme(Listing $list): void
    {
        $list->addColumn(Column::custom('cover')->label('Cover'));
        $list->addColumn(Column::custom('title')->label('Titolo'));
    }

    public function order(Listing $list): void
    {
        $list->order('cover', 'title', 'status', 'published_at');
    }

    public function filters(Filters $filters): void {}

    public function query(Builder $query): void {}
}
