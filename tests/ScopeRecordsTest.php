<?php

namespace Chikara\Tests;

use Chikara\Chikara;
use Chikara\Embed\Form;
use Chikara\Embed\Listing;
use Chikara\Http\Entities\Screens;
use Chikara\Tests\Fixtures\User;
use Chikara\Tests\Scope\Definition;
use Chikara\Tests\Scope\Note;
use Chikara\Tests\Scope\NoteController;
use Chikara\Tests\Scope\NoteEntity;
use Chikara\Tests\Scope\Widget;
use Chikara\Tests\Scope\WidgetEntity;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Yajra\DataTables\DataTablesServiceProvider;

class ScopeRecordsTest extends TestCase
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

    private Note $visible;

    private Note $hidden;

    protected function setUp(): void
    {
        parent::setUp();

        Chikara::routes();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        config([
            'chikara.screens' => [NoteEntity::class, WidgetEntity::class],
        ]);
        $this->app->make(Screens::class)->flush();

        Schema::create('scoped_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        Schema::create('scoped_widgets', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        $this->visible = Note::query()->create(['name' => 'Visible note']);
        $this->hidden = Note::query()->create(['name' => 'Hidden note']);

        Route::middleware('web')->group(function (): void {
            Route::get('/notes', [NoteController::class, 'index'])->name('chikara.notes.index');
            Route::post('/notes/rows', [NoteController::class, 'rows'])->name('chikara.notes.rows');
            Route::get('/notes/create', fn () => 'create')->name('chikara.notes.create');
            Route::get('/notes/edit/{id}', [NoteController::class, 'edit'])->name('chikara.notes.edit');
            Route::match(['put', 'patch'], '/notes/update/{id}', fn () => 'saved')->name('chikara.notes.update');
            Route::delete('/notes/delete/{id}', [NoteController::class, 'delete'])->name('chikara.notes.delete');
            Route::get('/notes/show/{id}', [NoteController::class, 'show'])->name('chikara.notes.show');
            Route::patch('/notes/inline/{id}', [NoteController::class, 'inline'])->name('chikara.notes.inline');
            Route::get('/embed/show/{id}', fn (string $id) => Form::show(Definition::class, $id)->toHtml());
            Route::get('/embed/list', fn () => Listing::of(Definition::class)->actions(false)->toHtml());
        });
    }

    public function test_the_list_hides_a_record_outside_the_scope(): void
    {
        $names = collect($this->postJson('/notes/rows', [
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
        ])->assertOk()->json('data'))->pluck('name');

        $this->assertTrue($names->contains('Visible note'));
        $this->assertFalse($names->contains('Hidden note'));
    }

    public function test_edit_returns_404_for_a_record_outside_the_scope(): void
    {
        $this->get('/notes/edit/'.$this->visible->getKey())
            ->assertOk()
            ->assertSee('Visible note');

        $this->get('/notes/edit/'.$this->hidden->getKey())
            ->assertNotFound();
    }

    public function test_delete_returns_404_and_keeps_a_record_outside_the_scope(): void
    {
        $this->delete('/notes/delete/'.$this->hidden->getKey())
            ->assertNotFound();

        $this->assertNotNull(Note::query()->find($this->hidden->getKey()));
        $this->assertSame('Hidden note', Note::query()->find($this->hidden->getKey())?->name);
    }

    public function test_inline_edit_returns_404_for_a_record_outside_the_scope(): void
    {
        $this->patch('/notes/inline/'.$this->hidden->getKey(), [
            'column' => 'name',
            'value' => 'Changed',
        ])->assertNotFound();

        $this->assertSame('Hidden note', Note::query()->find($this->hidden->getKey())?->name);
    }

    public function test_show_returns_404_for_a_record_outside_the_scope(): void
    {
        $this->get('/notes/show/'.$this->visible->getKey())
            ->assertOk()
            ->assertSee('Visible note');

        $this->get('/notes/show/'.$this->hidden->getKey())
            ->assertNotFound();
    }

    public function test_embed_show_returns_404_for_a_record_outside_the_scope(): void
    {
        $this->get('/embed/show/'.$this->visible->getKey())
            ->assertOk()
            ->assertSee('Visible note');

        $this->get('/embed/show/'.$this->hidden->getKey())
            ->assertNotFound();
    }

    public function test_embed_list_hides_a_record_outside_the_scope(): void
    {
        $this->get('/embed/list')
            ->assertOk()
            ->assertSee('Visible note')
            ->assertDontSee('Hidden note');
    }

    public function test_relations_hide_a_record_outside_the_scope(): void
    {
        Widget::query()->create(['name' => 'Visible widget']);
        Widget::query()->create(['name' => 'Hidden widget']);

        $user = new User;
        $user->id = 1;

        $rows = collect($this->actingAs($user)
            ->getJson('/admin/relations/notes/widget_id')
            ->assertOk()
            ->json());

        $this->assertNotNull($rows->firstWhere('text', 'Visible widget'));
        $this->assertNull($rows->firstWhere('text', 'Hidden widget'));
    }
}

