<?php

namespace Chikara\Tests;

use Chikara\Chikara;
use Chikara\Tests\Fixtures\Entities\Widget;
use Chikara\Tests\Fixtures\Entities\WidgetEntity;
use Chikara\Tests\Fixtures\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class RelationEndpointTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->registerScreens(WidgetEntity::class);
        Chikara::routes();
        $this->app->useAppPath(__DIR__.'/Fixtures');

        Schema::create('widgets', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        Widget::query()->create(['name' => '<img src=x onerror=alert(1)>']);
        Widget::query()->create(['name' => 'Safe']);
    }

    public function test_a_string_label_is_text_and_htmlable_is_html(): void
    {
        $user = new User;
        $user->id = 1;

        $rows = collect($this->actingAs($user)
            ->getJson('/admin/relations/widgets/widget_id')
            ->assertOk()
            ->json());

        $dangerous = $rows->firstWhere('text', '<img src=x onerror=alert(1)>');
        $safe = $rows->firstWhere('text', 'Safe');

        $this->assertIsArray($dangerous);
        $this->assertNull($dangerous['html']);
        $this->assertIsArray($safe);
        $this->assertSame('<span class="text-danger">Safe</span>', $safe['html']);
        $this->assertStringNotContainsString('<img', (string) $safe['html']);
    }
}
