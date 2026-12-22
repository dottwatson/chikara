<?php

namespace Chikara\Tests;

use Chikara\Actions\Action;
use Chikara\Actions\ActionGroup;
use Chikara\Actions\ActionLayout;
use Chikara\Http\Lists\Context;
use Chikara\Tables\Adapter;
use Chikara\Tables\StaticAdapter;
use Chikara\Tests\Fixtures\StaticList\CustomActionStaticAdapter;
use Chikara\Tests\Fixtures\StaticList\Index;
use Chikara\Tests\Fixtures\StaticList\Note;
use Chikara\Tests\Fixtures\StaticList\NoteDefinition;
use Chikara\Tests\Fixtures\StaticList\RecordingStaticAdapter;
use Chikara\Tests\Fixtures\StaticList\RemovingPrintStaticAdapter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class StaticAdapterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('static_notes', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        Index::$rowActions = null;
        Index::$settings = [];
        RecordingStaticAdapter::$called = false;
    }

    public function test_row_actions_use_the_same_buttons_as_the_datatables_group(): void
    {
        Note::query()->create(['name' => 'Ada']);

        $html = $this->page();

        $this->assertStringContainsString('gap-1', $html);
        $this->assertStringContainsString('btn btn-sm btn-outline-secondary', $html);
        $this->assertStringContainsString('ti ti-eye', $html);
        $this->assertStringContainsString('ti ti-pencil', $html);
        $this->assertStringContainsString('ti ti-trash', $html);
        $this->assertStringContainsString('href="/show/1"', $html);
        $this->assertStringContainsString('href="/edit/1"', $html);
        $this->assertStringContainsString('btn btn-sm btn-outline-danger', $html);
        $this->assertStringContainsString('data-chikara-delete', $html);
        $this->assertStringContainsString('method="POST"', $html);
        $this->assertStringContainsString('name="_token"', $html);
        $this->assertStringContainsString('name="_method"', $html);
        $this->assertStringContainsString('value="DELETE"', $html);
        $this->assertStringContainsString('data-chikara-confirm', $html);
        $this->assertStringContainsString('name="return"', $html);
        $this->assertStringNotContainsString('btn-link', $html);
    }

    public function test_a_missing_url_leaves_that_action_out(): void
    {
        Note::query()->create(['name' => 'Ada']);

        $html = $this->page(showUrl: '/show/__ID__', editUrl: null, destroyUrl: null);

        $this->assertStringContainsString('href="/show/1"', $html);
        $this->assertStringNotContainsString('href="/edit/1"', $html);
        $this->assertStringNotContainsString('data-chikara-delete', $html);
    }

    public function test_hidden_row_actions_skip_the_index_hook_and_the_column(): void
    {
        $called = false;
        Note::query()->create(['name' => 'Ada']);
        Index::$rowActions = function () use (&$called): void {
            $called = true;
        };
        $adapter = Adapter::open(new NoteDefinition, StaticAdapter::class);
        $adapter->useRowActions(false);
        $payload = $adapter->table($this->context());
        $html = $adapter->page($this->context())->render();

        $this->assertFalse($called);
        $this->assertFalse($payload['actions']);
        $this->assertStringNotContainsString(__('chikara::chikara.actions'), $html);
        $this->assertStringNotContainsString('href="/show/1"', $html);
        $this->assertStringNotContainsString('data-chikara-delete', $html);
    }

    public function test_hidden_row_actions_skip_the_adapter_hook(): void
    {
        Note::query()->create(['name' => 'Ada']);
        $adapter = Adapter::open(new NoteDefinition, RecordingStaticAdapter::class);
        $adapter->useRowActions(false);
        $payload = $adapter->table($this->context());
        $html = $adapter->page($this->context())->render();

        $this->assertFalse(RecordingStaticAdapter::$called);
        $this->assertFalse($payload['actions']);
        $this->assertStringNotContainsString(__('chikara::chikara.actions'), $html);
        $this->assertStringNotContainsString('href="/show/1"', $html);
        $this->assertStringNotContainsString('data-chikara-delete', $html);
    }

    public function test_an_adapter_changes_the_row_actions_layout_and_list(): void
    {
        Note::query()->create(['name' => 'Ada']);
        $html = Adapter::open(new NoteDefinition, CustomActionStaticAdapter::class)
            ->page($this->context())
            ->render();

        $this->assertStringContainsString('btn-group', $html);
        $this->assertStringContainsString('href="/copia/1"', $html);
        $this->assertStringContainsString('href="/show/1"', $html);
        $this->assertStringContainsString('href="/edit/1"', $html);
        $this->assertStringNotContainsString('data-chikara-delete', $html);
        $this->assertTrue(strpos($html, 'href="/copia/1"') < strpos($html, 'href="/show/1"'));
    }

    public function test_the_adapter_row_actions_hook_runs_after_the_index_hook(): void
    {
        Note::query()->create(['name' => 'Ada']);
        Index::$rowActions = function (ActionGroup $actions): void {
            $actions->add(
                (new Action)->name('print')->label('Stampa')->icon('printer')->url('/stampa/__ID__'),
            );
        };
        $html = Adapter::open(new NoteDefinition, RemovingPrintStaticAdapter::class)
            ->page($this->context())
            ->render();

        $this->assertStringContainsString('href="/show/1"', $html);
        $this->assertStringNotContainsString('href="/stampa/1"', $html);
    }

    public function test_an_index_changes_the_row_actions_layout_and_list(): void
    {
        Note::query()->create(['name' => 'Ada']);
        Index::$rowActions = function (ActionGroup $actions): void {
            $actions->layout(ActionLayout::Group);
            $actions->remove('delete');
            $actions->prepend(
                (new Action)->name('copy')->label('Copia')->icon('copy')->url('/copia/__ID__'),
            );
            $actions->add(
                (new Action)->name('print')->label('Stampa')->icon('printer')->url('/stampa/__ID__'),
            );
        };

        $html = $this->page();

        $this->assertStringContainsString('btn-group', $html);
        $this->assertStringContainsString('href="/copia/1"', $html);
        $this->assertStringContainsString('href="/show/1"', $html);
        $this->assertStringContainsString('href="/edit/1"', $html);
        $this->assertStringContainsString('href="/stampa/1"', $html);
        $this->assertStringNotContainsString('data-chikara-delete', $html);
        $this->assertTrue(strpos($html, 'href="/copia/1"') < strpos($html, 'href="/show/1"'));
        $this->assertTrue(strpos($html, 'href="/edit/1"') < strpos($html, 'href="/stampa/1"'));
    }

    public function test_a_dropdown_layout_puts_the_row_actions_in_a_menu(): void
    {
        Note::query()->create(['name' => 'Ada']);
        Index::$rowActions = function (ActionGroup $actions): void {
            $actions->layout(ActionLayout::Dropdown)->label('Altro');
        };

        $html = $this->page();

        $this->assertStringContainsString('dropdown-toggle', $html);
        $this->assertStringContainsString('Altro', $html);
        $this->assertStringContainsString('dropdown-item', $html);
        $this->assertStringContainsString('href="/show/1"', $html);
    }

    public function test_index_actions_head_puts_the_column_first(): void
    {
        Note::query()->create(['name' => 'Ada']);
        Index::$settings = ['actions' => 'head'];
        $adapter = Adapter::open(new NoteDefinition, StaticAdapter::class);
        $payload = $adapter->table($this->context());
        $html = $adapter->page($this->context())->render();

        $this->assertTrue($payload['actionsAtStart']);
        $this->assertTrue(strpos($html, __('chikara::chikara.actions')) < strpos($html, 'name'));
    }

    public function test_no_visible_action_hides_the_actions_column(): void
    {
        Note::query()->create(['name' => 'Ada']);

        $adapter = Adapter::open(new NoteDefinition, StaticAdapter::class);
        $payload = $adapter->table($this->context(showUrl: null, editUrl: null, destroyUrl: null));
        $html = $adapter->page($this->context(showUrl: null, editUrl: null, destroyUrl: null))->render();

        $this->assertFalse($payload['actions']);
        $this->assertStringNotContainsString(__('chikara::chikara.actions'), $html);
    }

    public function test_a_denied_custom_action_stays_out_of_the_row(): void
    {
        Note::query()->create(['name' => 'Ada']);
        Index::$rowActions = function (ActionGroup $actions): void {
            $actions->add(
                (new Action)->name('print')->label('Stampa')->icon('printer')->url('/stampa/__ID__')->ability('print-note'),
            );
        };

        $html = $this->page();

        $this->assertStringContainsString('href="/show/1"', $html);
        $this->assertStringNotContainsString('href="/stampa/1"', $html);
    }

    private function page(?string $showUrl = '/show/__ID__', ?string $editUrl = '/edit/__ID__', ?string $destroyUrl = '/delete/__ID__'): string
    {
        $adapter = Adapter::open(new NoteDefinition, StaticAdapter::class);

        return $adapter->page($this->context($showUrl, $editUrl, $destroyUrl))->render();
    }

    private function context(?string $showUrl = '/show/__ID__', ?string $editUrl = '/edit/__ID__', ?string $destroyUrl = '/delete/__ID__'): Context
    {
        return new Context(
            title: 'Note',
            showUrl: $showUrl,
            editUrl: $editUrl,
            destroyUrl: $destroyUrl,
            dataUrl: null,
            inlineUrl: null,
        );
    }
}