namespace Chikara\Tests\Scope;

use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\Entities\Filters;
use Chikara\Entities\Listing as ColumnListing;
use Chikara\EntityCreate;
use Chikara\EntityDefinition;
use Chikara\EntityDelete;
use Chikara\EntityEdit;
use Chikara\EntityIndex;
use Chikara\EntityShow;
use Chikara\Http\Controllers\EntityController;
use Chikara\Http\Entities\EntityScreen;
use Chikara\Tests\Support\AllowsAllOperations;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class Note extends Model
{
    protected $table = 'scoped_notes';

    protected $guarded = [];

    public $timestamps = false;
}

class Widget extends Model
{
    protected $table = 'scoped_widgets';

    protected $guarded = [];

    public $timestamps = false;
}

class Definition extends EntityDefinition
{
    public static ?string $model = Note::class;

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();
        $scheme->string('name');

        return $scheme;
    }

    public function scopeRecords(Builder $query): void
    {
        $query->where('name', 'Visible note');
    }
}

class WidgetDefinition extends EntityDefinition
{
    public static ?string $model = Widget::class;

    public static ?string $label = 'name';

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();
        $scheme->string('name');

        return $scheme;
    }

    public function scopeRecords(Builder $query): void
    {
        $query->where('name', 'Visible widget');
    }
}

class Index extends EntityIndex
{
    public function scheme(ColumnListing $list): void
    {
        $list->column('name');
    }

    public function order(ColumnListing $list): void
    {
        $list->order('name');
    }

    public function filters(Filters $filters): void {}

    public function query(Builder $query): void {}
}

class Create extends EntityCreate
{
    /**
     * @return list<EntityBlueprintAttribute>
     */
    public function scheme(): array
    {
        $scheme = $this->definition()->scheme();
        $scheme->foreignId('widget_id')->belongsTo('widget', Widget::class);
        $scheme->attribute('widget_id')->field('relation_search')->setting('label', 'name');

        return $scheme->all();
    }
}

class Edit extends EntityEdit
{
    /**
     * @return list<EntityBlueprintAttribute>
     */
    public function scheme(): array
    {
        return $this->definition()->scheme()->all();
    }
}

class Delete extends EntityDelete {}

class Show extends EntityShow
{
    /**
     * @return list<EntityBlueprintAttribute>
     */
    public function scheme(): array
    {
        return $this->definition()->scheme()->all();
    }
}

class NoteEntity extends EntityScreen
{
    use AllowsAllOperations;

    public static function slug(): string
    {
        return 'notes';
    }

    public static function model(): string
    {
        return Note::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return Definition::class;
    }

    public function singular(): string
    {
        return 'Nota';
    }

    public function plural(): string
    {
        return 'Note';
    }
}

class WidgetEntity extends EntityScreen
{
    use AllowsAllOperations;

    public static function slug(): string
    {
        return 'widgets';
    }

    public static function model(): string
    {
        return Widget::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return WidgetDefinition::class;
    }

    public function singular(): string
    {
        return 'Widget';
    }

    public function plural(): string
    {
        return 'Widgets';
    }
}

class NoteController extends EntityController
{
    protected function entity(): string
    {
        return NoteEntity::class;
    }

    public function edit(Definition $definition, string $id): string
    {
        $this->authorizeOperation('edit');

        return (string) $definition->getEditDefinition()->buildForm($id)->model?->getAttribute('name');
    }

    public function delete(Definition $definition, Request $request, string $id): RedirectResponse
    {
        $this->authorizeOperation('delete');

        return $definition->getDeleteDefinition()->remove($request, $id);
    }

    public function show(Definition $definition, string $id): string
    {
        $this->authorizeOperation('show');

        return (string) $this->find($id)->getAttribute('name');
    }

    public function inline(Request $request, string $id): Responsable
    {
        return $this->inlineRecord($request, $id);
    }
}
