<?php

namespace Chikara\Tests;

use Chikara\Chikara;
use Chikara\Tests\Authorized\Index;
use Chikara\Tests\Authorized\Sample;
use Chikara\Tests\Authorized\SampleController;
use Chikara\Tests\Fixtures\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Yajra\DataTables\DataTablesServiceProvider;

class ListAuthorizationTest extends TestCase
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

        Index::$export = true;
        Chikara::routes();

        Schema::create('authorized_samples', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('note')->nullable();
        });

        Route::middleware('web')->group(function (): void {
            Route::get('/samples/urls', [SampleController::class, 'urls'])->name('chikara.samples.urls');
            Route::get('/samples', [SampleController::class, 'sheet'])->name('chikara.samples.index');
            Route::get('/samples/rows', fn () => 'rows')->name('chikara.samples.rows');
            Route::get('/samples/create', fn () => 'create')->name('chikara.samples.create');
            Route::get('/samples/show/{id}', fn () => 'show')->name('chikara.samples.show');
            Route::get('/samples/edit/{id}', fn () => 'edit')->name('chikara.samples.edit');
            Route::delete('/samples/delete/{id}', fn () => 'delete')->name('chikara.samples.delete');
            Route::patch('/samples/inline/{id}', fn () => 'inline')->name('chikara.samples.inline');
        });
    }

    public function test_list_urls_are_hidden_when_the_operation_is_denied(): void
    {
        $this->permit(2, 'samples_entity_list');

        $urls = $this->actingAs($this->user(2))
            ->getJson('/samples/urls')
            ->assertOk()
            ->json();

        $this->assertNull($urls['create']);
        $this->assertNull($urls['show']);
        $this->assertNull($urls['edit']);
        $this->assertNull($urls['destroy']);
        $this->assertNull($urls['inline']);
    }

    public function test_list_urls_are_present_when_each_operation_is_allowed(): void
    {
        foreach (['list', 'show', 'create', 'edit', 'update', 'delete', 'inline'] as $operation) {
            $this->permit(1, 'samples_entity_'.$operation);
        }

        $urls = $this->actingAs($this->user(1))
            ->getJson('/samples/urls')
            ->assertOk()
            ->json();

        $this->assertIsString($urls['create']);
        $this->assertIsString($urls['show']);
        $this->assertIsString($urls['edit']);
        $this->assertIsString($urls['destroy']);
        $this->assertIsString($urls['inline']);
        $this->assertStringContainsString('/samples/edit/', $urls['edit']);
    }

    public function test_inline_editor_follows_the_inline_permission_and_the_edit_scheme(): void
    {
        $this->permit(1, 'samples_entity_list');
        $this->permit(1, 'samples_entity_inline');
        Sample::query()->create(['name' => 'Ada', 'note' => 'secret-note']);

        $html = $this->actingAs($this->user(1))
            ->get('/samples')
            ->assertOk()
            ->assertSee('data-chikara-inline', false)
            ->getContent();

        $names = array_column($this->editorsFrom($html), 'name');

        $this->assertSame(['name'], $names);
        $this->assertNotContains('note', $names);

        $this->permit(2, 'samples_entity_list');

        $this->actingAs($this->user(2))
            ->get('/samples')
            ->assertOk()
            ->assertDontSee('data-chikara-inline', false);
    }

    public function test_export_buttons_follow_the_index(): void
    {
        $this->permit(1, 'samples_entity_list');
        Index::$export = false;

        $this->actingAs($this->user(1))
            ->get('/samples')
            ->assertOk()
            ->assertDontSee('data-chikara-export', false)
            ->assertSee('data-chikara-table', false);

        Index::$export = true;

        $this->actingAs($this->user(1))
            ->get('/samples')
            ->assertOk()
            ->assertSee('data-chikara-export="1"', false);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function editorsFrom(string $html): array
    {
        $this->assertSame(1, preg_match("/data-chikara-editors='([^']*)'/", $html, $found));
        $editors = json_decode(html_entity_decode($found[1], ENT_QUOTES), true);
        $this->assertIsArray($editors);

        return $editors;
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
}

namespace Chikara\Tests\Authorized;

use Chikara\Actions\Action;
use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\Entities\Filters;
use Chikara\Entities\Listing;
use Chikara\EntityDefinition;
use Chikara\EntityEdit;
use Chikara\EntityIndex;
use Chikara\Http\Controllers\EntityController;
use Chikara\Http\Entities\EntityScreen;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;

class Sample extends Model
{
    protected $table = 'authorized_samples';

    protected $guarded = [];

    public $timestamps = false;
}

class Definition extends EntityDefinition
{
    public static ?string $model = Sample::class;

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();
        $scheme->string('name');
        $scheme->string('note')->nullable();

        return $scheme;
    }
}

class Index extends EntityIndex
{
    public static bool $export = true;

    public function scheme(Listing $list): void
    {
        $list->column('name')->editor();
        $list->column('note')->editor();
    }

    public function order(Listing $list): void
    {
        $list->order('name');
    }

    public function filters(Filters $filters): void {}

    public function query(Builder $query): void {}

    public function canExport(?Authenticatable $user): bool
    {
        return self::$export;
    }
}

class Edit extends EntityEdit
{
    /**
     * @return list<EntityBlueprintAttribute>
     */
    public function scheme(): array
    {
        return [$this->definition()->scheme()->attribute('name')];
    }
}

class SampleEntity extends EntityScreen
{
    public static function slug(): string
    {
        return 'samples';
    }

    public static function model(): string
    {
        return Sample::class;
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
        return 'Campione';
    }

    public function plural(): string
    {
        return 'Campioni';
    }
}

class SampleController extends EntityController
{
    protected function entity(): string
    {
        return SampleEntity::class;
    }

    public function urls(): JsonResponse
    {
        $context = $this->listingContext();
        $create = null;

        foreach ($this->indexHeading()->actions() as $action) {
            if ($action instanceof Action && $action->name() === 'create') {
                $create = $action->url();
            }
        }

        return response()->json([
            'create' => $create,
            'show' => $context->showUrl,
            'edit' => $context->editUrl,
            'destroy' => $context->destroyUrl,
            'inline' => $context->inlineUrl,
        ]);
    }

    public function sheet(): string
    {
        $this->authorizeOperation('list');

        return $this->engine()->page($this->listingContext())->render();
    }
}
