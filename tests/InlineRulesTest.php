<?php

namespace Chikara\Tests;

use Chikara\DataTables\DatatablesAdapter;
use Chikara\Tables\Adapter;
use Chikara\Tests\Fixtures\Cells\Cell;
use Chikara\Tests\Fixtures\Cells\CellDefinition;
use Chikara\Tests\Fixtures\Cells\Edit;
use Chikara\Tests\Fixtures\Cells\Loose;
use Chikara\Tests\Fixtures\Cells\LooseTable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Yajra\DataTables\DataTablesServiceProvider;

class InlineRulesTest extends TestCase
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

        Edit::$trace = [];

        Schema::create('cells', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        Schema::create('loose_cells', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->nullable();
        });
    }

    public function test_inline_edit_rejects_a_value_the_scheme_rejects(): void
    {
        $cell = Cell::query()->create(['name' => 'abcde']);
        $adapter = Adapter::open(new CellDefinition, DatatablesAdapter::class);

        try {
            $adapter->saveCell(Request::create('/cells/inline/'.$cell->getKey(), 'PATCH', [
                'column' => 'name',
                'value' => 'no',
            ]), $cell);
            $this->fail('Il valore corto doveva essere rifiutato.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Nome', $exception->validator->errors()->first('name'));
        }

        $this->assertSame([], Edit::$trace);
        $this->assertSame('abcde', $cell->fresh()?->name);
    }

    public function test_inline_edit_stores_a_valid_value_through_the_save_hooks(): void
    {
        $cell = Cell::query()->create(['name' => 'abcde']);
        $adapter = Adapter::open(new CellDefinition, DatatablesAdapter::class);

        $adapter->saveCell(Request::create('/cells/inline/'.$cell->getKey(), 'PATCH', [
            'column' => 'name',
            'value' => 'valida',
        ]), $cell);

        $this->assertSame(['before', 'after:valida'], Edit::$trace);
        $this->assertSame('valida', $cell->fresh()?->name);
    }

    public function test_inline_edit_is_not_found_when_the_column_has_neither_an_attribute_nor_an_editor_class(): void
    {
        $loose = Loose::query()->create(['code' => '1']);

        try {
            (new LooseTable)->saveCell(Request::create('/loose/inline/'.$loose->getKey(), 'PATCH', [
                'column' => 'code',
                'value' => 'abc',
            ]), $loose);
            $this->fail('Senza attributo e senza editor la scrittura doveva essere rifiutata.');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }

        $this->assertSame('1', $loose->fresh()?->code);
    }
}

namespace Chikara\Tests\Fixtures\Cells;

use Chikara\DataTables\DatatablesAdapter;
use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\Entities\Filters;
use Chikara\Entities\Listing;
use Chikara\EntityDefinition;
use Chikara\EntityEdit;
use Chikara\EntityIndex;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Yajra\DataTables\Html\Column;

class Cell extends Model
{
    protected $table = 'cells';

    protected $guarded = ['id'];

    public $timestamps = false;
}

class Loose extends Model
{
    protected $table = 'loose_cells';

    protected $fillable = ['code'];

    public $timestamps = false;
}

class CellDefinition extends EntityDefinition
{
    public static ?string $model = Cell::class;

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();
        $scheme->string('name')->label('Nome')->validate('min:5');

        return $scheme;
    }
}

class Index extends EntityIndex
{
    public function scheme(Listing $list): void {}

    public function order(Listing $list): void {}

    public function filters(Filters $filters): void {}

    public function query(Builder $query): void {}
}

class Edit extends EntityEdit
{
    /** @var list<string> */
    public static array $trace = [];

    /**
     * @return list<EntityBlueprintAttribute>
     */
    public function scheme(): array
    {
        return $this->definition()->scheme()->all();
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected function beforeSave(Model $model, array $attributes, Request $request): array
    {
        self::$trace[] = 'before';

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function afterSave(Model $model, array $attributes, Request $request): void
    {
        self::$trace[] = 'after:'.(string) $model->newQuery()->whereKey($model->getKey())->value('name');
    }
}

class LooseTable extends DatatablesAdapter
{
    public function query(): Builder
    {
        return Loose::query();
    }

    /**
     * @return list<Column>
     */
    public function columns(): array
    {
        return [
            $this->column('code', [
                'label' => 'Codice',
                'editable' => 'number',
            ]),
        ];
    }
}
