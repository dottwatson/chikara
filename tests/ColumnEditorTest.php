<?php

namespace Chikara\Tests;

use Chikara\DataTables\InlineEditor;
use Chikara\DataTables\ListedColumns;
use Chikara\Entities\AbilityChecker;
use Chikara\Entities\Column;
use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\Filters;
use Chikara\Entities\Listing;
use Chikara\EntityDefinition;
use Chikara\EntityIndex;
use Chikara\EntityList;
use Chikara\Tests\Fixtures\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class ColumnEditorTest extends TestCase
{
    public function test_an_attribute_column_without_editor_is_not_editable(): void
    {
        $listed = $this->listed(function (Listing $list): void {
            $list->column('name');
        });

        $this->assertSame(false, $listed['columns']['name']['editor']);
        $this->assertArrayNotHasKey('editable', $listed['drawn']['name']);
    }

    public function test_editor_true_turns_on_the_default_editor_of_an_attribute_column(): void
    {
        $listed = $this->listed(function (Listing $list): void {
            $list->column('name')->editor(true);
        });

        $this->assertNull($listed['columns']['name']['editor']);
        $this->assertSame(true, $listed['drawn']['name']['editable']);
    }

    public function test_editor_without_arguments_turns_on_the_default_editor_of_an_attribute_column(): void
    {
        $listed = $this->listed(function (Listing $list): void {
            $list->column('name')->editor();
        });

        $this->assertNull($listed['columns']['name']['editor']);
        $this->assertSame(true, $listed['drawn']['name']['editable']);
    }

    public function test_editor_false_turns_off_an_attribute_column(): void
    {
        $listed = $this->listed(function (Listing $list): void {
            $list->column('name')->editor(true)->editor(false);
        });

        $this->assertSame(false, $listed['columns']['name']['editor']);
        $this->assertArrayNotHasKey('editable', $listed['drawn']['name']);
    }

    public function test_editor_class_is_used_for_an_attribute_column(): void
    {
        $listed = $this->listed(function (Listing $list): void {
            $list->column('name')->editor(SampleInlineEditor::class);
        });

        $this->assertSame(SampleInlineEditor::class, $listed['columns']['name']['editor']);
        $this->assertSame(SampleInlineEditor::class, $listed['drawn']['name']['editable']);
    }

    public function test_editor_false_discards_a_closure_even_when_one_was_already_registered(): void
    {
        $listed = $this->listed(function (Listing $list): void {
            $list->column('name')
                ->editor(SampleInlineEditor::class, function (InlineEditor $editor): void {
                    $editor->inline();
                })
                ->editor(false, function (InlineEditor $editor): void {
                    $editor->offcanvas('end', '40vw');
                });
        });

        $this->assertSame(false, $listed['columns']['name']['editor']);
        $this->assertArrayNotHasKey('editorConfigure', $listed['columns']['name']);
        $this->assertArrayNotHasKey('editable', $listed['drawn']['name']);
        $this->assertArrayNotHasKey('editorConfigure', $listed['drawn']['name']);
    }

    public function test_editor_true_with_a_closure_on_a_custom_column_keeps_the_stored_state(): void
    {
        $kept = function (InlineEditor $editor): void {
            $editor->inline();
        };
        $column = Column::custom('note')->editor(SampleInlineEditor::class, $kept);

        $column->editor(true, function (InlineEditor $editor): void {
            $editor->offcanvas('end', '40vw');
        });

        $this->assertSame(SampleInlineEditor::class, $column->resolvedEditor());
        $this->assertSame($kept, $column->resolvedEditorConfigure());
    }

    public function test_a_closure_as_the_only_editor_argument_turns_on_the_default_editor(): void
    {
        $configure = function (InlineEditor $editor): void {
            $editor->inline();
        };
        $listed = $this->listed(function (Listing $list) use ($configure): void {
            $list->column('name')->editor($configure);
        });

        $this->assertNull($listed['columns']['name']['editor']);
        $this->assertSame($configure, $listed['columns']['name']['editorConfigure']);
    }

    public function test_editor_rejects_a_class_that_is_not_an_inline_editor(): void
    {
        $column = Column::fromAttribute((new EntityBlueprint)->string('name'));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('stdClass');

        $column->editor(stdClass::class);
    }

    public function test_editor_true_on_a_custom_column_stays_off(): void
    {
        $column = Column::custom('note');

        $column->editor(true);
        $column->editor();

        $this->assertSame(false, $column->resolvedEditor());
    }

    public function test_editor_true_on_a_custom_column_keeps_an_editor_class(): void
    {
        $column = Column::custom('note')->editor(SampleInlineEditor::class);

        $column->editor(true);

        $this->assertSame(SampleInlineEditor::class, $column->resolvedEditor());
    }

    public function test_an_unmanageable_attribute_stays_off_when_the_column_asks_for_an_editor(): void
    {
        $blueprint = new EntityBlueprint;
        $blueprint->string('plain')->manageable(false);
        $blueprint->string('notes')->manageable(false);

        $listed = $this->listed(function (Listing $list): void {
            $list->column('plain')->editor(true);
            $list->column('notes')->editor(SampleInlineEditor::class);
        }, $blueprint);

        $this->assertSame(false, $listed['columns']['plain']['editor']);
        $this->assertSame(false, $listed['columns']['notes']['editor']);
        $this->assertArrayNotHasKey('editable', $listed['drawn']['plain']);
        $this->assertArrayNotHasKey('editable', $listed['drawn']['notes']);
    }

    /**
     * @param  Closure(Listing): void  $scheme
     * @return array{columns: array<string, array<string, mixed>>, drawn: array<string, array<string, mixed>>}
     */
    private function listed(Closure $scheme, ?EntityBlueprint $blueprint = null): array
    {
        if ($blueprint === null) {
            $blueprint = new EntityBlueprint;
            $blueprint->string('name');
        }

        $definition = new EditorProbeDefinition($blueprint);
        $index = new EditorProbeIndex($definition, $scheme);
        $list = EntityList::fromIndex($index, app(AbilityChecker::class));

        return [
            'columns' => $this->byName($list->columns()),
            'drawn' => $this->byName((new ListedColumns)->translate($list->columns(), [])),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, array<string, mixed>>
     */
    private function byName(array $rows): array
    {
        $byName = [];

        foreach ($rows as $row) {
            $byName[$row['name']] = $row;
        }

        return $byName;
    }
}

class SampleInlineEditor extends InlineEditor
{
    public function render(mixed $value): string
    {
        return '';
    }

    public function validate(): array
    {
        return ['nullable', 'string'];
    }

    public function save(Model $model, mixed $value): void {}
}

class EditorProbeDefinition extends EntityDefinition
{
    public static ?string $model = User::class;

    public function __construct(private EntityBlueprint $blueprint) {}

    public function scheme(): EntityBlueprint
    {
        return $this->blueprint;
    }
}

class EditorProbeIndex extends EntityIndex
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
