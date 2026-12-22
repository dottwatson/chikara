<?php

namespace Chikara\Tests;

use Chikara\DataTables\DatatablesAdapter;
use Chikara\Embed\Constraint;
use Chikara\Embed\Listing;
use Chikara\Http\Lists\Context;
use Chikara\Tables\Adapter;
use Chikara\Tables\StaticAdapter;
use Chikara\Tests\Fixtures\RowActions\HeadNoteTable;
use Chikara\Tests\Fixtures\RowActions\HeadStaticAdapter;
use Chikara\Tests\Fixtures\RowActions\Note;
use Chikara\Tests\Fixtures\RowActions\NoteDefinition;
use Chikara\Tests\Fixtures\RowActions\NoteIndex;
use Chikara\Tests\Fixtures\RowActions\NoteTable;
use Chikara\Tests\Fixtures\RowActions\PerRowIndex;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Yajra\DataTables\DataTablesServiceProvider;

class RowActionOptionsTest extends TestCase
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

        Schema::create('row_action_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        NoteIndex::$calls = [];
        NoteIndex::$settings = [];
        PerRowIndex::$calls = [];
        PerRowIndex::$hideAll = false;
        PerRowIndex::$hideNamed = null;
    }

    public function test_default_static_row_actions_rebuild_the_group_for_each_record_and_keep_the_end_column(): void
    {
        $ada = Note::query()->create(['name' => 'Ada']);

        $adapter = Adapter::open(new NoteDefinition, StaticAdapter::class);
        $adapter->forIndex(new NoteIndex(new NoteDefinition));
        $payload = $adapter->table($this->context());
        $html = $adapter->page($this->context())->render();

        $this->assertTrue($payload['actions']);
        $this->assertFalse($payload['actionsAtStart']);
        $this->assertNotSame([], NoteIndex::$calls);
        $this->assertSame([$ada->id], array_values(array_unique(array_column(NoteIndex::$calls, 'row'))));
        $this->assertStringContainsString('href="/show/1"', $html);
        $this->assertStringContainsString('justify-content-end', $html);
        $this->assertStringContainsString('text-end', $html);
        $this->assertTrue(strpos($html, 'Nome') < strpos($html, __('chikara::chikara.actions')));
    }

    public function test_default_datatables_row_actions_rebuild_the_group_for_each_record_and_keep_the_end_column(): void
    {
        Note::query()->create(['name' => 'Ada']);
        $table = $this->datatable(new NoteIndex(new NoteDefinition));
        $payload = $table->table($this->dataContext());
        $rows = $this->rows($table);

        $this->assertSame('name', $payload['columns'][0]['name']);
        $this->assertSame('actions', $payload['columns'][array_key_last($payload['columns'])]['name']);
        $this->assertContains(null, array_column(NoteIndex::$calls, 'row'));
        $this->assertContains(1, array_column(NoteIndex::$calls, 'row'));
        $this->assertStringContainsString('href="/show/1"', (string) ($rows['data'][0]['actions'] ?? ''));
        $this->assertStringContainsString('justify-content-end', (string) ($rows['data'][0]['actions'] ?? ''));
        $this->assertStringContainsString('text-end', (string) ($payload['columns'][array_key_last($payload['columns'])]['className'] ?? ''));
    }

    public function test_an_index_override_that_ignores_the_record_still_changes_the_row_group(): void
    {
        $ada = Note::query()->create(['name' => 'Ada']);
        $adapter = Adapter::open(new NoteDefinition, StaticAdapter::class);
        $adapter->forIndex(new NoteIndex(new NoteDefinition));
        $html = $adapter->page($this->context())->render();

        $this->assertStringContainsString('href="/stampa/1"', $html);
        $this->assertStringContainsString('href="/show/1"', $html);
        $this->assertNotSame([], NoteIndex::$calls);
        $this->assertSame([$ada->id], array_values(array_unique(array_column(NoteIndex::$calls, 'row'))));
    }

    public function test_per_row_static_actions_receive_each_record_and_do_not_accumulate(): void
    {
        $ada = Note::query()->create(['name' => 'Ada Lovelace']);
        $bea = Note::query()->create(['name' => 'Bea']);
        $adapter = Adapter::open(new NoteDefinition, StaticAdapter::class);
        $adapter->forIndex(new PerRowIndex(new NoteDefinition));
        $html = $adapter->page($this->context())->render();

        $this->assertSame(
            [
                ['row' => $ada->id, 'name' => 'Ada Lovelace'],
                ['row' => $bea->id, 'name' => 'Bea'],
            ],
            PerRowIndex::$calls,
        );
        $this->assertSame(1, substr_count($html, 'href="https://www.google.com/search?q=Ada+Lovelace"'));
        $this->assertSame(1, substr_count($html, 'href="https://www.google.com/search?q=Bea"'));
        $this->assertStringContainsString('ti ti-brand-google', $html);
        $this->assertStringContainsString('target="_blank"', $html);
    }

    public function test_per_row_datatables_actions_receive_the_record(): void
    {
        Note::query()->create(['name' => 'Ada Lovelace']);
        $table = $this->datatable(new PerRowIndex(new NoteDefinition));
        $table->table($this->dataContext());
        $rows = $this->rows($table);
        $html = (string) ($rows['data'][0]['actions'] ?? '');

        $this->assertContains(['row' => null, 'name' => null], PerRowIndex::$calls);
        $this->assertContains(['row' => 1, 'name' => 'Ada Lovelace'], PerRowIndex::$calls);
        $this->assertStringContainsString('href="https://www.google.com/search?q=Ada+Lovelace"', $html);
        $this->assertStringContainsString('ti ti-brand-google', $html);
    }

    public function test_static_actions_column_is_omitted_when_no_current_row_has_a_visible_action(): void
    {
        Note::query()->create(['name' => 'Ada']);
        PerRowIndex::$hideAll = true;
        $adapter = Adapter::open(new NoteDefinition, StaticAdapter::class);
        $adapter->forIndex(new PerRowIndex(new NoteDefinition));
        $payload = $adapter->table($this->context());
        $html = $adapter->page($this->context())->render();
        PerRowIndex::$hideAll = false;

        $this->assertFalse($payload['actions']);
        $this->assertStringNotContainsString(__('chikara::chikara.actions'), $html);
        $this->assertStringNotContainsString('google.com', $html);
    }

    public function test_static_actions_column_stays_when_only_one_current_row_has_a_visible_action(): void
    {
        Note::query()->create(['name' => 'Ada']);
        Note::query()->create(['name' => 'Hide']);
        PerRowIndex::$hideNamed = 'Hide';
        $adapter = Adapter::open(new NoteDefinition, StaticAdapter::class);
        $adapter->forIndex(new PerRowIndex(new NoteDefinition));
        $payload = $adapter->table($this->context());
        PerRowIndex::$hideNamed = null;

        $this->assertTrue($payload['actions']);
        $this->assertNotSame('', $payload['rows'][0]['actions']);
        $this->assertSame('', $payload['rows'][1]['actions']);
    }

    public function test_datatables_keeps_the_actions_column_when_the_list_can_have_actions(): void
    {
        Note::query()->create(['name' => 'Hide']);
        PerRowIndex::$hideNamed = 'Hide';
        $table = $this->datatable(new PerRowIndex(new NoteDefinition));
        $payload = $table->table($this->dataContext());
        $rows = $this->rows($table);
        PerRowIndex::$hideNamed = null;

        $this->assertTrue(collect($payload['columns'])->contains('name', 'actions'));
        $this->assertSame('', (string) ($rows['data'][0]['actions'] ?? ''));
    }

    public function test_static_actions_column_can_sit_at_the_start(): void
    {
        Note::query()->create(['name' => 'Ada']);
        NoteIndex::$settings = ['actions' => 'head'];
        $adapter = Adapter::open(new NoteDefinition, StaticAdapter::class);
        $adapter->forIndex(new NoteIndex(new NoteDefinition));
        $payload = $adapter->table($this->context());
        $html = $adapter->page($this->context())->render();

        $this->assertTrue($payload['actionsAtStart']);
        $this->assertStringContainsString('justify-content-start', $html);
        $this->assertStringContainsString('text-start', $html);
        $this->assertStringNotContainsString('justify-content-end', $html);
        $this->assertTrue(strpos($html, __('chikara::chikara.actions')) < strpos($html, 'Nome'));
        $this->assertTrue(strpos($html, 'href="/show/1"') < strpos($html, 'Ada'));
    }

    public function test_datatables_actions_column_can_sit_at_the_start(): void
    {
        Note::query()->create(['name' => 'Ada']);
        NoteIndex::$settings = ['actions' => 'head'];
        $table = $this->datatable(new NoteIndex(new NoteDefinition));
        $payload = $table->table($this->dataContext());

        $rows = $this->rows($table);

        $this->assertSame('actions', $payload['columns'][0]['name']);
        $this->assertSame('name', $payload['columns'][1]['name']);
        $this->assertTrue($payload['actionsAtStart']);
        $this->assertStringContainsString('text-start', (string) ($payload['columns'][0]['className'] ?? ''));
        $this->assertStringContainsString('justify-content-start', (string) ($rows['data'][0]['actions'] ?? ''));
        $this->assertStringNotContainsString('justify-content-end', (string) ($rows['data'][0]['actions'] ?? ''));
    }

    public function test_adapter_settings_can_put_the_actions_column_at_the_start(): void
    {
        Note::query()->create(['name' => 'Ada']);
        $static = Adapter::open(new NoteDefinition, HeadStaticAdapter::class);
        $static->forIndex(new NoteIndex(new NoteDefinition));
        $table = new HeadNoteTable;
        $table->forIndex(new NoteIndex(new NoteDefinition));

        $this->assertTrue($static->table($this->context())['actionsAtStart']);
        $this->assertSame('actions', $table->table($this->dataContext())['columns'][0]['name']);
    }

    public function test_index_actions_setting_overrides_the_adapter_setting(): void
    {
        Note::query()->create(['name' => 'Ada']);
        NoteIndex::$settings = ['actions' => 'tail'];
        $static = Adapter::open(new NoteDefinition, HeadStaticAdapter::class);
        $static->forIndex(new NoteIndex(new NoteDefinition));
        $table = new HeadNoteTable;
        $table->forIndex(new NoteIndex(new NoteDefinition));
        $staticPayload = $static->table($this->context());
        $tablePayload = $table->table($this->dataContext());

        $this->assertFalse($staticPayload['actionsAtStart']);
        $this->assertSame('actions', $tablePayload['columns'][array_key_last($tablePayload['columns'])]['name']);
    }

    public function test_an_unknown_actions_setting_leaves_the_column_at_the_end(): void
    {
        Note::query()->create(['name' => 'Ada']);
        NoteIndex::$settings = [
            'actions' => 'start',
            'place' => 'head',
        ];
        $adapter = Adapter::open(new NoteDefinition, StaticAdapter::class);
        $adapter->forIndex(new NoteIndex(new NoteDefinition));
        $table = $this->datatable(new NoteIndex(new NoteDefinition));
        $staticPayload = $adapter->table($this->context());
        $tablePayload = $table->table($this->dataContext());

        $this->assertFalse($staticPayload['actionsAtStart']);
        $this->assertSame('name', $tablePayload['columns'][0]['name']);
        $this->assertSame('actions', $tablePayload['columns'][array_key_last($tablePayload['columns'])]['name']);
    }

    public function test_a_leftover_per_row_actions_token_key_is_ignored(): void
    {
        $legacy = Crypt::encryptString((string) json_encode([
            'definition' => NoteDefinition::class,
            'columns' => ['name'],
            'wheres' => [],
            'actions' => true,
            'adapter' => StaticAdapter::class,
            'context' => null,
            'perRowActions' => true,
            'exp' => now()->addHour()->getTimestamp(),
        ]));
        $malformed = Crypt::encryptString((string) json_encode([
            'definition' => NoteDefinition::class,
            'columns' => ['name'],
            'wheres' => [],
            'actions' => true,
            'adapter' => StaticAdapter::class,
            'context' => null,
            'perRowActions' => 'yes',
            'exp' => now()->addHour()->getTimestamp(),
        ]));

        $this->assertSame(NoteDefinition::class, Constraint::decrypt($legacy)->definition);
        $this->assertSame(NoteDefinition::class, Constraint::decrypt($malformed)->definition);
    }

    public function test_a_leftover_actions_at_start_token_key_is_ignored(): void
    {
        $legacy = Crypt::encryptString((string) json_encode([
            'definition' => NoteDefinition::class,
            'columns' => ['name'],
            'wheres' => [],
            'actions' => true,
            'adapter' => StaticAdapter::class,
            'context' => null,
            'actionsAtStart' => true,
            'exp' => now()->addHour()->getTimestamp(),
        ]));
        $malformed = Crypt::encryptString((string) json_encode([
            'definition' => NoteDefinition::class,
            'columns' => ['name'],
            'wheres' => [],
            'actions' => true,
            'adapter' => StaticAdapter::class,
            'context' => null,
            'actionsAtStart' => 'yes',
            'exp' => now()->addHour()->getTimestamp(),
        ]));

        $this->assertSame(NoteDefinition::class, Constraint::decrypt($legacy)->definition);
        $this->assertSame(NoteDefinition::class, Constraint::decrypt($malformed)->definition);
    }

    public function test_an_embed_token_rebuilds_datatables_row_actions_from_the_record(): void
    {
        Note::query()->create(['name' => 'Ada Lovelace']);
        $token = (new Constraint(
            definition: NoteDefinition::class,
            columns: null,
            wheres: [],
            actions: true,
            adapter: DatatablesAdapter::class,
            context: PerRowIndex::class,
        ))->token();

        $this->app->instance('request', Request::create('/rows', 'POST', [
            Constraint::QUERY => $token,
        ]));

        $table = Adapter::open(new NoteDefinition, NoteTable::class);
        $payload = $table->table($this->dataContext());
        $rows = $this->rows($table, [Constraint::QUERY => $token]);

        $this->assertSame('name', $payload['columns'][0]['name']);
        $this->assertSame('actions', $payload['columns'][array_key_last($payload['columns'])]['name']);
        $this->assertStringContainsString(
            'href="https://www.google.com/search?q=Ada+Lovelace"',
            (string) ($rows['data'][0]['actions'] ?? ''),
        );
    }

    public function test_an_embed_honors_the_bound_index_actions_setting(): void
    {
        Note::query()->create(['name' => 'Ada']);
        NoteIndex::$settings = ['actions' => 'head'];

        $html = Listing::of(NoteDefinition::class)
            ->adapter(StaticAdapter::class)
            ->context(NoteIndex::class)
            ->toHtml();
        $table = Adapter::open(new NoteDefinition, NoteTable::class);
        $table->forIndex(new NoteIndex(new NoteDefinition));
        $payload = $table->table($this->dataContext());

        $this->assertTrue(strpos($html, __('chikara::chikara.actions')) < strpos($html, 'Nome'));
        $this->assertSame('actions', $payload['columns'][0]['name']);
    }

    public function test_listing_rebuilds_row_actions_from_the_record(): void
    {
        Note::query()->create(['name' => 'Ada Lovelace']);

        $html = Listing::of(NoteDefinition::class)
            ->adapter(StaticAdapter::class)
            ->context(PerRowIndex::class)
            ->toHtml();

        $this->assertStringContainsString('href="https://www.google.com/search?q=Ada+Lovelace"', $html);
    }

    public function test_hidden_row_actions_skip_per_row_hooks(): void
    {
        Note::query()->create(['name' => 'Ada']);
        $adapter = Adapter::open(new NoteDefinition, StaticAdapter::class);
        $adapter->forIndex(new PerRowIndex(new NoteDefinition));
        $adapter->useRowActions(false);
        $payload = $adapter->table($this->context());

        $this->assertSame([], PerRowIndex::$calls);
        $this->assertFalse($payload['actions']);
    }

    private function datatable(NoteIndex|PerRowIndex $index): NoteTable
    {
        $table = new NoteTable;
        $table->forIndex($index);

        return $table;
    }

    private function context(): Context
    {
        return new Context(
            title: 'Note',
            showUrl: '/show/__ID__',
            editUrl: '/edit/__ID__',
            destroyUrl: '/delete/__ID__',
            dataUrl: null,
            inlineUrl: null,
        );
    }

    private function dataContext(): Context
    {
        return new Context(
            title: 'Note',
            showUrl: '/show/__ID__',
            editUrl: '/edit/__ID__',
            destroyUrl: '/delete/__ID__',
            dataUrl: '/rows',
            inlineUrl: null,
        );
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function rows(DatatablesAdapter $table, array $extra = []): array
    {
        $payload = array_replace_recursive([
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'search' => ['value' => '', 'regex' => 'false'],
            'columns' => [
                [
                    'data' => 'name',
                    'name' => 'name',
                    'searchable' => 'false',
                    'orderable' => 'true',
                    'search' => ['value' => '', 'regex' => 'false'],
                ],
            ],
        ], $extra);
        $request = Request::create('/rows', 'POST', $payload);

        return $table->rows($request)->toResponse($request)->getData(true);
    }
}

