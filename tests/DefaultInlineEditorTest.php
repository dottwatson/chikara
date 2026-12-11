<?php

namespace Chikara\Tests;

use Chikara\DataTables\DatatablesAdapter;
use Chikara\DataTables\Editors\BooleanEditor;
use Chikara\DataTables\Editors\DateEditor;
use Chikara\DataTables\Editors\DateTimeEditor;
use Chikara\DataTables\Editors\DecimalEditor;
use Chikara\DataTables\Editors\EmailEditor;
use Chikara\DataTables\Editors\NumberEditor;
use Chikara\DataTables\Editors\TextareaEditor;
use Chikara\DataTables\Editors\TextEditor;
use Chikara\DataTables\Editors\TimeEditor;
use Chikara\DataTables\InlineEditor;
use Chikara\DataTables\InlineEditorResolver;
use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\Filters;
use Chikara\Entities\Listing;
use Chikara\EntityDefinition;
use Chikara\EntityIndex;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use Yajra\DataTables\DataTablesServiceProvider;

class DefaultInlineEditorTest extends TestCase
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

    public function test_default_editors_render_the_control_for_their_type(): void
    {
        $yes = __('chikara::chikara.yes');
        $no = __('chikara::chikara.no');
        $editors = [
            TextEditor::class => ['type="text"'],
            TextareaEditor::class => ['<textarea'],
            NumberEditor::class => ['type="number"'],
            DecimalEditor::class => ['type="text"', 'inputmode="decimal"'],
            EmailEditor::class => ['type="email"'],
            DateEditor::class => ['data-chikara-picker="date"'],
            DateTimeEditor::class => ['data-chikara-picker="datetime"'],
            TimeEditor::class => ['type="time"'],
            BooleanEditor::class => ['<select', 'value="0"', 'value="1"', $yes, $no],
        ];

        foreach ($editors as $class => $needles) {
            $html = (new $class('title', 'Title'))->render(null);

            $this->assertStringContainsString('data-chikara-editor-input', $html, $class);

            foreach ($needles as $needle) {
                $this->assertStringContainsString($needle, $html, $class);
            }
        }

        $decimal = (new DecimalEditor('amount', 'Amount'))->render(null);
        $time = (new TimeEditor('starts_at', 'Starts'))->render(null);

        $this->assertStringNotContainsString('type="number"', $decimal);
        $this->assertStringNotContainsString('data-chikara-picker', $time);
    }

    public function test_a_decimal_cast_is_not_a_number_editor_and_a_float_cast_stays_on_number(): void
    {
        $model = new class extends Model
        {
            protected $table = 'amounts';

            protected $connection = 'sqlite';

            protected $casts = [
                'amount' => 'decimal:2',
                'weight' => 'double',
            ];
        };
        $resolver = app(InlineEditorResolver::class);
        $definition = [
            'type' => null,
            'options' => [],
            'rules' => ['roles' => [], 'permissions' => []],
        ];

        $decimal = $resolver->resolve('amount', 'Amount', $definition, $model);
        $float = $resolver->resolve('weight', 'Weight', $definition, $model);

        $this->assertStringContainsString('inputmode="decimal"', $decimal['editor']['body']);
        $this->assertStringNotContainsString('type="number"', $decimal['editor']['body']);
        $this->assertStringContainsString('type="number"', $float['editor']['body']);
    }

    public function test_editor_true_with_a_closure_applies_it_to_the_default_editor_payload(): void
    {
        $adapter = $this->adapter(function (Listing $list): void {
            $list->column('name')->editor(true, function (InlineEditor $editor): void {
                $editor->inline();
            });
        }, function (EntityBlueprint $blueprint): void {
            $blueprint->string('name');
        });

        $editor = $adapter->editors()[0];

        $this->assertSame('surface', $editor['type']);
        $this->assertSame('inline', $editor['surface']);
        $this->assertStringContainsString('data-chikara-editor-input', $editor['body']);
        $this->assertStringContainsString('type="text"', $editor['body']);
    }

    public function test_an_email_field_uses_the_email_editor(): void
    {
        $adapter = $this->adapter(function (Listing $list): void {
            $list->column('contact')->editor();
        }, function (EntityBlueprint $blueprint): void {
            $blueprint->string('contact')->field('email');
        });

        $editor = $adapter->editors()[0];

        $this->assertSame('surface', $editor['type']);
        $this->assertStringContainsString('type="email"', $editor['body']);
    }

    public function test_editor_class_closure_runs_after_the_constructor_on_the_payload_and_on_save(): void
    {
        $adapter = $this->adapter(function (Listing $list): void {
            $list->column('name')->editor(ConstructedModalEditor::class, function (ConstructedModalEditor $editor): void {
                $editor->offcanvas('end', '40vw');
            });
        }, function (EntityBlueprint $blueprint): void {
            $blueprint->string('name');
        });

        $payload = $adapter->editors()[0];
        $saved = $adapter->inlineEditor('name');

        $this->assertSame('offcanvas', $payload['surface']);
        $this->assertSame('end', $payload['side']);
        $this->assertSame('40vw', $payload['width']);
        $this->assertNull($payload['size']);
        $this->assertStringContainsString('data-surface="offcanvas"', $payload['body']);
        $this->assertInstanceOf(ConstructedModalEditor::class, $saved);
        $this->assertSame('offcanvas', $saved->surface());
        $this->assertSame('40vw', $saved->width());
        $this->assertNull($saved->size());
    }

    public function test_a_select_editor_stays_a_table_select_and_discards_the_closure(): void
    {
        $resolved = app(InlineEditorResolver::class)->resolve('status', 'Status', [
            'type' => 'select',
            'options' => [['value' => 'open', 'label' => 'Open']],
            'rules' => ['roles' => [], 'permissions' => []],
            'configure' => function (): void {
                throw new RuntimeException('La closure non deve partire.');
            },
        ], $this->offlineModel());

        $this->assertSame('select', $resolved['editor']['type']);
    }

    public function test_a_relation_field_has_no_default_editor_and_discards_the_closure(): void
    {
        $model = $this->offlineModel();
        $model->mergeCasts(['supplier_id' => 'integer']);

        $resolved = app(InlineEditorResolver::class)->resolve('supplier_id', 'Supplier', [
            'type' => null,
            'options' => [],
            'rules' => ['roles' => [], 'permissions' => []],
            'field' => 'relation_select',
            'configure' => function (): void {
                throw new RuntimeException('La closure non deve partire.');
            },
        ], $model);

        $this->assertNull($resolved);
    }

    /**
     * @param  Closure(Listing): void  $scheme
     * @param  Closure(EntityBlueprint): void  $attributes
     */
    private function adapter(Closure $scheme, Closure $attributes): DatatablesAdapter
    {
        $this->useOfflineConnection();

        $blueprint = new EntityBlueprint;
        $attributes($blueprint);
        $definition = new DefaultEditorDefinition($blueprint);
        $index = new DefaultEditorIndex($definition, $scheme);
        $adapter = app(DatatablesAdapter::class);
        $adapter->forIndex($index);
        $adapter->useRowActions(false);

        return $adapter;
    }

    private function useOfflineConnection(): void
    {
        DB::purge('sqlite');
        DB::extend('sqlite', function (): SQLiteConnection {
            return new SQLiteConnection($this->createStub(PDO::class), ':memory:', '', [
                'driver' => 'sqlite',
                'name' => 'sqlite',
                'prefix' => '',
            ]);
        });
    }

    private function offlineModel(): Model
    {
        return new class extends Model
        {
            protected $table = 'editor_probes';

            protected $connection = 'sqlite';
        };
    }
}

