<?php

namespace Chikara\Tests;

use Chikara\Http\Entities\Screens;
use Chikara\Tests\Fixtures\Secrets\Create;
use Chikara\Tests\Fixtures\Secrets\Definition;
use Chikara\Tests\Fixtures\Secrets\SecretEntity;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

class FlashInputTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['chikara.screens' => [SecretEntity::class]]);
        $this->app->make(Screens::class)->flush();

        Schema::create('secrets', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('title')->nullable();
            $table->string('password')->nullable();
        });

        Route::middleware('web')->group(function (): void {
            Route::get('/secrets', fn () => 'index')->name('chikara.secrets.index');
            Route::get('/secrets/create', fn () => 'create')->name('chikara.secrets.create');
            Route::get('/secrets/{id}/edit', fn () => 'edit')->name('chikara.secrets.edit');
            Route::post('/secrets', function (Request $request) {
                return (new Create(new Definition))->persist($request);
            })->name('chikara.secrets.store');
        });
    }

    public function test_a_failed_embed_does_not_flash_password_fields_or_the_token(): void
    {
        $this->post('/secrets', [
            '_token' => 'plain-token',
            '_chikara_fragment' => '1',
            'name' => '',
            'title' => 'Visibile',
            'password' => 's3cret-value',
        ])->assertStatus(422);

        $old = session()->getOldInput();

        $this->assertSame('Visibile', $old['title'] ?? null);
        $this->assertArrayNotHasKey('password', $old);
        $this->assertArrayNotHasKey('_token', $old);
        $this->assertStringNotContainsString('s3cret-value', (string) json_encode(session()->all()));
    }
}

namespace Chikara\Tests\Fixtures\Secrets;

use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\EntityCreate;
use Chikara\EntityDefinition;
use Chikara\Http\Entities\EntityScreen;
use Chikara\Tests\Support\AllowsAllOperations;
use Illuminate\Database\Eloquent\Model;

class Definition extends EntityDefinition
{
    public static ?string $model = Secret::class;

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();
        $scheme->string('name');
        $scheme->string('title')->nullable();
        $scheme->string('password');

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
        $scheme->attribute('password')->field('password');

        return $scheme->all();
    }
}

class Secret extends Model
{
    protected $table = 'secrets';

    protected $guarded = [];

    public $timestamps = false;
}

class SecretEntity extends EntityScreen
{
    use AllowsAllOperations;

    public static function slug(): string
    {
        return 'secrets';
    }

    public static function model(): string
    {
        return Secret::class;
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
        return 'Segreto';
    }

    public function plural(): string
    {
        return 'Segreti';
    }
}
