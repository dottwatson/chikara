<?php

namespace Chikara\Tests;

use Chikara\Tests\Fixtures\Labels\LabelCreate;
use Chikara\Tests\Fixtures\Labels\LabelDefinition;
use Chikara\Tests\Fixtures\Labels\LabelEdit;
use Chikara\Tests\Fixtures\Labels\LabelNote;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ValidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('label_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('secret')->nullable();
        });

        Route::get('/labels', fn () => 'ok')->name('chikara.labels.index');
        Route::get('/labels/create', fn () => 'ok')->name('chikara.labels.create');
        Route::get('/labels/{id}/edit', fn () => 'ok')->name('chikara.labels.edit');
        $this->app['session']->start();
    }

    public function test_update_accepts_the_records_own_name(): void
    {
        $ada = LabelNote::query()->create(['title' => 'Ada']);
        LabelNote::query()->create(['title' => 'Grace']);

        (new LabelEdit(new LabelDefinition))->persist(Request::create('/labels/'.$ada->getKey(), 'PUT', [
            'title' => 'Ada',
        ]), (string) $ada->getKey());

        $this->assertSame('Ada', $ada->fresh()?->title);
        $this->assertSame('Grace', LabelNote::query()->whereKeyNot($ada->getKey())->value('title'));
    }

    public function test_update_rejects_a_name_owned_by_another_record(): void
    {
        $ada = LabelNote::query()->create(['title' => 'Ada']);
        LabelNote::query()->create(['title' => 'Grace']);

        try {
            (new LabelEdit(new LabelDefinition))->persist(Request::create('/labels/'.$ada->getKey(), 'PUT', [
                'title' => 'Grace',
            ]), (string) $ada->getKey());
            $this->fail('Il nome duplicato doveva essere rifiutato.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Titolo', $exception->validator->errors()->first('title'));
        }

        $this->assertSame('Ada', $ada->fresh()?->title);
    }

    public function test_create_rejects_a_name_already_stored(): void
    {
        LabelNote::query()->create(['title' => 'Ada']);

        try {
            (new LabelCreate(new LabelDefinition))->persist(Request::create('/labels', 'POST', [
                'title' => 'Ada',
            ]));
            $this->fail('Il nome duplicato doveva essere rifiutato.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Titolo', $exception->validator->errors()->first('title'));
        }

        $this->assertSame(1, LabelNote::query()->count());
    }

    public function test_required_message_uses_the_scheme_label(): void
    {
        try {
            (new LabelCreate(new LabelDefinition))->persist(Request::create('/labels', 'POST', [
                'title' => '',
            ]));
            $this->fail('Il campo vuoto doveva essere rifiutato.');
        } catch (ValidationException $exception) {
            $message = $exception->validator->errors()->first('title');

            $this->assertStringContainsString('Titolo', $message);
            $this->assertStringNotContainsString('title', $message);
        }

        $this->assertSame(0, LabelNote::query()->count());
    }

    public function test_a_field_absent_from_the_scheme_is_not_stored(): void
    {
        (new LabelCreate(new LabelDefinition))->persist(Request::create('/labels', 'POST', [
            'title' => 'Ada',
            'secret' => 'hidden',
        ]));

        $note = LabelNote::query()->first();

        $this->assertInstanceOf(LabelNote::class, $note);
        $this->assertSame('Ada', $note->title);
        $this->assertNull($note->secret);
    }
}

namespace Chikara\Tests\Fixtures\Labels;

use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\EntityCreate;
use Chikara\EntityDefinition;
use Chikara\EntityEdit;
use Illuminate\Database\Eloquent\Model;

class LabelNote extends Model
{
    protected $table = 'label_notes';

    protected $guarded = ['id'];

    public $timestamps = false;
}

class LabelDefinition extends EntityDefinition
{
    public static ?string $model = LabelNote::class;

    public function slug(): string
    {
        return 'labels';
    }

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();
        $scheme->string('title')->label('Titolo')->unique();

        return $scheme;
    }
}

class LabelCreate extends EntityCreate
{
    /**
     * @return list<EntityBlueprintAttribute>
     */
    public function scheme(): array
    {
        return $this->definition()->scheme()->all();
    }
}

class LabelEdit extends EntityEdit
{
    /**
     * @return list<EntityBlueprintAttribute>
     */
    public function scheme(): array
    {
        return $this->definition()->scheme()->all();
    }
}
