<?php

namespace Chikara\Tests;

use Chikara\Attachments\DraftStore;
use Chikara\Chikara;
use Chikara\DataTables\DatatablesAdapter;
use Chikara\Embed\Allow;
use Chikara\Embed\AllowMethod;
use Chikara\Embed\Constraint;
use Chikara\Embed\Form;
use Chikara\Embed\Listing;
use Chikara\Embed\Sign;
use Chikara\Support\AclAdapter;
use Chikara\Tests\AllowEmbed\Definition;
use Chikara\Tests\AllowEmbed\Item;
use Chikara\Tests\AllowEmbed\ItemController;
use Chikara\Tests\AllowEmbed\ItemEntity;
use Chikara\Tests\AllowEmbed\Related;
use Chikara\Tests\Fixtures\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Yajra\DataTables\DataTablesServiceProvider;

class EmbedAllowTest extends TestCase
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

        Schema::create('allow_items', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('related_id')->nullable();
        });

        Schema::create('allow_related', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        $this->row = Item::query()->create(['name' => 'Visible item']);
        Related::query()->create(['name' => 'Related label']);

        Route::middleware('web')->group(function (): void {
            Route::get('/items', [ItemController::class, 'index'])->name('chikara.allow-items.index');
            Route::match(['get', 'post'], '/items/rows', [ItemController::class, 'rows'])->name('chikara.allow-items.rows');
            Route::get('/items/create', [ItemController::class, 'create'])->name('chikara.allow-items.create');
            Route::post('/items/store', [ItemController::class, 'store'])->name('chikara.allow-items.store');
            Route::get('/items/edit/{id}', [ItemController::class, 'edit'])->name('chikara.allow-items.edit');
            Route::match(['put', 'patch'], '/items/update/{id}', [ItemController::class, 'update'])->name('chikara.allow-items.update');
            Route::delete('/items/delete/{id}', [ItemController::class, 'delete'])->name('chikara.allow-items.delete');
            Route::get('/items/show/{id}', [ItemController::class, 'show'])->name('chikara.allow-items.show');
            Route::patch('/items/inline/{id}', [ItemController::class, 'inline'])->name('chikara.allow-items.inline');
            Route::get('/embed/list', fn () => Listing::of(Definition::class)->adapter(DatatablesAdapter::class)->toHtml());
            Route::get('/embed/list-allow', fn () => Listing::of(Definition::class)->adapter(DatatablesAdapter::class)->allowAny('embed_extra')->toHtml());
            Route::get('/embed/create', fn () => Form::create(Definition::class)->toHtml());
            Route::get('/embed/create-allow', fn () => Form::create(Definition::class)->allowAny('embed_extra')->toHtml());
            Route::get('/embed/update-allow/{id}', fn (string $id) => Form::update(Definition::class, $id)->allowAny('embed_extra')->toHtml());
            Route::get('/embed/list-allow-all', fn () => Listing::of(Definition::class)->adapter(DatatablesAdapter::class)->allowAll(['embed_extra', 'embed_second'])->toHtml());
        });

        Route::getRoutes()->refreshNameLookups();
    }

    public function test_allow_normalizes_a_string_and_an_array(): void
    {
        $fromString = Allow::any('embed_extra', 'editor');
        $fromArray = Allow::any(['embed_extra', 'embed_extra', 'other'], ['editor', 'editor']);

        $this->assertSame(AllowMethod::Any, $fromString->method);
        $this->assertSame(['embed_extra'], $fromString->permissions);
        $this->assertSame(['editor'], $fromString->roles);
        $this->assertSame(['embed_extra', 'other'], $fromArray->permissions);
        $this->assertSame(['editor'], $fromArray->roles);
    }

    public function test_allow_rejects_empty_and_invalid_names(): void
    {
        $this->assertInvalidAllow(fn () => Allow::any(null, null));
        $this->assertInvalidAllow(fn () => Allow::any([], []));
        $this->assertInvalidAllow(fn () => Allow::any('', null));
        $this->assertInvalidAllow(fn () => Allow::any('   ', null));
        $this->assertInvalidAllow(fn () => Allow::any([1], null));
        $this->assertInvalidAllow(fn () => Listing::of(Definition::class)->allowAny());
        $this->assertInvalidAllow(fn () => Form::create(Definition::class)->allowAny('', []));
        $this->assertInvalidAllow(fn () => Listing::of(Definition::class)->allowAll());
        $this->assertInvalidAllow(fn () => Listing::of(Definition::class)->allowUntil());
    }

    public function test_listing_without_allow_keeps_the_screen_list_gate(): void
    {
        $this->actingAs($this->user(2));

        $this->assertForbidden(fn () => Listing::of(Definition::class)->actions(false)->toHtml());

        $this->permit(1, 'allow-items_entity_list');
        $html = $this->actingAs($this->user(1))
            ->get('/embed/list')
            ->assertOk()
            ->getContent();

        $this->assertIsString($html);
        $this->assertStringContainsString('data-chikara-listing', $html);
        $this->assertStringNotContainsString('/items/inline/', $html);
    }

    public function test_listing_with_allow_lets_the_extra_permission_or_the_list_permission_see_html(): void
    {
        $this->permit(1, 'allow-items_entity_list');
        $this->permit(2, 'embed_extra');

        $extra = $this->actingAs($this->user(2))
            ->get('/embed/list-allow')
            ->assertOk()
            ->getContent();
        $listed = $this->actingAs($this->user(1))
            ->get('/embed/list-allow')
            ->assertOk()
            ->getContent();

        $this->assertIsString($extra);
        $this->assertIsString($listed);
        $this->assertStringContainsString('data-chikara-listing', $extra);
        $this->assertStringContainsString('data-chikara-listing', $listed);
        $this->assertStringNotContainsString('/items/edit/', $extra);
        $this->assertStringNotContainsString('/items/inline/', $extra);

        $this->actingAs($this->user(3))
            ->get('/embed/list-allow')
            ->assertForbidden();
    }

    public function test_listing_with_allow_all_requires_every_named_permission(): void
    {
        $this->permit(1, 'allow-items_entity_list');
        Gate::define('embed_extra', fn (User $user): bool => in_array($user->id, [2, 4], true));
        $this->permit(2, 'embed_second');

        $this->actingAs($this->user(2))
            ->get('/embed/list-allow-all')
            ->assertOk();

        $this->actingAs($this->user(1))
            ->get('/embed/list-allow-all')
            ->assertOk();

        $this->actingAs($this->user(4))
            ->get('/embed/list-allow-all')
            ->assertForbidden();
    }

    public function test_rows_without_a_token_still_require_list(): void
    {
        $this->permit(1, 'allow-items_entity_list');
        $this->permit(2, 'embed_extra');

        $this->actingAs($this->user(1))
            ->postJson('/items/rows', $this->draw())
            ->assertOk();

        $this->actingAs($this->user(2))
            ->postJson('/items/rows', $this->draw())
            ->assertForbidden();
    }

    public function test_rows_with_an_allow_token_accept_the_extra_permission_or_list(): void
    {
        $this->permit(1, 'allow-items_entity_list');
        $this->permit(2, 'embed_extra');

        $token = $this->listingToken($this->actingAs($this->user(2))->get('/embed/list-allow')->assertOk()->getContent());

        $this->actingAs($this->user(2))
            ->postJson('/items/rows', [...$this->draw(), '_chikara_embed' => $token])
            ->assertOk()
            ->assertJsonFragment(['name' => 'Visible item']);

        $this->actingAs($this->user(1))
            ->postJson('/items/rows', [...$this->draw(), '_chikara_embed' => $token])
            ->assertOk();

        $this->actingAs($this->user(3))
            ->postJson('/items/rows', [...$this->draw(), '_chikara_embed' => $token])
            ->assertForbidden();
    }

    public function test_a_corrupt_listing_token_is_not_found(): void
    {
        $this->permit(1, 'allow-items_entity_list');

        $this->actingAs($this->user(1))
            ->postJson('/items/rows', [...$this->draw(), '_chikara_embed' => 'not-a-token'])
            ->assertNotFound();
    }

    public function test_a_malformed_allow_in_the_listing_token_is_not_found(): void
    {
        $this->travelTo('2026-01-01 00:00:00');
        $token = Constraint::decrypt((new Constraint(
            definition: Definition::class,
            columns: null,
            wheres: [],
            actions: false,
            adapter: DatatablesAdapter::class,
        ))->token());

        $broken = Crypt::encryptString((string) json_encode([
            'definition' => Definition::class,
            'columns' => null,
            'wheres' => [],
            'actions' => false,
            'adapter' => DatatablesAdapter::class,
            'context' => null,
            'allow' => ['permissions' => 'embed_extra'],
            'exp' => now()->addHour()->getTimestamp(),
        ]));

        $this->assertSame(Definition::class, $token->definition);

        try {
            Constraint::decrypt($broken);
            $this->fail('allow malformato doveva rispondere 404.');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }
    }

    public function test_form_html_with_allow_lets_the_extra_permission_open_the_embed(): void
    {
        $this->permit(1, 'allow-items_entity_create');
        $this->permit(2, 'embed_extra');

        $this->actingAs($this->user(2))
            ->get('/embed/create')
            ->assertForbidden();

        $html = $this->actingAs($this->user(2))
            ->get('/embed/create-allow')
            ->assertOk()
            ->getContent();

        $this->assertIsString($html);
        $this->assertStringContainsString('name="_chikara_embed"', $html);

        $this->actingAs($this->user(1))
            ->get('/embed/create-allow')
            ->assertOk();

        $this->actingAs($this->user(3))
            ->get('/embed/create-allow')
            ->assertForbidden();
    }

    public function test_store_without_a_sign_still_requires_create(): void
    {
        $this->permit(1, 'allow-items_entity_create');
        $this->permit(2, 'embed_extra');

        $this->actingAs($this->user(1))
            ->post('/items/store', ['name' => 'Saved'])
            ->assertRedirect();

        $this->assertSame('Saved', Item::query()->where('name', 'Saved')->value('name'));

        $this->actingAs($this->user(2))
            ->post('/items/store', ['name' => 'Denied'])
            ->assertForbidden();

        $this->assertNull(Item::query()->where('name', 'Denied')->value('name'));
    }

    public function test_store_with_an_allow_sign_accepts_the_extra_permission_or_create(): void
    {
        $this->permit(1, 'allow-items_entity_create');
        $this->permit(2, 'embed_extra');
        $sign = $this->formSign($this->actingAs($this->user(2))->get('/embed/create-allow')->assertOk()->getContent());

        $this->actingAs($this->user(2))
            ->post('/items/store', ['name' => 'Extra saved', Sign::FIELD => $sign])
            ->assertRedirect();

        $this->assertSame('Extra saved', Item::query()->where('name', 'Extra saved')->value('name'));

        $this->actingAs($this->user(1))
            ->post('/items/store', ['name' => 'Create saved', Sign::FIELD => $sign])
            ->assertRedirect();

        $this->actingAs($this->user(3))
            ->post('/items/store', ['name' => 'Nobody', Sign::FIELD => $sign])
            ->assertForbidden();

        $this->assertNull(Item::query()->where('name', 'Nobody')->value('name'));
    }

    public function test_get_create_ignores_the_form_sign(): void
    {
        $this->permit(2, 'embed_extra');
        $sign = $this->formSign($this->actingAs($this->user(2))->get('/embed/create-allow')->assertOk()->getContent());

        $this->actingAs($this->user(2))
            ->get('/items/create?_chikara_embed='.urlencode($sign))
            ->assertForbidden();
    }

    public function test_plaintext_permissions_on_the_request_are_ignored(): void
    {
        $this->permit(2, 'embed_extra');

        $this->actingAs($this->user(2))
            ->post('/items/store', [
                'name' => 'Plain',
                'permissions' => ['embed_extra'],
                'allow' => ['permissions' => ['embed_extra'], 'roles' => []],
            ])
            ->assertForbidden();
    }

    public function test_fragment_validation_restores_allow_from_the_sign(): void
    {
        $this->permit(2, 'embed_extra');
        $sign = $this->formSign($this->actingAs($this->user(2))->get('/embed/create-allow')->assertOk()->getContent());

        $html = $this->actingAs($this->user(2))
            ->post('/items/store', [
                'name' => '',
                '_chikara_fragment' => '1',
                Sign::FIELD => $sign,
            ], [
                'X-Chikara-Fragment' => '1',
            ])
            ->assertStatus(422)
            ->getContent();

        $this->assertIsString($html);
        $this->assertStringContainsString('name="_chikara_embed"', $html);
        $this->assertSame(1, Item::query()->count());
    }

    public function test_superadmin_passes_allow(): void
    {
        config(['chikara.acl' => EmbedAllowDeveloperAclAdapter::class]);
        $user = new class extends User
        {
            public function hasRole(string $role): bool
            {
                return $role === 'developer';
            }
        };
        $user->id = 9;

        $html = $this->actingAs($user)
            ->get('/embed/list-allow')
            ->assertOk()
            ->getContent();

        $this->assertIsString($html);
        $this->assertStringContainsString('data-chikara-listing', $html);
    }

    public function test_relations_without_a_sign_keep_the_create_or_edit_gate(): void
    {
        $this->permit(1, 'allow-items_entity_create');
        $this->permit(2, 'embed_extra');

        $this->actingAs($this->user(1))
            ->getJson('/admin/relations/allow-items/related_id')
            ->assertOk();

        $this->actingAs($this->user(2))
            ->getJson('/admin/relations/allow-items/related_id')
            ->assertForbidden();
    }

    public function test_relations_with_an_allow_sign_accept_the_extra_permission(): void
    {
        $this->permit(1, 'allow-items_entity_create');
        $this->permit(2, 'embed_extra');
        $sign = $this->formSign($this->actingAs($this->user(2))->get('/embed/create-allow')->assertOk()->getContent());

        $this->actingAs($this->user(2))
            ->getJson('/admin/relations/allow-items/related_id?_chikara_embed='.urlencode($sign))
            ->assertOk()
            ->assertJsonFragment(['text' => 'Related label']);

        $this->actingAs($this->user(1))
            ->getJson('/admin/relations/allow-items/related_id?_chikara_embed='.urlencode($sign))
            ->assertOk();

        $this->actingAs($this->user(3))
            ->getJson('/admin/relations/allow-items/related_id?_chikara_embed='.urlencode($sign))
            ->assertForbidden();
    }

    public function test_attachments_without_a_sign_keep_the_create_gate(): void
    {
        $this->permit(1, 'allow-items_entity_create');
        $this->permit(2, 'embed_extra');
        $draft = $this->draft();

        $this->actingAs($this->user(1))
            ->post('/admin/attachments/'.$draft, ['slot' => 'files'])
            ->assertStatus(422);

        $this->actingAs($this->user(2))
            ->post('/admin/attachments/'.$draft, ['slot' => 'files'])
            ->assertForbidden();
    }

    public function test_attachments_with_an_allow_sign_accept_the_extra_permission(): void
    {
        $this->permit(1, 'allow-items_entity_create');
        $this->permit(2, 'embed_extra');
        $draft = $this->draft();
        $sign = $this->formSign($this->actingAs($this->user(2))->get('/embed/create-allow')->assertOk()->getContent());

        $this->actingAs($this->user(2))
            ->post('/admin/attachments/'.$draft.'?_chikara_embed='.urlencode($sign), ['slot' => 'files'])
            ->assertStatus(422);

        $this->actingAs($this->user(1))
            ->post('/admin/attachments/'.$draft.'?_chikara_embed='.urlencode($sign), ['slot' => 'files'])
            ->assertStatus(422);

        $this->actingAs($this->user(3))
            ->post('/admin/attachments/'.$draft.'?_chikara_embed='.urlencode($sign), ['slot' => 'files'])
            ->assertForbidden();
    }

    public function test_embed_inline_url_stays_null(): void
    {
        $this->permit(1, 'allow-items_entity_list');
        $this->permit(1, 'allow-items_entity_inline');

        $this->actingAs($this->user(1));
        $html = Listing::of(Definition::class)->adapter(DatatablesAdapter::class)->allowAny('embed_extra')->toHtml();

        $this->assertStringNotContainsString('/items/inline/', $html);
        $this->assertStringNotContainsString('data-chikara-inline', $html);
    }

    public function test_a_listing_token_without_allow_still_requires_list_on_rows(): void
    {
        $this->permit(1, 'allow-items_entity_list');
        $this->permit(2, 'embed_extra');
        $token = $this->listingToken($this->actingAs($this->user(1))->get('/embed/list')->assertOk()->getContent());

        $this->actingAs($this->user(1))
            ->postJson('/items/rows', [...$this->draw(), '_chikara_embed' => $token])
            ->assertOk();

        $this->actingAs($this->user(2))
            ->postJson('/items/rows', [...$this->draw(), '_chikara_embed' => $token])
            ->assertForbidden();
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

    private function draft(): string
    {
        $this->app['session']->start();
        $id = (string) Str::uuid();
        session([DraftStore::SESSION => [
            $id => [
                'definition' => Definition::class,
                'operation' => 'create',
                'key' => null,
            ],
        ]]);

        return $id;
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

    private function assertForbidden(callable $callback): void
    {
        try {
            $callback();
            $this->fail('La risposta doveva essere 403.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    private function assertInvalidAllow(callable $callback): void
    {
        try {
            $callback();
            $this->fail('La dichiarazione embed doveva rifiutare i nomi.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }
    }
}

class EmbedAllowDeveloperAclAdapter extends AclAdapter
{
    public static function role(string $role, ?Authenticatable $user): bool
    {
        return $user !== null && method_exists($user, 'hasRole') && $user->hasRole($role);
    }

    public static function permission(string $permission, ?Authenticatable $user): bool
    {
        return false;
    }

    public static function superadmin(?Authenticatable $user): bool
    {
        return static::role('developer', $user);
    }
}

namespace Chikara\Tests\AllowEmbed;

use Chikara\Attachments\AttachmentScheme;
use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\Entities\Filters;
use Chikara\Entities\Listing as ColumnListing;
use Chikara\EntityAttachment;
use Chikara\EntityCreate;
use Chikara\EntityDefinition;
use Chikara\EntityDelete;
use Chikara\EntityEdit;
use Chikara\EntityIndex;
use Chikara\EntityShow;
use Chikara\Http\Controllers\EntityController;
use Chikara\Http\Entities\EntityScreen;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class Item extends Model
{
    protected $table = 'allow_items';

    protected $guarded = [];

    public $timestamps = false;

    public function related(): BelongsTo
    {
        return $this->belongsTo(Related::class, 'related_id');
    }
}

class Related extends Model
{
    protected $table = 'allow_related';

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

    /**
     * @return list<class-string<EntityAttachment>>
     */
    public function attachmentTypes(): array
    {
        return [Files::class];
    }
}

class Files extends EntityAttachment
{
    public function entity(): string
    {
        return Item::class;
    }

    public function name(): string
    {
        return 'files';
    }

    /**
     * @return list<string>
     */
    public function mime(): array
    {
        return ['text/plain'];
    }

    public function scheme(AttachmentScheme $scheme): void
    {
        $scheme->belongsTo('owner', Item::class)->onDelete('cascade');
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
        $scheme->attribute('related_id')->field('relation_search')->setting('label', 'name');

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
        $scheme = $this->definition()->scheme();

        return $scheme->all();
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
        return 'allow-items';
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

    public function inline(Request $request, string $id): Responsable
    {
        return $this->inlineRecord($request, $id);
    }
}
