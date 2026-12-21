<?php

namespace Chikara\Tests;

use Chikara\Console\ColumnField;
use Chikara\Console\EntityScaffolder;

class EntityScaffolderTest extends TestCase
{
    public function test_model_disables_timestamps_casts_json_and_declares_foreign_methods(): void
    {
        $source = $this->scaffolder()->model();

        $this->assertStringContainsString('public $timestamps = false;', $source);
        $this->assertStringContainsString("'payload' => 'array'", $source);
        $this->assertStringContainsString('public function supplier(): BelongsTo', $source);
        $this->assertStringContainsString("return \$this->belongsTo(Supplier::class, 'supplier_id');", $source);
        $this->assertStringContainsString('public function backupSupplier(): BelongsTo', $source);
        $this->assertStringContainsString("return \$this->belongsTo(Supplier::class, 'backup_supplier_id');", $source);
    }

    public function test_scheme_links_a_foreign_key_only_when_a_label_is_known(): void
    {
        $definition = $this->scaffolder()->definition();
        $form = $this->scaffolder()->formClass('Create', 'EntityCreate');

        $this->assertStringContainsString("belongsTo('supplier', Supplier::class)", $definition);
        $this->assertStringContainsString("foreignId('backup_supplier_id')", $definition);
        $this->assertStringNotContainsString("belongsTo('backupSupplier'", $definition);
        $this->assertStringContainsString("attribute('supplier_id');", $form);
        $this->assertStringContainsString("setting('label', 'name')", $form);
        $this->assertStringNotContainsString("attribute('backup_supplier_id');\n        \$attribute->field()->setting('label'", $form);
    }

    public function test_definition_uses_name_as_the_label_column(): void
    {
        $source = $this->scaffolder()->definition();

        $this->assertStringContainsString("public static ?string \$label = 'name';", $source);
    }

    public function test_definition_without_a_text_column_has_no_label(): void
    {
        $source = $this->scaffolder([$this->column('quantity', 'number')])->definition();

        $this->assertStringNotContainsString('$label', $source);
    }

    public function test_text_column_keeps_its_length(): void
    {
        $source = $this->scaffolder()->definition();

        $this->assertStringContainsString("string('body', 65535)", $source);
    }

    public function test_index_stub_leaves_the_inline_editor_off(): void
    {
        $source = $this->scaffolder()->indexClass();

        $this->assertStringContainsString("\$list->column('name')->label('Name');", $source);
        $this->assertStringNotContainsString('->editor(false)', $source);
    }

    public function test_generated_index_controller_returns_the_slug_view_with_the_listing(): void
    {
        $source = $this->scaffolder()->endpoints()[app_path('Http/Controllers/Entities/Widget/WidgetIndexController.php')];

        $this->assertStringContainsString('widgets.index', $source);
        $this->assertStringContainsString('Listing::of(Definition::class)', $source);
        $this->assertStringContainsString('forScreen($this->listingContext())', $source);
        $this->assertStringContainsString('$this->indexHeading()', $source);
        $this->assertStringContainsString('$this->tableAdapter()', $source);
    }

    public function test_generated_views_print_the_listing_and_the_form(): void
    {
        $views = $this->scaffolder()->views();

        $this->assertArrayHasKey(resource_path('views/widgets/index.blade.php'), $views);
        $this->assertArrayHasKey(resource_path('views/widgets/create.blade.php'), $views);
        $this->assertArrayHasKey(resource_path('views/widgets/edit.blade.php'), $views);
        $this->assertArrayNotHasKey(resource_path('views/widgets/show.blade.php'), $views);
        $this->assertStringContainsString('$listing', $views[resource_path('views/widgets/index.blade.php')]);
        $this->assertStringContainsString('$actions', $views[resource_path('views/widgets/index.blade.php')]);
        $this->assertStringContainsString('hasVisible()', $views[resource_path('views/widgets/index.blade.php')]);
        $this->assertStringContainsString('$form', $views[resource_path('views/widgets/create.blade.php')]);
        $this->assertStringContainsString('$actions', $views[resource_path('views/widgets/create.blade.php')]);
    }

    public function test_generated_create_controller_builds_the_screen_form_embed(): void
    {
        $source = $this->scaffolder()->endpoints()[app_path('Http/Controllers/Entities/Widget/WidgetCreateController.php')];

        $this->assertStringContainsString('Form::create(Definition::class)->forScreen()', $source);
        $this->assertStringContainsString('widgets.create', $source);
        $this->assertStringContainsString('$this->createHeading($form)', $source);
    }

    public function test_patch_menu_inserts_into_a_one_line_empty_array(): void
    {
        $patched = $this->scaffolder()->patchMenu("<?php\n\nreturn [];\n");

        $this->assertStringContainsString('// @chikara:menu-begin widgets', $patched);
        $this->assertStringContainsString('WidgetEntity::class', $patched);
        $this->assertStringContainsString("];\n", $patched);
    }

    public function test_index_does_not_replace_a_foreign_key_filter(): void
    {
        $source = $this->scaffolder()->indexClass();

        $this->assertStringContainsString("filter('name')", $source);
        $this->assertStringNotContainsString("filter('supplier_id')", $source);
        $this->assertStringNotContainsString("filter('backup_supplier_id')", $source);
    }

    public function test_timestamps_stay_enabled_when_the_table_has_both_columns(): void
    {
        $source = $this->scaffolder(timestamps: true)->model();

        $this->assertStringNotContainsString('$timestamps', $source);
    }

    public function test_interpret_assigns_the_text_type_limit(): void
    {
        $column = ColumnField::interpret([
            'name' => 'body',
            'type_name' => 'text',
            'type' => 'text',
            'nullable' => true,
            'auto_increment' => false,
            'generation' => null,
        ]);

        $this->assertInstanceOf(ColumnField::class, $column);
        $this->assertSame(65535, $column->max);
    }

    public function test_label_name_prefers_name_over_another_text_column(): void
    {
        $label = ColumnField::labelName([
            $this->column('code', 'text'),
            $this->column('name', 'text'),
        ]);

        $this->assertSame('name', $label);
    }

    /**
     * @param  list<ColumnField>|null  $columns
     */
    private function scaffolder(?array $columns = null, bool $timestamps = false): EntityScaffolder
    {
        return new EntityScaffolder(
            namespace: 'Chikara\\Tests\\Fixtures\\Scaffold',
            table: 'widgets',
            class: 'Widget',
            singular: 'Widget',
            plural: 'Widgets',
            slug: 'widgets',
            list: true,
            operations: ['create', 'update'],
            softDeletes: false,
            primaryKey: 'id',
            incrementing: true,
            columns: $columns ?? [
                $this->column('code', 'text'),
                $this->column('name', 'text'),
                $this->column('body', 'text', max: 65535),
                $this->column('payload', 'text', json: true),
                $this->column('supplier_id', 'number', foreignTable: 'suppliers'),
                $this->column('backup_supplier_id', 'number', foreignTable: 'suppliers'),
                $this->column('quantity', 'number'),
            ],
            timestamps: $timestamps,
            relationLabels: ['supplier_id' => 'name'],
        );
    }

    private function column(
        string $name,
        string $kind,
        ?int $max = null,
        bool $json = false,
        ?string $foreignTable = null,
    ): ColumnField {
        return new ColumnField(
            name: $name,
            label: ucfirst($name),
            kind: $kind,
            required: true,
            filter: 'text',
            options: [],
            max: $max,
            cast: null,
            json: $json,
            foreignTable: $foreignTable,
        );
    }
}

namespace Chikara\Tests\Fixtures\Scaffold\Models;

class Supplier {}
