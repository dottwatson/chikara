<?php

namespace Chikara\Tests;

use Chikara\Actions\Action;
use Chikara\Actions\ActionGroup;
use Chikara\Actions\ActionLayout;
use Chikara\DataTables\DatatablesAdapter;
use Chikara\Http\Lists\Context;
use Chikara\Tests\Fixtures\TablePlugins\ActionNoteTable;
use Chikara\Tests\Fixtures\TablePlugins\CustomActionNoteTable;
use Chikara\Tests\Fixtures\TablePlugins\Note;
use Chikara\Tests\Fixtures\TablePlugins\NoteDefinition;
use Chikara\Tests\Fixtures\TablePlugins\NoteIndex;
use Chikara\Tests\Fixtures\TablePlugins\NoteTable;
use Chikara\Tests\Fixtures\TablePlugins\PagingTable;
use Chikara\Tests\Fixtures\TablePlugins\RecordingActionNoteTable;
use Chikara\Tests\Fixtures\TablePlugins\RemovingPrintNoteTable;
use Chikara\Tests\Fixtures\TablePlugins\ScrollTable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Yajra\DataTables\DataTablesServiceProvider;

class TablePluginsTest extends TestCase
{
    /**
     * @param  Application  $app
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            ...parent::getPackageProviders($app),
            DataTablesServiceProvider::class,
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/login', fn () => 'login')->name('chikara.login');

        Schema::create('plugin_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        NoteIndex::$plugins = null;
        NoteIndex::$export = true;
        NoteIndex::$settings = [];
        NoteIndex::$rowActions = null;
        NoteIndex::$declareColumns = false;
        RecordingActionNoteTable::$called = false;
    }

    public function test_a_list_keeps_filters_columns_export_and_bottom_paging(): void
    {
        Note::query()->create(['name' => 'Ada']);
        Note::query()->create(['name' => 'Bea']);

        $payload = $this->rows(new NoteTable, [
            'columns' => [
                $this->requestColumn(control: [
                    'search' => ['value' => 'Ada', 'logic' => 'contains'],
                ]),
            ],
        ]);
        $table = $this->presented(new NoteTable);

        $this->assertSame(['Ada'], array_column($payload['data'], 'name'));
        $this->assertSame(['name'], array_column($table['filters'], 'name'));
        $this->assertTrue($table['export']);
        $this->assertTrue($table['colvis']);
        $this->assertSame('bottom', $table['paging']);
        $this->assertSame(['scroll' => false, 'compact' => false], $table['settings']);
        $this->assertStringContainsString('data-chikara-export="1"', $table['html']);
        $this->assertStringNotContainsString('data-chikara-scroll="1"', $table['html']);
        $this->assertStringNotContainsString('data-chikara-compact="1"', $table['html']);
        $this->assertStringNotContainsString('data-chikara-colvis="0"', $table['html']);
        $this->assertStringContainsString('data-chikara-paging="bottom"', $table['html']);
    }

    public function test_an_index_plugin_list_turns_off_the_plugins_it_omits(): void
    {
        Note::query()->create(['name' => 'Ada']);
        Note::query()->create(['name' => 'Bea']);
        NoteIndex::$plugins = ['export'];
        NoteIndex::$export = true;
        $table = new NoteTable;
        $table->forIndex(new NoteIndex(new NoteDefinition));

        $payload = $this->rows($table, [
            'columns' => [
                $this->requestColumn(control: [
                    'search' => ['value' => 'Ada', 'logic' => 'contains'],
                ]),
            ],
        ]);
        $names = array_column($payload['data'], 'name');
        sort($names);
        $presented = $this->presented($table);

        $this->assertSame(['Ada', 'Bea'], $names);
        $this->assertSame([], $presented['filters']);
        $this->assertTrue($presented['export']);
        $this->assertFalse($presented['colvis']);
        $this->assertStringContainsString('data-chikara-colvis="0"', $presented['html']);
        $this->assertStringContainsString('data-chikara-filters=\'[]\'', $presented['html']);
    }

    public function test_an_unknown_plugin_name_leaves_the_known_plugins_on(): void
    {
        NoteIndex::$plugins = ['filters', 'columns', 'export', 'sparkle'];
        NoteIndex::$export = true;
        $table = new NoteTable;
        $table->forIndex(new NoteIndex(new NoteDefinition));

        $presented = $this->presented($table);

        $this->assertSame(['name'], array_column($presented['filters'], 'name'));
        $this->assertTrue($presented['export']);
        $this->assertTrue($presented['colvis']);
    }

    public function test_an_empty_plugin_list_turns_the_known_plugins_off(): void
    {
        NoteIndex::$plugins = [];
        NoteIndex::$export = true;
        $table = new NoteTable;
        $table->forIndex(new NoteIndex(new NoteDefinition));

        $presented = $this->presented($table);

        $this->assertSame([], $presented['filters']);
        $this->assertFalse($presented['export']);
        $this->assertFalse($presented['colvis']);
        $this->assertStringNotContainsString('data-chikara-export', $presented['html']);
    }

    public function test_can_export_hides_the_buttons_while_the_export_plugin_stays_on(): void
    {
        NoteIndex::$plugins = null;
        NoteIndex::$export = false;
        $table = new NoteTable;
        $table->forIndex(new NoteIndex(new NoteDefinition));

        $presented = $this->presented($table);

        $this->assertFalse($presented['export']);
        $this->assertTrue($presented['colvis']);
        $this->assertSame(['name'], array_column($presented['filters'], 'name'));
    }

    public function test_global_search_still_limits_rows_when_filters_are_off(): void
    {
        Note::query()->create(['name' => 'Ada']);
        Note::query()->create(['name' => 'Bea']);
        NoteIndex::$plugins = ['columns', 'export'];
        $table = new NoteTable;
        $table->forIndex(new NoteIndex(new NoteDefinition));

        $payload = $this->rows($table, [
            'search' => ['value' => 'Ada', 'regex' => 'false'],
            'columns' => [
                $this->requestColumn(searchable: true),
            ],
        ]);

        $this->assertSame(['Ada'], array_column($payload['data'], 'name'));
    }

    public function test_paging_both_reaches_the_page_and_an_unknown_setting_is_ignored(): void
    {
        NoteIndex::$plugins = null;
        NoteIndex::$settings = [
            'paging' => 'both',
            'dom' => 't',
        ];
        $table = new NoteTable;
        $table->forIndex(new NoteIndex(new NoteDefinition));

        $presented = $this->presented($table);

        $this->assertSame('both', $presented['paging']);
        $this->assertStringContainsString('data-chikara-paging="both"', $presented['html']);
    }

    public function test_index_paging_overrides_the_adapter_setting(): void
    {
        NoteIndex::$plugins = null;
        NoteIndex::$settings = [];
        $table = new PagingTable;
        $table->forIndex(new NoteIndex(new NoteDefinition));

        $this->assertSame('top', $this->presented($table)['paging']);

        NoteIndex::$settings = ['paging' => 'both'];
        $table->forIndex(new NoteIndex(new NoteDefinition));

        $this->assertSame('both', $this->presented($table)['paging']);
    }

    public function test_scroll_and_compact_settings_mark_the_table(): void
    {
        NoteIndex::$plugins = null;
        NoteIndex::$settings = [
            'scroll' => true,
            'compact' => true,
        ];
        $table = new NoteTable;
        $table->forIndex(new NoteIndex(new NoteDefinition));

        $presented = $this->presented($table);

        $this->assertSame(['scroll' => true, 'compact' => true], $presented['settings']);
        $this->assertStringContainsString('data-chikara-scroll="1"', $presented['html']);
        $this->assertStringContainsString('data-chikara-compact="1"', $presented['html']);
    }

    public function test_a_rejected_scroll_or_compact_value_leaves_the_table_paged(): void
    {
        NoteIndex::$plugins = null;
        NoteIndex::$settings = [
            'scroll' => 1,
            'compact' => 'true',
        ];
        $table = new NoteTable;
        $table->forIndex(new NoteIndex(new NoteDefinition));

        $presented = $this->presented($table);

        $this->assertSame(['scroll' => false, 'compact' => false], $presented['settings']);
        $this->assertStringNotContainsString('data-chikara-scroll="1"', $presented['html']);
        $this->assertStringNotContainsString('data-chikara-compact="1"', $presented['html']);
    }

    public function test_view_options_hide_scroll_and_compact_when_settings_turn_them_on(): void
    {
        NoteIndex::$plugins = null;
        NoteIndex::$settings = [
            'scroll' => true,
            'compact' => true,
        ];
        $table = new NoteTable;
        $table->forIndex(new NoteIndex(new NoteDefinition));
        $context = new Context('Note', null, null, null, '/rows', null);

        $html = $table->page($context)->with([
            'scroll' => false,
            'compact' => false,
        ])->render();

        $this->assertStringNotContainsString('data-chikara-scroll="1"', $html);
        $this->assertStringNotContainsString('data-chikara-compact="1"', $html);
    }

    public function test_view_options_show_scroll_and_compact_when_settings_leave_them_off(): void
    {
        NoteIndex::$plugins = null;
        NoteIndex::$settings = [];
        $table = new NoteTable;
        $table->forIndex(new NoteIndex(new NoteDefinition));
        $context = new Context('Note', null, null, null, '/rows', null);

        $html = $table->page($context)->with([
            'scroll' => true,
            'compact' => true,
        ])->render();

        $this->assertStringContainsString('data-chikara-scroll="1"', $html);
        $this->assertStringContainsString('data-chikara-compact="1"', $html);
    }

    public function test_index_actions_head_puts_the_column_first_and_an_unknown_value_is_ignored(): void
    {
        NoteIndex::$declareColumns = true;
        NoteIndex::$settings = ['actions' => 'head'];
        $table = new ActionNoteTable;
        $table->forIndex(new NoteIndex(new NoteDefinition));
        $head = $table->table(new Context(
            'Note',
            '/show/__ID__',
            '/edit/__ID__',
            '/delete/__ID__',
            '/rows',
            null,
        ));

        $this->assertSame('actions', $head['columns'][0]['name']);

        NoteIndex::$settings = ['actions' => 'start'];
        $table->forIndex(new NoteIndex(new NoteDefinition));
        $tail = $table->table(new Context(
            'Note',
            '/show/__ID__',
            '/edit/__ID__',
            '/delete/__ID__',
            '/rows',
            null,
        ));

        $this->assertSame('name', $tail['columns'][0]['name']);
        $this->assertSame('actions', $tail['columns'][array_key_last($tail['columns'])]['name']);
    }

    public function test_index_scroll_and_compact_override_the_adapter_settings(): void
    {
        NoteIndex::$plugins = null;
        NoteIndex::$settings = [];
        $table = new ScrollTable;
        $table->forIndex(new NoteIndex(new NoteDefinition));

        $this->assertSame(['scroll' => true, 'compact' => false], $this->presented($table)['settings']);

        NoteIndex::$settings = [
            'scroll' => false,
            'compact' => true,
        ];
        $table->forIndex(new NoteIndex(new NoteDefinition));

        $presented = $this->presented($table);

        $this->assertSame(['scroll' => false, 'compact' => true], $presented['settings']);
        $this->assertStringNotContainsString('data-chikara-scroll="1"', $presented['html']);
        $this->assertStringContainsString('data-chikara-compact="1"', $presented['html']);
    }

    public function test_an_index_plugin_list_replaces_the_adapter_list(): void
    {
        NoteIndex::$plugins = ['export'];
        NoteIndex::$export = true;
        $table = new PagingTable;
        $table->forIndex(new NoteIndex(new NoteDefinition));

        $presented = $this->presented($table);

        $this->assertTrue($presented['export']);
        $this->assertFalse($presented['colvis']);
        $this->assertSame([], $presented['filters']);
    }

    public function test_adapter_plugins_apply_when_the_index_returns_null(): void
    {
        NoteIndex::$plugins = null;
        NoteIndex::$export = true;
        $table = new PagingTable;
        $table->forIndex(new NoteIndex(new NoteDefinition));

        $presented = $this->presented($table);

        $this->assertSame([], $presented['filters']);
        $this->assertFalse($presented['export']);
        $this->assertTrue($presented['colvis']);
    }

    public function test_an_index_changes_the_row_actions_and_leaves_create_off_the_table(): void
    {
        Note::query()->create(['name' => 'Ada']);
        NoteIndex::$declareColumns = true;
        NoteIndex::$rowActions = function (ActionGroup $actions): void {
            $actions->layout(ActionLayout::Group);
            $actions->remove('delete');
            $actions->add(
                (new Action)->name('print')->label('Stampa')->icon('printer')->url('/stampa/__ID__'),
            );
        };
        $table = new ActionNoteTable;
        $table->forIndex(new NoteIndex(new NoteDefinition));
        $payload = $table->table(new Context(
            'Note',
            '/show/__ID__',
            '/edit/__ID__',
            '/delete/__ID__',
            '/rows',
            null,
        ));
        $rows = $this->rows($table, []);
        $html = (string) ($rows['data'][0]['actions'] ?? '');

        $this->assertStringContainsString('btn-group', $html);
        $this->assertStringContainsString('href="/show/1"', $html);
        $this->assertStringContainsString('href="/edit/1"', $html);
        $this->assertStringContainsString('href="/stampa/1"', $html);
        $this->assertStringNotContainsString('data-chikara-delete', $html);
        $this->assertArrayNotHasKey('headerActions', $payload);
        $this->assertArrayNotHasKey('createUrl', $payload);
    }

    public function test_hidden_row_actions_skip_the_index_hook_and_the_column(): void
    {
        $called = false;
        NoteIndex::$declareColumns = true;
        NoteIndex::$rowActions = function () use (&$called): void {
            $called = true;
        };
        $table = new ActionNoteTable;
        $table->forIndex(new NoteIndex(new NoteDefinition));
        $table->useRowActions(false);
        $payload = $table->table(new Context(
            'Note',
            '/show/__ID__',
            '/edit/__ID__',
            '/delete/__ID__',
            '/rows',
            null,
        ));

        $this->assertFalse($called);
        $this->assertFalse(collect($payload['columns'])->contains('name', 'actions'));
    }

    public function test_hidden_row_actions_skip_the_adapter_hook(): void
    {
        NoteIndex::$declareColumns = true;
        $table = new RecordingActionNoteTable;
        $table->forIndex(new NoteIndex(new NoteDefinition));
        $table->useRowActions(false);
        $payload = $table->table(new Context(
            'Note',
            '/show/__ID__',
            '/edit/__ID__',
            '/delete/__ID__',
            '/rows',
            null,
        ));

        $this->assertFalse(RecordingActionNoteTable::$called);
        $this->assertFalse(collect($payload['columns'])->contains('name', 'actions'));
    }

    public function test_default_datatables_row_actions_keep_the_current_buttons(): void
    {
        Note::query()->create(['name' => 'Ada']);
        NoteIndex::$declareColumns = true;
        $table = new ActionNoteTable;
        $table->forIndex(new NoteIndex(new NoteDefinition));
        $table->table(new Context(
            'Note',
            '/show/__ID__',
            '/edit/__ID__',
            '/delete/__ID__',
            '/rows',
            null,
        ));
        $rows = $this->rows($table, []);
        $html = (string) ($rows['data'][0]['actions'] ?? '');

        $this->assertStringContainsString('gap-1', $html);
        $this->assertStringContainsString('btn btn-sm btn-outline-secondary', $html);
        $this->assertStringContainsString('ti ti-eye', $html);
        $this->assertStringContainsString('ti ti-pencil', $html);
        $this->assertStringContainsString('ti ti-trash', $html);
        $this->assertStringContainsString('href="/show/1"', $html);
        $this->assertStringContainsString('href="/edit/1"', $html);
        $this->assertStringContainsString('btn btn-sm btn-outline-danger', $html);
        $this->assertStringContainsString('data-chikara-delete', $html);
    }

    public function test_an_adapter_changes_the_row_actions_layout_and_list(): void
    {
        Note::query()->create(['name' => 'Ada']);
        NoteIndex::$declareColumns = true;
        $table = new CustomActionNoteTable;
        $table->forIndex(new NoteIndex(new NoteDefinition));
        $table->table(new Context(
            'Note',
            '/show/__ID__',
            '/edit/__ID__',
            '/delete/__ID__',
            '/rows',
            null,
        ));
        $rows = $this->rows($table, []);
        $html = (string) ($rows['data'][0]['actions'] ?? '');

        $this->assertStringContainsString('btn-group', $html);
        $this->assertStringContainsString('href="/copia/1"', $html);
        $this->assertStringContainsString('href="/show/1"', $html);
        $this->assertStringContainsString('href="/edit/1"', $html);
        $this->assertStringNotContainsString('data-chikara-delete', $html);
        $this->assertTrue(strpos($html, 'href="/copia/1"') < strpos($html, 'href="/show/1"'));
    }

    public function test_the_adapter_row_actions_hook_runs_after_the_index_hook(): void
    {
        Note::query()->create(['name' => 'Ada']);
        NoteIndex::$declareColumns = true;
        NoteIndex::$rowActions = function (ActionGroup $actions): void {
            $actions->add(
                (new Action)->name('print')->label('Stampa')->icon('printer')->url('/stampa/__ID__'),
            );
        };
        $table = new RemovingPrintNoteTable;
        $table->forIndex(new NoteIndex(new NoteDefinition));
        $table->table(new Context(
            'Note',
            '/show/__ID__',
            '/edit/__ID__',
            '/delete/__ID__',
            '/rows',
            null,
        ));
        $rows = $this->rows($table, []);
        $html = (string) ($rows['data'][0]['actions'] ?? '');

        $this->assertStringContainsString('href="/show/1"', $html);
        $this->assertStringNotContainsString('href="/stampa/1"', $html);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function rows(DatatablesAdapter $table, array $extra): array
    {
        $payload = array_replace_recursive([
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'search' => ['value' => '', 'regex' => 'false'],
            'columns' => [
                $this->requestColumn(),
            ],
        ], $extra);
        $request = Request::create('/rows', 'POST', $payload);

        return $table->rows($request)->toResponse($request)->getData(true);
    }

    /**
     * @return array<string, mixed>
     */
    private function presented(DatatablesAdapter $table): array
    {
        $context = new Context('Note', null, null, null, '/rows', null);
        $payload = $table->table($context);
        $payload['html'] = $table->page($context)->render();

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $control
     * @return array<string, mixed>
     */
    private function requestColumn(bool $searchable = false, array $control = []): array
    {
        $column = [
            'data' => 'name',
            'name' => 'name',
            'searchable' => $searchable ? 'true' : 'false',
            'orderable' => 'true',
            'search' => ['value' => '', 'regex' => 'false'],
        ];

        if ($control !== []) {
            $column['columnControl'] = $control;
        }

        return $column;
    }
}

namespace Chikara\Tests\Fixtures\TablePlugins;

use Chikara\Actions\Action;
use Chikara\Actions\ActionGroup;
use Chikara\Actions\ActionLayout;
use Chikara\DataTables\DatatablesAdapter;
use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\Filters;
use Chikara\Entities\Listing;
use Chikara\EntityDefinition;
use Chikara\EntityIndex;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Note extends Model
{
    protected $table = 'plugin_notes';

    protected $guarded = [];

    public $timestamps = false;
}

class NoteDefinition extends EntityDefinition
{
    public static ?string $model = Note::class;

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();
        $scheme->string('name');

