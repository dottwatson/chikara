<?php

namespace Chikara\Tests;

use Chikara\Support\SchemaInspector;
use Chikara\Tests\Fixtures\ListQuery\CountDefinition;
use Chikara\Tests\Fixtures\ListQuery\CountedIndex;
use Chikara\Tests\Fixtures\ListQuery\Entry;
use Chikara\Tests\Fixtures\ListQuery\EntryTable;
use Chikara\Tests\Fixtures\ListQuery\PlainIndex;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Yajra\DataTables\DataTablesServiceProvider;

class ListQueryTest extends TestCase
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

        Schema::create('entries', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->integer('qty')->default(0);
            $table->dateTime('happened_at')->nullable();
        });
    }

    public function test_global_search_skips_lower_on_a_ci_collation_and_ignores_an_integer_column(): void
    {
        config(['datatables.search.case_insensitive' => true]);
        Entry::query()->create(['name' => 'Alpha', 'qty' => 9]);
        Entry::query()->create(['name' => 'Beta', 'qty' => 3]);
        $this->seedCiCollation();
        $queries = [];

        DB::listen(function ($query) use (&$queries): void {
            $queries[] = ['sql' => $query->sql, 'bindings' => $query->bindings];
        });

        $payload = $this->rows([
            ['name' => 'name', 'label' => 'Nome'],
            ['name' => 'qty', 'label' => 'Quantità'],
        ], [
            'search' => ['value' => 'alpha', 'regex' => 'false'],
            'columns' => [
                $this->requestColumn('name', searchable: true),
                $this->requestColumn('qty', searchable: true),
            ],
        ]);

        $this->assertSame(['Alpha'], array_column($payload['data'], 'name'));

        $listed = array_values(array_filter(
            $queries,
            fn (array $query): bool => $this->isListQuery($query['sql']),
        ));

        $this->assertNotSame([], $listed);

        foreach ($listed as $query) {
            $sql = strtolower($query['sql']);
            $this->assertStringNotContainsString('lower(', $sql);
            $this->assertStringNotContainsString('qty', $sql);
        }
    }

    public function test_a_column_filter_skips_the_unfiltered_count(): void
    {
        Entry::query()->create(['name' => 'Ada']);
        Entry::query()->create(['name' => 'Bea']);
        $queries = [];

        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $payload = $this->rows([
            ['name' => 'name', 'label' => 'Nome', 'filter' => ['type' => 'text']],
        ], [
            'columns' => [
                $this->requestColumn('name', searchable: false, control: [
                    'search' => ['value' => 'Ada', 'logic' => 'contains'],
                ]),
            ],
        ]);

        $counts = array_values(array_filter(
            $queries,
            fn (string $sql): bool => str_contains(strtolower($sql), 'count('),
        ));

        $this->assertSame(['Ada'], array_column($payload['data'], 'name'));
        $this->assertSame(1, $payload['recordsTotal']);
        $this->assertSame(1, $payload['recordsFiltered']);
        $this->assertCount(1, $counts);
        $this->assertStringContainsString('where', strtolower($counts[0]));
    }

    public function test_an_unfiltered_draw_reports_the_full_total(): void
    {
        Entry::query()->create(['name' => 'Ada']);
        Entry::query()->create(['name' => 'Bea']);

        $payload = $this->rows([
            ['name' => 'name', 'label' => 'Nome'],
        ], []);

        $this->assertCount(2, $payload['data']);
        $this->assertSame(2, $payload['recordsTotal']);
        $this->assertSame(2, $payload['recordsFiltered']);
    }

    public function test_a_datetime_filter_uses_a_half_open_day_range(): void
    {
        Entry::query()->create(['name' => 'inside', 'happened_at' => '2024-03-01 23:59:00']);
        Entry::query()->create(['name' => 'outside', 'happened_at' => '2024-03-02 00:00:00']);
        $queries = [];

        DB::listen(function ($query) use (&$queries): void {
            $queries[] = ['sql' => $query->sql, 'bindings' => $query->bindings];
        });

        $payload = $this->rows([
            ['name' => 'name', 'label' => 'Nome'],
            ['name' => 'happened_at', 'label' => 'Quando', 'filter' => ['type' => 'date']],
        ], [
            'columns' => [
                $this->requestColumn('name', searchable: true),
                $this->requestColumn('happened_at', searchable: false, control: [
                    'range' => ['from' => '2024-03-01', 'to' => '2024-03-01'],
                ]),
            ],
        ]);

        $bindings = [];

        foreach ($queries as $query) {
            $this->assertStringNotContainsString('date(', strtolower($query['sql']));

            foreach ($query['bindings'] as $binding) {
                $bindings[] = $binding instanceof \DateTimeInterface
                    ? $binding->format('Y-m-d H:i:s')
                    : (string) $binding;
            }
        }

        $this->assertSame(['inside'], array_column($payload['data'], 'name'));
        $this->assertContains('2024-03-01 00:00:00', $bindings);
        $this->assertContains('2024-03-02 00:00:00', $bindings);
    }

    public function test_total_count_on_the_index_becomes_records_total(): void
    {
        Entry::query()->create(['name' => 'Alpha', 'qty' => 1]);
        Entry::query()->create(['name' => 'Beta', 'qty' => 2]);
        $table = new EntryTable;
        $table->definitions = [
            ['name' => 'name', 'label' => 'Nome'],
        ];
        $table->forIndex(new CountedIndex(new CountDefinition));

        $payload = $this->rowsOf($table);

        $this->assertSame(99, $payload['recordsTotal']);
        $this->assertSame(99, $payload['recordsFiltered']);
        $this->assertCount(2, $payload['data']);
    }

    public function test_an_index_without_total_count_keeps_the_query_count(): void
    {
        Entry::query()->create(['name' => 'Alpha', 'qty' => 1]);
        Entry::query()->create(['name' => 'Beta', 'qty' => 2]);
        $table = new EntryTable;
        $table->definitions = [
            ['name' => 'name', 'label' => 'Nome'],
        ];
        $table->forIndex(new PlainIndex(new CountDefinition));

        $payload = $this->rowsOf($table);

        $this->assertSame(2, $payload['recordsTotal']);
        $this->assertCount(2, $payload['data']);
    }

    private function seedCiCollation(): void
    {
        $model = new Entry;
        $connection = $model->getConnectionName() ?? $model->getConnection()->getName();
        app(SchemaInspector::class)->flush();
        Cache::put('chikara.schema', [
            $connection.'.'.$model->getTable() => [
                'name' => [
                    'name' => 'name',
                    'type_name' => 'varchar',
                    'type' => 'varchar',
                    'collation' => 'utf8mb4_general_ci',
                ],
                'qty' => [
                    'name' => 'qty',
                    'type_name' => 'integer',
                    'type' => 'integer',
                    'collation' => null,
                ],
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rowsOf(EntryTable $table): array
    {
        $request = Request::create('/rows', 'POST', [
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'search' => ['value' => '', 'regex' => 'false'],
            'columns' => [
                $this->requestColumn('name', searchable: false),
            ],
        ]);

        return $table->rows($request)->toResponse($request)->getData(true);
    }

    /**
     * @param  list<array<string, mixed>>  $definitions
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function rows(array $definitions, array $extra): array
    {
        $table = new EntryTable;
        $table->definitions = $definitions;
        $payload = array_replace_recursive([
            'draw' => 1,
            'start' => 0,
            'length' => 10,
            'search' => ['value' => '', 'regex' => 'false'],
            'columns' => [
                $this->requestColumn('name', searchable: true),
            ],
        ], $extra);
        $request = Request::create('/rows', 'POST', $payload);

        return $table->rows($request)->toResponse($request)->getData(true);
    }

    /**
     * @param  array<string, mixed>  $control
     * @return array<string, mixed>
     */
    private function requestColumn(string $name, bool $searchable, array $control = []): array
    {
        $column = [
            'data' => $name,
            'name' => $name,
            'searchable' => $searchable ? 'true' : 'false',
            'orderable' => 'true',
            'search' => ['value' => '', 'regex' => 'false'],
        ];

        if ($control !== []) {
            $column['columnControl'] = $control;
        }

        return $column;
    }

    private function isListQuery(string $sql): bool
    {
        $sql = strtolower($sql);

        return str_contains($sql, 'entries')
            && ! str_contains($sql, 'sqlite_master')
            && ! str_contains($sql, 'pragma');
    }
}

namespace Chikara\Tests\Fixtures\ListQuery;

use Chikara\DataTables\DatatablesAdapter;
use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\Filters;
use Chikara\Entities\Listing;
use Chikara\EntityDefinition;
use Chikara\EntityIndex;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Entry extends Model
{
    protected $table = 'entries';

    protected $guarded = [];

    public $timestamps = false;
}

class EntryTable extends DatatablesAdapter
{
    /**
     * @var list<array<string, mixed>>
     */
    public array $definitions = [];

    public function query(): Builder
    {
        return Entry::query();
    }

    public function columns(): array
    {
        $columns = [];

        foreach ($this->definitions as $definition) {
            $columns[] = $this->column($definition['name'], $definition);
        }

        return $columns;
    }
}

class CountDefinition extends EntityDefinition
{
    public static ?string $model = Entry::class;

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();
        $scheme->string('name');

        return $scheme;
    }

    public function slug(): string
    {
        return 'entries';
    }
}

class CountedIndex extends EntityIndex
{
    public function scheme(Listing $list): void {}

    public function order(Listing $list): void {}

    public function filters(Filters $filters): void {}

    public function query(Builder $query): void {}

    public function totalCount(Builder $query): int
    {
        return 99;
    }
}

class PlainIndex extends EntityIndex
{
    public function scheme(Listing $list): void {}

    public function order(Listing $list): void {}

    public function filters(Filters $filters): void {}

    public function query(Builder $query): void {}
}
