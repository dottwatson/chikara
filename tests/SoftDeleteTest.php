<?php

namespace Chikara\Tests;

use Chikara\Entities\EntityBlueprint;
use Chikara\EntityDefinition;
use Chikara\EntityDelete;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SoftDeleteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('plain_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('soft_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamp('deleted_at')->nullable();
        });

        Route::get('/soft', fn () => 'ok')->name('chikara.soft-notes.index');
        $this->app['session']->start();
    }

    public function test_archive_on_a_model_without_the_trait_returns_404_and_keeps_the_row(): void
    {
        $note = PlainNote::query()->create(['name' => 'kept']);

        $this->assertFalse((new PlainDefinition)->isSoftDelete());

        try {
            $this->archive(new PlainDefinition, (string) $note->getKey());
            $this->fail('archive() doveva rispondere 404.');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }

        $fresh = PlainNote::query()->find($note->getKey());

        $this->assertNotNull($fresh);
        $this->assertSame('kept', $fresh->name);
        $this->assertNull($fresh->deleted_at);
    }

    public function test_archive_on_a_model_with_the_trait_soft_deletes_the_row(): void
    {
        $note = SoftNote::query()->create(['name' => 'archived']);

        $this->assertTrue((new SoftDefinition)->isSoftDelete());

        $this->archive(new SoftDefinition, (string) $note->getKey());

        $this->assertNull(SoftNote::query()->find($note->getKey()));
        $this->assertNotNull(SoftNote::withTrashed()->find($note->getKey())?->deleted_at);
    }

    private function archive(EntityDefinition $definition, string $id): void
    {
        $action = new class($definition) extends EntityDelete {};

        $action->archive(Request::create('/archive', 'DELETE'), $id);
    }
}

class PlainNote extends Model
{
    protected $table = 'plain_notes';

    protected $guarded = [];

    public $timestamps = false;
}

class SoftNote extends Model
{
    use SoftDeletes;

    protected $table = 'soft_notes';

    protected $guarded = [];

    public $timestamps = false;
}

class PlainDefinition extends EntityDefinition
{
    public static ?string $model = PlainNote::class;

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();
        $scheme->string('name');

        return $scheme;
    }
}

class SoftDefinition extends EntityDefinition
{
    public static ?string $model = SoftNote::class;

    public function slug(): string
    {
        return 'soft-notes';
    }

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();
        $scheme->string('name');

        return $scheme;
    }
}
