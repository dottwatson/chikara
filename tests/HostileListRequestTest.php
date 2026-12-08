<?php

namespace Chikara\Tests;

use Chikara\DataTables\DatatablesAdapter;
use Chikara\Http\Lists\Context;
use Chikara\Support\LikePattern;
use Chikara\Tables\Adapter;
use Chikara\Tables\StaticAdapter;
use Chikara\Tests\Fixtures\Lists\BrokenTable;
use Chikara\Tests\Fixtures\Lists\FilterTable;
use Chikara\Tests\Fixtures\Lists\Note;
use Chikara\Tests\Fixtures\Lists\NoteDefinition;
use Chikara\Tests\Fixtures\Lists\NotesTable;
use Chikara\Tests\Fixtures\Lists\RenderTable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Yajra\DataTables\DataTablesServiceProvider;

class HostileListRequestTest extends TestCase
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

        Schema::create('notes', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
    }

    public function test_column_regex_is_treated_as_text(): void
    {
        Note::query()->create(['name' => '(alpha']);
        Note::query()->create(['name' => 'beta']);

        $payload = $this->rows(new NotesTable, [
            'search' => ['value' => '(', 'regex' => 'true'],
            'columns' => [[
                'data' => 'name',
                'name' => 'name',
                'searchable' => 'true',
                'orderable' => 'true',
                'search' => ['value' => '(', 'regex' => 'true'],
            ]],
        ]);

        $this->assertArrayNotHasKey('error', $payload);
        $names = array_column($payload['data'], 'name');
        $this->assertContains('(alpha', $names);
        $this->assertNotContains('beta', $names);
    }

    public function test_length_cannot_exceed_the_package_cap(): void
    {
        config(['chikara.tables.max_length' => 2]);

        foreach (['one', 'two', 'three', 'four'] as $name) {
            Note::query()->create(['name' => $name]);
        }

        $unlimited = $this->rows(new NotesTable, ['length' => -1]);
        $huge = $this->rows(new NotesTable, ['length' => 100000]);

        $this->assertCount(2, $unlimited['data']);
        $this->assertCount(2, $huge['data']);
        $this->assertSame(4, $unlimited['recordsFiltered']);
    }

    public function test_a_query_error_hides_the_sql_and_logs_it(): void
    {
        Note::query()->create(['name' => 'alpha']);
        $logged = false;

        Log::listen(function ($event) use (&$logged): void {
            $message = $event->message;
            $exception = $event->context['exception'] ?? null;
            $detail = $exception instanceof \Throwable ? $exception->getMessage() : '';

            if (str_contains($message, 'not valid sql') || str_contains($detail, 'not valid sql')) {
                $logged = true;
            }
        });

        $payload = $this->rows(new BrokenTable, []);
        $encoded = (string) json_encode($payload);

        $this->assertTrue($logged);
        $this->assertSame(__('chikara::chikara.error.query'), $payload['error']);
        $this->assertStringNotContainsString('not valid sql', $encoded);
        $this->assertStringNotContainsString('SQLSTATE', $encoded);
    }

    public function test_a_string_render_is_escaped_and_htmlable_is_raw(): void
    {
        Note::query()->create(['name' => '<script>alert(1)</script>']);
        Note::query()->create(['name' => 'Ada']);

        $names = array_column($this->rows(new RenderTable, [])['data'], 'name');

        $this->assertContains('&lt;script&gt;alert(1)&lt;/script&gt;', $names);
        $this->assertContains('<strong>Ada</strong>', $names);
        $this->assertNotContains('<script>alert(1)</script>', $names);
    }

    public function test_a_column_like_filter_escapes_wildcards(): void
    {
        Note::query()->create(['name' => '100%']);
        Note::query()->create(['name' => '1000']);
        $binding = null;

        DB::listen(function ($query) use (&$binding): void {
            foreach ($query->bindings as $value) {
                if ($value === LikePattern::likePattern('100%', 'contains')) {
                    $binding = $value;
                }
            }
        });

        $this->rows(new FilterTable, [
            'columns' => [[
                'data' => 'name',
                'name' => 'name',
                'searchable' => 'false',
                'orderable' => 'true',
                'search' => ['value' => '', 'regex' => 'true'],
                'columnControl' => ['search' => ['value' => '100%', 'logic' => 'contains']],
            ]],
        ]);

        $this->assertSame('%100\\%%', $binding);
    }

    public function test_a_static_list_stops_at_the_length_cap(): void
    {
        config(['chikara.tables.max_length' => 2]);

        foreach (['one', 'two', 'three'] as $name) {
            Note::query()->create(['name' => $name]);
        }

        $adapter = Adapter::open(new NoteDefinition, StaticAdapter::class);
        $table = $adapter->table(new Context(
            title: 'Note',
            createUrl: null,
            showUrl: null,
            editUrl: null,
            destroyUrl: null,
            dataUrl: null,
            inlineUrl: null,
        ));

        $this->assertCount(2, $table['rows']);
    }

    public function test_a_static_string_render_is_text_and_htmlable_is_raw(): void
    {
        Note::query()->create(['name' => '<b>x</b>']);

        $adapter = Adapter::open(new NoteDefinition, StaticAdapter::class);
        $table = $adapter->table(new Context(
            title: 'Note',
            createUrl: null,
            showUrl: null,
            editUrl: null,
            destroyUrl: null,
            dataUrl: null,
            inlineUrl: null,
        ));

        $cell = $table['rows'][0]['cells'][0];

        $this->assertFalse($cell['raw']);
        $this->assertSame('<b>x</b>', $cell['value']);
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
            'columns' => [[
                'data' => 'name',
                'name' => 'name',
                'searchable' => 'true',
                'orderable' => 'true',
                'search' => ['value' => '', 'regex' => 'false'],
            ]],
        ], $extra);

        $request = Request::create('/rows', 'POST', $payload);

        return $table->rows($request)->toResponse($request)->getData(true);
    }
}

namespace Chikara\Tests\Fixtures\Lists;

use Chikara\DataTables\DatatablesAdapter;
use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\Filters;
use Chikara\Entities\Listing;
use Chikara\EntityDefinition;
use Chikara\EntityIndex;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class Note extends Model
{
    protected $table = 'notes';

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
}

class Index extends EntityIndex
{
    public function scheme(Listing $list): void
    {
        $list->column('name')->render(fn (Note $note): string => $note->name);
    }

    public function order(Listing $list): void
    {
        $list->order('name');
    }

    public function filters(Filters $filters): void {}

    public function query(Builder $query): void {}
}

class NotesTable extends DatatablesAdapter
{
    public function query(): Builder
    {
        return Note::query();
    }

    public function columns(): array
    {
        return [
            $this->column('name', ['label' => 'Name']),
        ];
    }
}

class BrokenTable extends NotesTable
{
    public function query(): Builder
    {
        return Note::query()->whereRaw('not valid sql');
    }
}

class RenderTable extends NotesTable
{
    public function columns(): array
    {
        return [
            $this->column('name', [
                'label' => 'Name',
                'render' => fn (Note $note): HtmlString|string => str_contains($note->name, '<')
                    ? $note->name
                    : new HtmlString('<strong>'.e($note->name).'</strong>'),
            ]),
        ];
    }
}

class FilterTable extends NotesTable
{
    public function columns(): array
    {
        return [
            $this->column('name', [
                'label' => 'Name',
                'filter' => ['type' => 'text'],
            ]),
        ];
    }
}
