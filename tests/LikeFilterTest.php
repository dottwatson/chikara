<?php

namespace Chikara\Tests;

use Chikara\Entities\EntityBlueprint;
use Chikara\Support\LikePattern;
use Chikara\Tests\Fixtures\Like\Widget;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class LikeFilterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('like_widgets', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
    }

    public function test_like_wildcards_are_escaped_for_every_mode(): void
    {
        $this->assertSame('%100\\%%', LikePattern::likePattern('100%', 'contains'));
        $this->assertSame('%a\\_b%', LikePattern::likePattern('a_b', 'contains'));
        $this->assertSame('%\\\\%', LikePattern::likePattern('\\', 'contains'));
        $this->assertSame('100\\%%', LikePattern::likePattern('100%', 'starts'));
        $this->assertSame('%100\\%', LikePattern::likePattern('100%', 'ends'));
    }

    public function test_relation_search_uses_the_escaped_pattern(): void
    {
        Widget::query()->create(['name' => '100%']);
        $binding = null;

        $attribute = (new EntityBlueprint)->foreignId('widget_id')->belongsTo('widget', Widget::class);
        $field = $attribute->field('relation_search')->setting('label', 'name');

        DB::listen(function ($query) use (&$binding): void {
            foreach ($query->bindings as $value) {
                if (is_string($value) && str_contains($value, '100')) {
                    $binding = $value;
                }
            }
        });

        $field->relationMatches('100%');

        $this->assertSame(LikePattern::likePattern('100%', 'contains'), $binding);
    }
}

namespace Chikara\Tests\Fixtures\Like;

use Illuminate\Database\Eloquent\Model;

class Widget extends Model
{
    protected $table = 'like_widgets';

    protected $guarded = [];

    public $timestamps = false;
}
