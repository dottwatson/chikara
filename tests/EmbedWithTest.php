<?php

namespace Chikara\Tests;

use Chikara\Chikara;
use Chikara\DataTables\DatatablesAdapter;
use Chikara\Embed\Constraint;
use Chikara\Embed\Form;
use Chikara\Embed\Listing;
use Chikara\Embed\Sign;
use Chikara\Tables\Adapter;
use Chikara\Tables\StaticAdapter;
use Chikara\Tests\Fixtures\User;
use Chikara\Tests\WithEmbed\Definition;
use Chikara\Tests\WithEmbed\Index;
use Chikara\Tests\WithEmbed\Item;
use Chikara\Tests\WithEmbed\ItemController;
use Chikara\Tests\WithEmbed\ItemEntity;
use Chikara\Tests\WithEmbed\Related;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Yajra\DataTables\DataTablesServiceProvider;

class EmbedWithTest extends TestCase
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

    private Item $row;

    protected function setUp(): void
    {
        parent::setUp();

        Chikara::routes();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->registerScreens(ItemEntity::class);
        Index::$seen = null;

        Schema::create('with_items', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('related_id')->nullable();
        });

        Schema::create('with_related', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        $this->row = Item::query()->create(['name' => 'Visible item']);
        Related::query()->create(['name' => 'Related label']);

        Route::middleware('web')->group(function (): void {
            Route::get('/with-items', [ItemController::class, 'index'])->name('chikara.with-items.index');
            Route::match(['get', 'post'], '/with-items/rows', [ItemController::class, 'rows'])->name('chikara.with-items.rows');
            Route::get('/with-items/create', [ItemController::class, 'create'])->name('chikara.with-items.create');
            Route::post('/with-items/store', [ItemController::class, 'store'])->name('chikara.with-items.store');
            Route::get('/with-items/edit/{id}', [ItemController::class, 'edit'])->name('chikara.with-items.edit');
            Route::match(['put', 'patch'], '/with-items/update/{id}', [ItemController::class, 'update'])->name('chikara.with-items.update');
            Route::delete('/with-items/delete/{id}', [ItemController::class, 'delete'])->name('chikara.with-items.delete');
            Route::get('/with-items/show/{id}', [ItemController::class, 'show'])->name('chikara.with-items.show');
            Route::get('/embed/with-list', fn () => Listing::of(Definition::class)->adapter(DatatablesAdapter::class)->with(['hide_delete' => true, 'mode' => 'strict'])->toHtml());
            Route::get('/embed/plain-list', fn () => Listing::of(Definition::class)->adapter(DatatablesAdapter::class)->toHtml());
            Route::get('/embed/static-list', fn () => Listing::of(Definition::class)->adapter(StaticAdapter::class)->with(['hide_delete' => true])->toHtml());
            Route::get('/embed/with-create', fn () => Form::create(Definition::class)->with(['mode' => 'strict', 'show_related' => true])->toHtml());
            Route::get('/embed/plain-create', fn () => Form::create(Definition::class)->toHtml());
        });

        Route::getRoutes()->refreshNameLookups();

        foreach (['list', 'create', 'edit', 'show', 'delete', 'store', 'update'] as $operation) {
            $this->permit(1, 'with-items_entity_'.$operation);
        }
    }

    public function test_with_merges_keys_and_the_later_value_wins(): void
    {
        $listing = Listing::of(Definition::class)
            ->with(['mode' => 'draft', 'keep' => 1])
            ->with(['mode' => 'strict', 'extra' => ['nested' => true]]);

        $token = Constraint::decrypt((new Constraint(
            definition: Definition::class,
            columns: null,
            wheres: [],
            actions: true,
            adapter: StaticAdapter::class,
            with: ['mode' => 'strict', 'keep' => 1, 'extra' => ['nested' => true]],
        ))->token());

        $this->actingAs($this->user(1));
        $html = $listing->adapter(StaticAdapter::class)->actions(false)->toHtml();
        $restored = Listing::fromToken($this->listingToken($html));

        $this->assertSame('strict', $token->with['mode']);
        $this->assertSame(1, $token->with['keep']);
        $this->assertSame(['nested' => true], $token->with['extra']);
        $this->assertStringContainsString('Visible item', $html);
        $this->assertSame('strict', Constraint::decrypt($this->listingToken($html))->with['mode']);
        $this->assertInstanceOf(Listing::class, $restored);
    }

    public function test_with_rejects_objects_resources_and_closures(): void
    {
        $this->assertInvalidWith(fn () => Listing::of(Definition::class)->with(['item' => new \stdClass]));
        $this->assertInvalidWith(fn () => Form::create(Definition::class)->with(['run' => fn (): string => 'no']));
        $handle = fopen('php://memory', 'r');
        $this->assertNotFalse($handle);
        $this->assertInvalidWith(fn () => Listing::of(Definition::class)->with(['handle' => $handle]));
        fclose($handle);
        $this->assertInvalidWith(fn () => Listing::of(Definition::class)->with(['plain', 'list']));
    }

    public function test_listing_token_round_trips_the_bag_and_an_old_token_is_empty(): void
    {
        $this->travelTo('2026-01-01 00:00:00');

        $decoded = Constraint::decrypt((new Constraint(
            definition: Definition::class,
            columns: null,
            wheres: [],
            actions: false,
            adapter: DatatablesAdapter::class,
            with: ['hide_delete' => true],
        ))->token());

        $legacy = Crypt::encryptString((string) json_encode([
            'definition' => Definition::class,
            'columns' => null,
            'wheres' => [],
            'actions' => false,
            'adapter' => DatatablesAdapter::class,
            'context' => null,
            'allow' => null,
            'exp' => now()->addHour()->getTimestamp(),
        ]));

        $this->assertSame(['hide_delete' => true], $decoded->with);
        $this->assertSame([], Constraint::decrypt($legacy)->with);
        $this->assertSame([], Constraint::decrypt($legacy)->with);
    }

    public function test_a_malformed_listing_bag_is_not_found(): void
    {
        $broken = Crypt::encryptString((string) json_encode([
            'definition' => Definition::class,
            'columns' => null,
            'wheres' => [],
            'actions' => false,
            'adapter' => DatatablesAdapter::class,
            'context' => null,
            'allow' => null,
            'with' => 'nope',
            'exp' => now()->addHour()->getTimestamp(),
        ]));

        try {
            Constraint::decrypt($broken);
            $this->fail('with malformato doveva rispondere 404.');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }
    }

    public function test_embed_datatables_rows_bind_the_bag_on_index_and_adapter(): void
    {
        $html = $this->actingAs($this->user(1))
            ->get('/embed/with-list')
            ->assertOk()
            ->getContent();

        $this->assertIsString($html);
        $token = $this->listingToken($html);

        $payload = $this->actingAs($this->user(1))
            ->postJson('/with-items/rows', [...$this->draw(), '_chikara_embed' => $token])
            ->assertOk()
            ->json();

        $this->assertIsArray($payload);
        $this->assertSame(['hide_delete' => true, 'mode' => 'strict'], Index::$seen);
        $this->assertIsString($payload['data'][0]['actions'] ?? null);
        $this->assertStringNotContainsString('data-chikara-delete', (string) $payload['data'][0]['actions']);
        $this->assertStringContainsString('/with-items/edit/', (string) $payload['data'][0]['actions']);
    }

    public function test_static_adapter_embed_html_sees_the_bag(): void
    {
        $html = $this->actingAs($this->user(1))
            ->get('/embed/static-list')
            ->assertOk()
            ->getContent();

        $this->assertIsString($html);
        $this->assertSame(['hide_delete' => true], Index::$seen);
        $this->assertStringContainsString('Visible item', $html);
        $this->assertStringNotContainsString('data-chikara-delete', $html);
        $this->assertStringContainsString('/with-items/edit/', $html);
    }

    public function test_missing_with_returns_an_empty_collection(): void
    {
        $this->actingAs($this->user(1));
        $adapter = Adapter::open(new Definition, StaticAdapter::class);

        $this->assertTrue($adapter->getWith()->isEmpty());
        $this->assertInstanceOf(Collection::class, $adapter->getWith());

        $html = Listing::of(Definition::class)->adapter(StaticAdapter::class)->toHtml();

        $this->assertSame([], Index::$seen);
        $this->assertStringContainsString('data-chikara-delete', $html);
    }

    public function test_actions_false_still_skips_row_actions(): void
    {
        $this->actingAs($this->user(1));
        Index::$seen = ['called' => false];

        $html = Listing::of(Definition::class)
            ->adapter(StaticAdapter::class)
            ->with(['hide_delete' => true])
            ->actions(false)
            ->toHtml();

        $this->assertSame(['called' => false], Index::$seen);
        $this->assertStringNotContainsString('data-chikara-delete', $html);
    }

    public function test_form_sign_round_trips_the_bag_and_an_old_sign_is_empty(): void
    {
        $this->travelTo('2026-01-01 00:00:00');

        $decoded = Sign::decrypt((new Sign(
            definition: Definition::class,
            operation: 'create',
            id: null,
            allow: null,
            with: ['mode' => 'strict'],
        ))->token());

        $legacy = Crypt::encryptString((string) json_encode([
            'definition' => Definition::class,
            'operation' => 'create',
            'id' => null,
            'allow' => null,
            'exp' => now()->addHour()->getTimestamp(),
        ]));

        $html = $this->actingAs($this->user(1))
            ->get('/embed/with-create')
            ->assertOk()
            ->getContent();

        $this->assertSame(['mode' => 'strict'], $decoded->with);
        $this->assertSame([], Sign::decrypt($legacy)->with);
        $this->assertIsString($html);
        $this->assertStringContainsString('bag-strict', $html);
        $this->assertSame(['mode' => 'strict', 'show_related' => true], Sign::decrypt($this->formSign($html))->with);
    }

    public function test_a_malformed_form_bag_is_not_found(): void
    {
        $broken = Crypt::encryptString((string) json_encode([
            'definition' => Definition::class,
            'operation' => 'create',
            'id' => null,
            'allow' => null,
            'with' => ['not-associative'],
            'exp' => now()->addHour()->getTimestamp(),
        ]));

        try {
            Sign::decrypt($broken);
            $this->fail('with malformato doveva rispondere 404.');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }
    }

    public function test_persist_and_validation_use_the_bag_from_the_sign(): void
    {
        $sign = $this->formSign($this->actingAs($this->user(1))->get('/embed/with-create')->assertOk()->getContent());

        $this->actingAs($this->user(1))
            ->from('/embed/with-create')
            ->post('/with-items/store', ['name' => 'Saved', Sign::FIELD => $sign])
            ->assertRedirect();

        $this->assertSame('Saved', Item::query()->where('name', 'Saved')->value('name'));

        $this->actingAs($this->user(1))
            ->from('/embed/with-create')
            ->post('/with-items/store', ['name' => 'Rejected', Sign::FIELD => $this->formSign(
                Form::create(Definition::class)->with(['mode' => 'deny'])->toHtml()
            )])
            ->assertSessionHasErrors('name');

        $this->assertNull(Item::query()->where('name', 'Rejected')->value('name'));
    }

    public function test_fragment_validation_restores_the_bag_from_the_sign(): void
    {
        $sign = $this->formSign($this->actingAs($this->user(1))->get('/embed/with-create')->assertOk()->getContent());

        $html = $this->actingAs($this->user(1))
            ->post('/with-items/store', [
                'name' => '',
                '_chikara_fragment' => '1',
                Sign::FIELD => $sign,
            ], [
                'X-Chikara-Fragment' => '1',
            ])
            ->assertStatus(422)
            ->getContent();

        $this->assertIsString($html);
        $this->assertStringContainsString('bag-strict', $html);
        $this->assertSame(['mode' => 'strict', 'show_related' => true], Sign::decrypt($this->formSign($html))->with);
        $this->assertSame(1, Item::query()->count());
    }

    public function test_get_with_does_not_require_the_app_to_decrypt_the_sign(): void
    {
        $html = $this->actingAs($this->user(1))
            ->get('/embed/with-create')
            ->assertOk()
            ->getContent();

        $this->assertIsString($html);
        $this->assertStringContainsString('bag-strict', $html);

        $plain = $this->actingAs($this->user(1))
            ->get('/embed/plain-create')
            ->assertOk()
            ->getContent();

        $this->assertIsString($plain);
        $this->assertStringNotContainsString('bag-strict', $plain);
    }

    public function test_relation_lookup_reads_the_bag_from_the_sign(): void
    {
        $withSign = $this->formSign($this->actingAs($this->user(1))->get('/embed/with-create')->assertOk()->getContent());
        $plainSign = $this->formSign($this->actingAs($this->user(1))->get('/embed/plain-create')->assertOk()->getContent());

        $this->actingAs($this->user(1))
            ->getJson('/admin/relations/with-items/related_id?_chikara_embed='.urlencode($withSign))
            ->assertOk()
            ->assertJsonFragment(['text' => 'Related label']);

        $this->actingAs($this->user(1))
            ->getJson('/admin/relations/with-items/related_id?_chikara_embed='.urlencode($plainSign))
            ->assertNotFound();
    }

    public function test_screen_rows_without_a_token_see_an_empty_bag(): void
    {
        $this->actingAs($this->user(1))
            ->postJson('/with-items/rows', $this->draw())
            ->assertOk();

        $this->assertSame([], Index::$seen);
    }

    /**
     * @return array<string, int>
     */
    private function draw(): array
    {
        return [
            'draw' => 1,
            'start' => 0,
            'length' => 10,
        ];
    }

    private function listingToken(string $html): string
    {
        $this->assertSame(1, preg_match('/data-chikara-listing="([^"]+)"/', $html, $found));

        return html_entity_decode($found[1], ENT_QUOTES);
    }

    private function formSign(string $html): string
    {
        $this->assertSame(1, preg_match('/name="_chikara_embed" value="([^"]+)"/', $html, $found));

        return html_entity_decode($found[1], ENT_QUOTES);
    }

    private function permit(int $id, string $ability): void
    {
        Gate::define($ability, fn (User $user): bool => $user->id === $id);
    }

    private function user(int $id): User
    {
        $user = new User;
        $user->id = $id;

        return $user;
    }

    private function assertInvalidWith(callable $callback): void
    {
        try {
            $callback();
            $this->fail('with() doveva rifiutare il payload.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }
    }
}

namespace Chikara\Tests\WithEmbed;

use Chikara\Actions\ActionGroup;
use Chikara\DataTables\DatatablesAdapter;
use Chikara\Embed\Listing;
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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Validator;

class Item extends Model
{
    protected $table = 'with_items';

    protected $guarded = [];

    public $timestamps = false;

    public function related(): BelongsTo
    {
        return $this->belongsTo(Related::class, 'related_id');
    }
}

class Related extends Model
{
    protected $table = 'with_related';

    protected $guarded = [];

    public $timestamps = false;
}

class Definition extends EntityDefinition
{
    public static ?string $model = Item::class;

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();
        $scheme->string('name');
        $scheme->foreignId('related_id')->belongsTo('related', Related::class)->nullable();

        return $scheme;
    }
}