namespace Chikara\Tests\Fixtures\StaticList;

use Chikara\Actions\Action;
use Chikara\Actions\ActionGroup;
use Chikara\Actions\ActionLayout;
use Chikara\Entities\EntityBlueprint;
use Chikara\Entities\Filters;
use Chikara\Entities\Listing;
use Chikara\EntityDefinition;
use Chikara\EntityIndex;
use Chikara\Tables\StaticAdapter;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Note extends Model
{
    protected $table = 'static_notes';

    protected $guarded = [];

    public $timestamps = false;
}

class NoteDefinition extends EntityDefinition
{
    public static ?string $model = Note::class;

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
    /** @var (Closure(ActionGroup): void)|null */
    public static ?Closure $rowActions = null;

    /** @var array<string, mixed> */
    public static array $settings = [];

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

    public function settings(): array
    {
        return self::$settings;
    }

    public function rowActions(ActionGroup $actions, ?object $row = null): void
    {
        if (self::$rowActions instanceof Closure) {
            (self::$rowActions)($actions);
        }
    }
}

class CustomActionStaticAdapter extends StaticAdapter
{
    protected function rowActions(ActionGroup $actions, ?object $row = null): void
    {
        $actions->layout(ActionLayout::Group);
        $actions->remove('delete');
        $actions->prepend(
            (new Action)->name('copy')->label('Copia')->icon('copy')->url('/copia/__ID__'),
        );
    }
}

class RemovingPrintStaticAdapter extends StaticAdapter
{
    protected function rowActions(ActionGroup $actions, ?object $row = null): void
    {
        $actions->remove('print');
    }
}

class RecordingStaticAdapter extends StaticAdapter
{
    public static bool $called = false;

    protected function rowActions(ActionGroup $actions, ?object $row = null): void
    {
        self::$called = true;
    }
}