        return $scheme;
    }

    public function slug(): string
    {
        return 'plugin-notes';
    }
}

class NoteIndex extends EntityIndex
{
    /** @var list<string>|null */
    public static ?array $plugins = null;

    public static bool $export = true;

    /** @var array<string, mixed> */
    public static array $settings = [];

    /** @var (Closure(ActionGroup): void)|null */
    public static ?Closure $rowActions = null;

    public static bool $declareColumns = false;

    public function scheme(Listing $list): void
    {
        if (self::$declareColumns) {
            $list->column('name');
        }
    }

    public function order(Listing $list): void
    {
        if (self::$declareColumns) {
            $list->order('name');
        }
    }

    public function filters(Filters $filters): void {}

    public function query(Builder $query): void {}

    public function plugins(): ?array
    {
        return self::$plugins;
    }

    public function settings(): array
    {
        return self::$settings;
    }

    public function canExport(?Authenticatable $user): bool
    {
        return self::$export;
    }

    public function rowActions(ActionGroup $actions, ?object $row = null): void
    {
        if (self::$rowActions instanceof Closure) {
            (self::$rowActions)($actions);
        }
    }
}

class NoteTable extends DatatablesAdapter
{
    public function query(): Builder
    {
        return Note::query();
    }

    public function columns(): array
    {
        return [
            $this->column('name', [
                'label' => 'Nome',
                'filter' => ['type' => 'text'],
            ]),
        ];
    }
}

class ActionNoteTable extends DatatablesAdapter
{
    public function query(): Builder
    {
        return Note::query();
    }
}

class CustomActionNoteTable extends ActionNoteTable
{
    protected function rowActions(ActionGroup $actions, ?object $row = null): void
    {
        $actions->layout(ActionLayout::Group);
        $actions->remove('delete');
        $actions->prepend(
            (new Action)->name('copy')->label('Copia')->icon('copy')->url('/copia/__ID__'),
        );
    }
}

class RemovingPrintNoteTable extends ActionNoteTable
{
    protected function rowActions(ActionGroup $actions, ?object $row = null): void
    {
        $actions->remove('print');
    }
}

class RecordingActionNoteTable extends ActionNoteTable
{
    public static bool $called = false;

    protected function rowActions(ActionGroup $actions, ?object $row = null): void
    {
        self::$called = true;
    }
}

class PagingTable extends NoteTable
{
    public function plugins(): ?array
    {
        return ['columns'];
    }

    public function settings(): array
    {
        return ['paging' => 'top'];
    }
}

class ScrollTable extends NoteTable
{
    public function settings(): array
    {
        return [
            'scroll' => true,
            'compact' => false,
        ];
    }
}
