<?php

namespace Chikara\Tests;

use Chikara\Tests\Fixtures\Returns\Note;
use Chikara\Tests\Fixtures\Returns\NoteCreate;
use Chikara\Tests\Fixtures\Returns\NoteDefinition;
use Chikara\Tests\Fixtures\Returns\NoteEdit;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpKernel\Exception\HttpException;

class FormReturnTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('return_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
        });

        $this->app['session']->start();
        view()->share('errors', new ViewErrorBag);
    }

    public function test_create_form_omits_stay_when_the_edit_route_is_missing(): void
    {
        Route::get('/notes', fn () => 'index')->name('chikara.notes.index');
        Route::get('/notes/create', fn () => 'create')->name('chikara.notes.create');
        Route::post('/notes/store', fn () => 'store')->name('chikara.notes.store');

        $form = (new NoteCreate(new NoteDefinition))->buildForm();
        $html = view('chikara::components.form', ['form' => $form])->render();

        $this->assertSame(['index', 'create'], array_keys($form->returns));
        $this->assertStringContainsString('name="return_index"', $html);
        $this->assertStringContainsString('name="return_create"', $html);
        $this->assertStringNotContainsString('name="return_stay"', $html);
        $this->assertStringNotContainsString('data-chikara-save-choice="stay"', $html);
    }

    public function test_edit_form_omits_create_when_the_create_route_is_missing(): void
    {
        Route::get('/notes', fn () => 'index')->name('chikara.notes.index');
        Route::get('/notes/edit/{id}', fn () => 'edit')->name('chikara.notes.edit');
        Route::match(['put', 'patch'], '/notes/update/{id}', fn () => 'update')->name('chikara.notes.update');

        $note = Note::query()->create(['title' => 'Ada']);
        $form = (new NoteEdit(new NoteDefinition))->buildForm((string) $note->getKey());
        $html = view('chikara::components.form', ['form' => $form])->render();

        $this->assertSame(['index', 'stay'], array_keys($form->returns));
        $this->assertStringNotContainsString('name="return_create"', $html);
        $this->assertStringNotContainsString('data-chikara-save-choice="create"', $html);
    }

    public function test_after_stay_redirects_to_the_posted_return_url(): void
    {
        Route::get('/notes', fn () => 'index')->name('chikara.notes.index');

        $note = Note::query()->create(['title' => 'Ada']);
        $response = (new NoteEdit(new NoteDefinition))->persist(Request::create('http://localhost/notes/'.$note->getKey(), 'PUT', [
            'title' => 'Ada',
            'after' => 'stay',
            'return_stay' => 'http://localhost/notes/__ID__/edit',
        ]), (string) $note->getKey());

        $this->assertTrue($response->isRedirect('http://localhost/notes/'.$note->getKey().'/edit'));
    }

    public function test_an_external_return_url_is_rejected_before_saving(): void
    {
        Route::get('/notes', fn () => 'index')->name('chikara.notes.index');

        try {
            (new NoteCreate(new NoteDefinition))->persist(Request::create('http://localhost/notes', 'POST', [
                'title' => 'Ada',
                'after' => 'stay',
                'return_stay' => 'http://evil.test/phish',
            ]));
            $this->fail('Un URL esterno doveva essere rifiutato.');
        } catch (HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }

        $this->assertSame(0, Note::query()->count());
    }
}

namespace Chikara\Tests\Fixtures\Returns;

use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\EntityBlueprintAttribute;
use Chikara\EntityCreate;
use Chikara\EntityDefinition;
use Chikara\EntityEdit;
use Illuminate\Database\Eloquent\Model;

class Note extends Model
{
    protected $table = 'return_notes';

    protected $guarded = [];

    public $timestamps = false;
}

class NoteDefinition extends EntityDefinition
{
    public static ?string $model = Note::class;

    public function slug(): string
    {
        return 'notes';
    }

    public function scheme(): EntityBlueprint
    {
        $scheme = new EntityBlueprint;
        $scheme->id();
        $scheme->string('title');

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

class NoteEdit extends EntityEdit
{
    /**
     * @return list<EntityBlueprintAttribute>
     */
    public function scheme(): array
    {
        return $this->definition()->scheme()->all();
    }
}
