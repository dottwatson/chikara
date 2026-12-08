<?php

namespace Chikara\Tests;

use Chikara\Chikara;
use Chikara\Embed\Listing;
use Chikara\Entities\AbilityChecker;
use Chikara\Entities\GateAbilityChecker;
use Chikara\Http\Entities\Screens;
use Chikara\Http\Middleware\Authenticate;
use Chikara\Support\OperationGate;
use Chikara\Tests\Fixtures\User;
use Chikara\Tests\Gate\GuardedWidget;
use Chikara\Tests\Gate\OpenNote;
use Chikara\Tests\Gate\Widget;
use Chikara\Tests\GateMissing\Definition as MissingDefinition;
use Chikara\Tests\GateSheet\Row;
use Chikara\Tests\GateSheet\RowEntity;
use Chikara\Tests\GateSheet\SheetDefinition;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;

class OperationGateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Chikara::routes();

        Schema::create('gate_widgets', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('secret')->nullable();
        });
    }

    public function test_list_permission_does_not_open_update_or_delete(): void
    {
        $this->permit(1, 'notes_entity_list');
        $this->actingAs($this->user(1));
        $gate = $this->app->make(OperationGate::class);

        $this->assertTrue($gate->allows(OpenNote::class, 'list'));
        $this->assertFalse($gate->allows(OpenNote::class, 'update'));
        $this->assertFalse($gate->allows(OpenNote::class, 'delete'));
    }

    public function test_relations_return_403_without_create_or_edit(): void
    {
        $this->screens(OpenNote::class);
        $this->permit(1, 'notes_entity_list');

        $this->actingAs($this->user(1))
            ->getJson('/admin/relations/notes/widget_id')
            ->assertForbidden();
    }

    public function test_the_screen_gate_does_not_ask_the_ability_checker(): void
    {
        $checker = new class implements AbilityChecker
        {
            /** @var list<?string> */
            public array $seen = [];

            public function allows(?string $ability): bool
            {
                $this->seen[] = $ability;

                return false;
            }
        };
        $this->app->instance(AbilityChecker::class, $checker);
        $this->permit(1, 'notes_entity_list');
        $this->permit(1, 'notes_entity_delete');
        $this->actingAs($this->user(1));

        $gate = $this->app->make(OperationGate::class);

        $this->assertTrue($gate->allows(OpenNote::class, 'list'));
        $this->assertTrue($gate->allows(OpenNote::class, 'delete'));
        $this->assertFalse($gate->allows(OpenNote::class, 'edit'));
        $this->assertSame([], $checker->seen);
    }

    public function test_relations_return_403_without_create_or_edit_on_the_caller(): void
    {
        $this->screens(OpenNote::class);
        $this->permit(1, 'notes_entity_create');

        $this->actingAs($this->user(2))
            ->getJson('/admin/relations/notes/widget_id')
            ->assertForbidden();
    }

    public function test_a_guest_and_a_user_without_the_permission_are_denied(): void
    {
        $gate = $this->app->make(OperationGate::class);

        $this->assertFalse($gate->allows(OpenNote::class, 'delete'));

        $this->actingAs($this->user(1));

        $this->assertFalse($gate->allows(OpenNote::class, 'update'));
    }

    public function test_relations_return_only_the_label_when_create_is_allowed(): void
    {
        $this->screens(OpenNote::class);
        $this->widget('Ada');
        $this->permit(1, 'notes_entity_create');

        $response = $this->actingAs($this->user(1))
            ->getJson('/admin/relations/notes/widget_id')
            ->assertOk()
            ->assertJsonFragment(['text' => 'Ada']);

        $this->assertLabelsOnly($response->json());
    }

    public function test_an_unknown_screen_slug_returns_404_and_a_named_definition_does_not(): void
    {
        $this->screens();

        $this->actingAs($this->user(1))
            ->getJson('/admin/relations/missing-screen/name')
            ->assertNotFound();

        $this->app->make(OperationGate::class)->authorizeDefinition(MissingDefinition::class, 'list');
    }

    public function test_a_listing_of_another_definition_requires_list_on_the_model_screen(): void
    {
        $this->screens(RowEntity::class);
        Schema::create('gate_sheet_rows', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Row::query()->create(['name' => 'Visible row']);
        Gate::define('rows_entity_list', fn (User $user): bool => $user->id === 1);

        $this->actingAs($this->user(2));

        try {
            Listing::of(SheetDefinition::class)->actions(false)->toHtml();
            $this->fail('Senza list sulla Screen del modello la risposta è 403.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $this->actingAs($this->user(1));

        $this->assertStringContainsString(
            'Visible row',
            Listing::of(SheetDefinition::class)->actions(false)->toHtml(),
        );
    }

    public function test_the_checker_is_resolved_from_the_container(): void
    {
        $this->assertInstanceOf(GateAbilityChecker::class, $this->app->make(AbilityChecker::class));

        $checker = new class implements AbilityChecker
        {
            public function allows(?string $ability): bool
            {
                return false;
            }
        };
        $this->app->instance(AbilityChecker::class, $checker);
        $this->permit(1, 'notes_entity_list');
        $this->actingAs($this->user(1));

        $this->assertTrue($this->app->make(OperationGate::class)->allows(OpenNote::class, 'list'));
    }

    public function test_relations_return_labels_without_list_on_the_related_screen(): void
    {
        $this->screens(OpenNote::class, GuardedWidget::class);
        $this->widget('Ada');
        $this->permit(1, 'notes_entity_create');

        $response = $this->actingAs($this->user(1))
            ->getJson('/admin/relations/notes/widget_id')
            ->assertOk()
            ->assertJsonFragment(['text' => 'Ada']);

        $this->assertLabelsOnly($response->json());
    }

    public function test_relations_return_labels_when_edit_is_allowed_and_create_is_not(): void
    {
        $this->screens(OpenNote::class, GuardedWidget::class);
        $this->widget('Ada');
        $this->permit(1, 'notes_entity_edit');

        $response = $this->actingAs($this->user(1))
            ->getJson('/admin/relations/notes/widget_id')
            ->assertOk()
            ->assertJsonFragment(['text' => 'Ada']);

        $this->assertLabelsOnly($response->json());
    }

    public function test_relations_return_labels_when_the_related_model_has_no_screen(): void
    {
        $this->screens(OpenNote::class);
        $this->widget('Ada');
        $this->permit(1, 'notes_entity_edit');

        $response = $this->actingAs($this->user(1))
            ->getJson('/admin/relations/notes/widget_id')
            ->assertOk()
            ->assertJsonFragment(['text' => 'Ada']);

        $this->assertLabelsOnly($response->json());
    }

    public function test_an_empty_panel_gate_does_not_add_can_middleware(): void
    {
        config([
            'chikara.gate' => null,
        ]);
        $this->assertSame([Authenticate::class], Authenticate::middleware());

        config(['chikara.gate' => '']);
        $this->assertSame([Authenticate::class], Authenticate::middleware());

        config(['chikara.gate' => '   ']);
        $this->assertSame([Authenticate::class], Authenticate::middleware());

        config(['chikara.gate' => 'enter_panel']);
        $this->assertSame([Authenticate::class, 'can:enter_panel'], Authenticate::middleware());

        $route = $this->app->make('router')->getRoutes()->getByName('chikara.relations');
        $this->assertNotNull($route);

        foreach ($route->gatherMiddleware() as $middleware) {
            $this->assertIsString($middleware);
            $this->assertFalse(str_starts_with($middleware, 'can:'));
        }
    }

    private function screens(string ...$screens): void
    {
        config(['chikara.screens' => $screens]);
        $this->app->make(Screens::class)->flush();
    }

    private function user(int $id): User
    {
        $user = new User;
        $user->id = $id;

        return $user;
    }

    private function permit(int $id, string $ability): void
    {
        Gate::define($ability, fn (User $user): bool => $user->id === $id);
    }

    private function widget(string $name): void
    {
        Widget::query()->create([
            'name' => $name,
            'secret' => 'hidden-secret',
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function assertLabelsOnly(array $rows): void
    {
        $this->assertNotSame([], $rows);

        foreach ($rows as $row) {
            $this->assertSame(['id', 'text', 'html'], array_keys($row));
            $this->assertStringNotContainsString('hidden-secret', (string) json_encode($row));
        }
    }
}

namespace Chikara\Tests\Gate;

use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\EntityCreate;
use Chikara\EntityDefinition;
use Chikara\Http\Entities\EntityScreen;
use Illuminate\Database\Eloquent\Model;

class Note extends Model
{
    protected $table = 'gate_notes';

    protected $guarded = [];

    public $timestamps = false;
}

class Widget extends Model
{
    protected $table = 'gate_widgets';

    protected $guarded = [];

    public $timestamps = false;
}

class LinkedDefinition extends EntityDefinition
{
    public static ?string $model = Note::class;

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();
        $scheme->foreignId('widget_id')->belongsTo('widget', Widget::class);

        return $scheme;
    }
}

class Create extends EntityCreate
{
    /**
     * @return list<EntityBlueprintAttribute>
     */
    public function scheme(): array
    {
        $scheme = $this->definition()->scheme();
        $scheme->attribute('widget_id')->field('relation_search')->setting('label', 'name');

        return $scheme->all();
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
}

class OpenNote extends EntityScreen
{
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
        return LinkedDefinition::class;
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

class GuardedWidget extends EntityScreen
{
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

namespace Chikara\Tests\GateMissing;

use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\EntityDefinition;
use Chikara\EntityEdit;
use Illuminate\Database\Eloquent\Model;

class Record extends Model
{
    protected $table = 'gate_missing';

    protected $guarded = [];

    public $timestamps = false;
}

class Definition extends EntityDefinition
{
    public static ?string $model = Record::class;

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();

        return $scheme;
    }
}

class Edit extends EntityEdit
{
    /**
     * @return list<EntityBlueprintAttribute>
     */
    public function scheme(): array
    {
        return [];
    }
}

namespace Chikara\Tests\GateSheet;

use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\Filters;
use Chikara\Entities\Listing;
use Chikara\EntityDefinition;
use Chikara\EntityIndex;
use Chikara\Http\Entities\EntityScreen;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Row extends Model
{
    protected $table = 'gate_sheet_rows';

    protected $guarded = [];

    public $timestamps = false;
}

class SheetDefinition extends EntityDefinition
{
    public static ?string $model = Row::class;

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();
        $scheme->string('name');

        return $scheme;
    }
}

class HomeDefinition extends EntityDefinition
{
    public static ?string $model = Row::class;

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
        $list->column('name');
    }

    public function order(Listing $list): void
    {
        $list->order('name');
    }

    public function filters(Filters $filters): void {}

    public function query(Builder $query): void {}
}

class RowEntity extends EntityScreen
{
    public static function slug(): string
    {
        return 'rows';
    }

    public static function model(): string
    {
        return Row::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return HomeDefinition::class;
    }

    public function singular(): string
    {
        return 'Riga';
    }

    public function plural(): string
    {
        return 'Righe';
    }
}
