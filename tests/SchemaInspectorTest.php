<?php

namespace Chikara\Tests;

use Chikara\Support\SchemaInspector;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Widget extends Model
{
    protected $table = 'widgets';

    public $timestamps = false;

    protected $guarded = [];
}

class SchemaInspectorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('widgets', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
    }

    public function test_the_second_read_does_not_query_the_schema(): void
    {
        $inspector = $this->app->make(SchemaInspector::class);
        $first = $inspector->columns(new Widget);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $second = $inspector->columns(new Widget);

        $this->assertSame($first, $second);
        $this->assertSame([], DB::getQueryLog());
        $this->assertArrayHasKey('type', $second['name']);
        $this->assertArrayHasKey('collation', $second['name']);
        $this->assertIsString($inspector->type(new Widget, 'name'));
    }

    public function test_a_migration_event_forgets_the_cached_columns(): void
    {
        $inspector = $this->app->make(SchemaInspector::class);
        $inspector->columns(new Widget);

        event(new MigrationsEnded('up'));

        DB::flushQueryLog();
        DB::enableQueryLog();
        $inspector->columns(new Widget);

        $this->assertNotSame([], DB::getQueryLog());
    }
}