namespace Chikara\Tests\Fixtures\RowActions;

use Chikara\Actions\Action;
use Chikara\Actions\ActionGroup;
use Chikara\DataTables\DatatablesAdapter;
use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\Filters;
use Chikara\Entities\Listing;
use Chikara\EntityDefinition;
use Chikara\EntityIndex;
use Chikara\Tables\StaticAdapter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Note extends Model
{
    protected $table = 'row_action_notes';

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
        $scheme->string('name')->label('Nome');

        return $scheme;
    }

    public function slug(): string
    {
        return 'row-action-notes';
    }
}

class NoteIndex extends EntityIndex
{
    /** @var list<array{row: int|null}> */
    public static array $calls = [];

    /** @var array<string, mixed> */
    public static array $settings = [];

    public function scheme(Listing $list): void
    {
        $list->column('name');
    }

    public function order(Listing $list): void
    {
        $list->order('name');
    }

    public function filters(Filters $filters): void {}

    public function query(Builder $query): void {}

    public function settings(): array
    {
        return self::$settings;
    }

    public function rowActions(ActionGroup $actions, ?object $row = null): void
    {
        self::$calls[] = ['row' => is_object($row) ? $row->getKey() : null];
        $actions->add(
            (new Action)->name('print')->label('Stampa')->icon('printer')->url('/stampa/__ID__'),
        );
    }
}

