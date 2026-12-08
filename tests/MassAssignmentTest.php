<?php

namespace Chikara\Tests;

use Chikara\Tests\Fixtures\Assignment\GuardedDefinition;
use Chikara\Tests\Fixtures\Assignment\GuardedNote;
use Chikara\Tests\Fixtures\Assignment\NoteCreate;
use Chikara\Tests\Fixtures\Assignment\OpenDefinition;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

class MassAssignmentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.debug' => false]);

        Schema::create('guarded_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('role')->nullable();
        });

        Schema::create('open_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('role')->nullable();
        });

        Route::get('/guarded', fn () => 'ok')->name('chikara.guarded.index');
        Route::get('/guarded/create', fn () => 'ok')->name('chikara.guarded.create');
        Route::get('/guarded/{id}/edit', fn () => 'ok')->name('chikara.guarded.edit');
        Route::get('/open', fn () => 'ok')->name('chikara.open.index');
        Route::get('/open/create', fn () => 'ok')->name('chikara.open.create');
        Route::get('/open/{id}/edit', fn () => 'ok')->name('chikara.open.edit');
        $this->app['session']->start();
    }

    public function test_a_validated_attribute_outside_fillable_throws_in_production(): void
    {
        try {
            (new NoteCreate(new GuardedDefinition))->persist(Request::create('/guarded', 'POST', [
                'name' => 'Ada',
                'role' => 'admin',
            ]));
            $this->fail('Il salvataggio doveva rifiutare role.');
        } catch (MassAssignmentException $exception) {
            $this->assertStringContainsString('role', $exception->getMessage());
        }

        $this->assertSame(0, GuardedNote::query()->count());
    }

    public function test_a_guarded_primary_key_still_saves_the_other_attributes(): void
    {
        (new NoteCreate(new OpenDefinition))->persist(Request::create('/open', 'POST', [
            'name' => 'Ada',
            'role' => 'admin',
        ]));

        $this->assertDatabaseHas('open_notes', [
            'name' => 'Ada',
            'role' => 'admin',
        ]);
    }
}

namespace Chikara\Tests\Fixtures\Assignment;

use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\EntityCreate;
use Chikara\EntityDefinition;
use Illuminate\Database\Eloquent\Model;

class GuardedNote extends Model
{
    protected $table = 'guarded_notes';

    protected $fillable = ['name'];

    public $timestamps = false;
}

class OpenNote extends Model
{
    protected $table = 'open_notes';

    protected $guarded = ['id'];

    public $timestamps = false;
}

class GuardedDefinition extends EntityDefinition
{
    public static ?string $model = GuardedNote::class;

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();
        $scheme->string('name');
        $scheme->string('role')->nullable();

        return $scheme;
    }
}

class OpenDefinition extends EntityDefinition
{
    public static ?string $model = OpenNote::class;

    public function slug(): string
    {
        return 'open';
    }

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();
        $scheme->string('name');
        $scheme->string('role')->nullable();

        return $scheme;
    }
}

class NoteCreate extends EntityCreate
{
    /**
     * @return list<EntityBlueprintAttribute>
     */
    public function scheme(): array
    {
        return $this->definition()->scheme()->all();
    }
}