class Index extends EntityIndex
{
    /** @var array<string, mixed>|null */
    public static ?array $seen = null;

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

    public function rowActions(ActionGroup $actions, ?object $row = null): void
    {
        self::$seen = $this->getWith()->all();

        if ($this->getWith()->get('hide_delete') === true) {
            $actions->remove('delete');
        }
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
        $scheme->attribute('name')->field()->hint('bag-'.(string) $this->getWith()->get('mode', 'plain'));
        $attributes = $scheme->all();

        if ($this->getWith()->get('show_related') === true) {
            $scheme->attribute('related_id')->field('relation_search')->setting('label', 'name');

            return $scheme->all();
        }

        unset($attributes['related_id']);

        return $attributes;
    }

    protected function afterValidation(Validator $validator, Request $request, ?Model $record): void
    {
        if ($this->getWith()->get('mode') === 'deny') {
            $validator->errors()->add('name', 'bag denied');
        }
    }
}

class Edit extends EntityEdit
{
    /**
     * @return list<EntityBlueprintAttribute>
     */
    public function scheme(): array
    {
        $scheme = $this->definition()->scheme();
        $attributes = $scheme->all();

        if ($this->getWith()->get('show_related') === true) {
            $scheme->attribute('related_id')->field('relation_search')->setting('label', 'name');

            return $scheme->all();
        }

        unset($attributes['related_id']);

        return $attributes;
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

class ItemEntity extends EntityScreen
{
    public static function slug(): string
    {
        return 'with-items';
    }

    public static function model(): string
    {
        return Item::class;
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
        return 'Item';
    }

    public function plural(): string
    {
        return 'Items';
    }
}

class ItemController extends EntityController
{
    protected function entity(): string
    {
        return ItemEntity::class;
    }

    public function index(): string
    {
        $this->authorizeOperation('list');

        return Listing::of(Definition::class)->adapter(DatatablesAdapter::class)->forScreen($this->listingContext())->toHtml();
    }

    public function create(): string
    {
        $this->authorizeOperation('create');

        return 'create';
    }

    public function store(Definition $definition, Request $request): RedirectResponse
    {
        $this->authorizeOperation('store');

        return $definition->getCreateDefinition()->persist($request);
    }

    public function edit(string $id): string
    {
        $this->authorizeOperation('edit');

        return 'edit '.$id;
    }

    public function update(Definition $definition, Request $request, string $id): RedirectResponse
    {
        $this->authorizeOperation('update');

        return $definition->getEditDefinition()->persist($request, $id);
    }

    public function delete(Definition $definition, Request $request, string $id): RedirectResponse
    {
        $this->authorizeOperation('delete');

        return $definition->getDeleteDefinition()->remove($request, $id);
    }

    public function show(string $id): string
    {
        $this->authorizeOperation('show');

        return 'show '.$id;
    }
}