class Index extends NoteIndex {}

class PerRowIndex extends NoteIndex
{
    /** @var list<array{row: int|null, name: string|null}> */
    public static array $calls = [];

    public static bool $hideAll = false;

    public static ?string $hideNamed = null;

    public function rowActions(ActionGroup $actions, ?object $row = null): void
    {
        self::$calls[] = [
            'row' => is_object($row) ? $row->getKey() : null,
            'name' => is_object($row) ? (string) $row->name : null,
        ];

        if (self::$hideAll || (is_object($row) && (string) $row->name === self::$hideNamed)) {
            $actions->remove('show');
            $actions->remove('edit');
            $actions->remove('delete');

            return;
        }

        $query = is_object($row) ? (string) $row->name : '';
        $actions->add(
            (new Action)
                ->name('google')
                ->label('Google')
                ->url('https://www.google.com/search?q='.urlencode($query))
                ->icon('brand-google')
                ->blank(true)
        );
    }
}

class NoteTable extends DatatablesAdapter
{
    public function query(): Builder
    {
        return Note::query();
    }
}

class HeadNoteTable extends NoteTable
{
    public function settings(): array
    {
        return ['actions' => 'head'];
    }
}

class HeadStaticAdapter extends StaticAdapter
{
    public function settings(): array
    {
        return ['actions' => 'head'];
    }
}
