<?php

namespace Chikara\Tests;

use Chikara\Tests\Fixtures\Hooks\HookCreate;
use Chikara\Tests\Fixtures\Hooks\HookDefinition;
use Chikara\Tests\Fixtures\Hooks\HookDelete;
use Chikara\Tests\Fixtures\Hooks\HookNote;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class PersistHooksTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        HookCreate::$trace = [];
        HookCreate::$failAfter = false;
        HookDelete::$failAfter = false;

        Schema::create('hook_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        Route::get('/hooks', fn () => 'ok')->name('chikara.hooks.index');
        Route::get('/hooks/create', fn () => 'ok')->name('chikara.hooks.create');
        Route::get('/hooks/{id}/edit', fn () => 'ok')->name('chikara.hooks.edit');
        $this->app['session']->start();
    }

    public function test_before_save_then_the_row_then_after_save_run_in_order(): void
    {
        (new HookCreate(new HookDefinition))->persist(Request::create('/hooks', 'POST', [
            'name' => 'Ada',
        ]));

        $this->assertSame(['before', 'after:Ada-saved'], HookCreate::$trace);
        $this->assertSame('Ada-saved', HookNote::query()->value('name'));
    }

    public function test_after_save_exception_rolls_the_insert_back(): void
    {
        HookCreate::$failAfter = true;

        try {
            (new HookCreate(new HookDefinition))->persist(Request::create('/hooks', 'POST', [
                'name' => 'Ada',
            ]));
            $this->fail('afterSave doveva fallire.');
        } catch (RuntimeException $exception) {
            $this->assertSame('after', $exception->getMessage());
        }

        $this->assertSame(0, HookNote::query()->count());
    }

    public function test_fragment_check_returns_valid_without_saving(): void
    {
        try {
            (new HookCreate(new HookDefinition))->persist(Request::create('/hooks', 'POST', [
                'name' => 'Ada',
                '_chikara_fragment' => '1',
                '_chikara_check' => '1',
            ]));
            $this->fail('Il controllo doveva rispondere.');
        } catch (HttpResponseException $exception) {
            $response = $exception->getResponse();

            $this->assertSame(200, $response->getStatusCode());
            $this->assertSame('1', $response->headers->get('X-Chikara-Valid'));
            $this->assertSame(['valid' => true], json_decode($response->getContent(), true));
        }

        $this->assertSame([], HookCreate::$trace);
        $this->assertSame(0, HookNote::query()->count());
    }

    public function test_fragment_success_returns_ok_and_stores_the_row(): void
    {
        try {
            (new HookCreate(new HookDefinition))->persist(Request::create('/hooks', 'POST', [
                'name' => 'Ada',
                '_chikara_fragment' => '1',
            ]));
            $this->fail('Il fragment doveva rispondere.');
        } catch (HttpResponseException $exception) {
            $response = $exception->getResponse();

            $this->assertSame(200, $response->getStatusCode());
            $this->assertSame(['ok' => true], json_decode($response->getContent(), true));
        }

        $this->assertSame(['before', 'after:Ada-saved'], HookCreate::$trace);
        $this->assertSame('Ada-saved', HookNote::query()->value('name'));
    }

    public function test_after_delete_exception_rolls_the_delete_back(): void
    {
        $note = HookNote::query()->create(['name' => 'Ada']);
        HookDelete::$failAfter = true;

        try {
            (new HookDelete(new HookDefinition))->remove(
                Request::create('/hooks/'.$note->getKey(), 'DELETE'),
                (string) $note->getKey(),
            );
            $this->fail('afterDelete doveva fallire.');
        } catch (RuntimeException $exception) {
            $this->assertSame('after-delete', $exception->getMessage());
        }

        $this->assertSame('Ada', HookNote::query()->find($note->getKey())?->name);
    }
}

namespace Chikara\Tests\Fixtures\Hooks;

use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\EntityCreate;
use Chikara\EntityDefinition;
use Chikara\EntityDelete;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use RuntimeException;

class HookNote extends Model
{
    protected $table = 'hook_notes';

    protected $guarded = ['id'];

    public $timestamps = false;
}

class HookDefinition extends EntityDefinition
{
    public static ?string $model = HookNote::class;

    public function slug(): string
    {
        return 'hooks';
    }

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();
        $scheme->string('name');

        return $scheme;
    }
}

class HookCreate extends EntityCreate
{
    /** @var list<string> */
    public static array $trace = [];

    public static bool $failAfter = false;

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
        $attributes['name'] = $attributes['name'].'-saved';

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function afterSave(Model $model, array $attributes, Request $request): void
    {
        if (self::$failAfter) {
            throw new RuntimeException('after');
        }

        self::$trace[] = 'after:'.(string) $model->newQuery()->whereKey($model->getKey())->value('name');
    }
}

class HookDelete extends EntityDelete
{
    public static bool $failAfter = false;

    protected function afterDelete(Model $model, bool $permanent): void
    {
        if (self::$failAfter) {
            throw new RuntimeException('after-delete');
        }
    }
}
