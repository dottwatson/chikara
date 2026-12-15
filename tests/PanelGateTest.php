<?php

namespace Chikara\Tests;

use Chikara\Chikara;
use Chikara\Tests\Fixtures\Entities\Widget;
use Chikara\Tests\Fixtures\Entities\WidgetEntity;
use Chikara\Tests\Fixtures\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

class PanelGateTest extends TestCase
{
    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('chikara.gate', 'enter_panel');
    }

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

        Widget::query()->create(['name' => 'Safe']);
    }

    public function test_the_panel_gate_returns_403_without_the_ability(): void
    {
        Gate::define('enter_panel', fn (User $user): bool => $user->id === 1);

        $user = new User;
        $user->id = 2;

        $this->actingAs($user)
            ->getJson('/admin/relations/widgets/widget_id')
            ->assertForbidden();
    }

    public function test_the_panel_gate_allows_the_relation_when_the_ability_passes(): void
    {
        Gate::define('enter_panel', fn (User $user): bool => $user->id === 1);

        $route = $this->app->make('router')->getRoutes()->getByName('chikara.relations');
        $this->assertNotNull($route);
        $this->assertContains('can:enter_panel', $route->gatherMiddleware());

        $user = new User;
        $user->id = 1;

        $this->actingAs($user)
            ->getJson('/admin/relations/widgets/widget_id')
            ->assertOk()
            ->assertJsonFragment(['text' => 'Safe']);
    }
}
