<?php

namespace Chikara\Tests;

use Chikara\DataTables\DatatablesAdapter;
use Chikara\Tables\Adapter;
use Chikara\Tables\StaticAdapter;
use PHPUnit\Framework\TestCase;

class AdapterCatalogTest extends TestCase
{
    public function test_datatables_lists_filters_columns_export_and_paging(): void
    {
        $this->assertSame([
            'filters' => true,
            'columns' => true,
            'export' => true,
        ], DatatablesAdapter::availablePlugins());
        $this->assertSame([
            'paging' => [
                'default' => 'bottom',
                'values' => ['bottom', 'top', 'both'],
            ],
            'scroll' => [
                'default' => false,
                'values' => [false, true],
            ],
            'compact' => [
                'default' => false,
                'values' => [false, true],
            ],
            'actions' => [
                'default' => 'tail',
                'values' => ['tail', 'head'],
            ],
        ], DatatablesAdapter::availableSettings());
    }

    public function test_the_base_adapter_lists_no_plugins_or_settings(): void
    {
        $this->assertSame([], Adapter::availablePlugins());
        $this->assertSame([], Adapter::availableSettings());
    }

    public function test_the_static_table_lists_no_plugins_and_the_actions_setting(): void
    {
        $this->assertSame([], StaticAdapter::availablePlugins());
        $this->assertSame([
            'actions' => [
                'default' => 'tail',
                'values' => ['tail', 'head'],
            ],
        ], StaticAdapter::availableSettings());
    }
}