class ConstructedModalEditor extends InlineEditor
{
    public function __construct(string $name, string $label)
    {
        parent::__construct($name, $label);

        $this->modal('lg');
    }

    public function render(mixed $value): string
    {
        return '<input data-chikara-editor-input data-surface="'.$this->surface().'">';
    }

    public function validate(): array
    {
        return ['nullable', 'string'];
    }

    public function save(Model $model, mixed $value): void {}
}

class DefaultEditorDefinition extends EntityDefinition
{
    public static ?string $model = DefaultEditorHost::class;

    public function __construct(private EntityBlueprint $blueprint) {}

    public function scheme(): EntityBlueprint
    {
        return $this->blueprint;
    }
}

class DefaultEditorHost extends Model
{
    protected $table = 'editor_hosts';

    protected $guarded = [];

    public $timestamps = false;
}

class DefaultEditorIndex extends EntityIndex
{
    /**
     * @param  Closure(Listing): void  $scheme
     */
    public function __construct(
        EntityDefinition $definition,
        private Closure $scheme,
    ) {
        parent::__construct($definition);
    }

    public function scheme(Listing $list): void
    {
        ($this->scheme)($list);
    }

    public function order(Listing $list): void {}

    public function filters(Filters $filters): void {}

    public function query(Builder $query): void {}
}
