<?php

namespace Chikara\Tests;

use Chikara\Http\Entities\Screen;
use Chikara\Http\Entities\Screens;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

class PermissionsCommandTest extends TestCase
{
    public function test_it_lists_one_name_for_each_routed_operation(): void
    {
        Route::match(['get', 'post'], 'alpha/rows', fn () => 'rows')->name('chikara.alpha.rows');
        Route::get('alpha', fn () => 'index')->name('chikara.alpha.index');
        Route::get('alpha/create', fn () => 'create')->name('chikara.alpha.create');
        Route::post('alpha/store', fn () => 'store')->name('chikara.alpha.store');
        Route::get('beta/show/{id}', fn () => 'show')->name('chikara.beta.show');

        config(['chikara.screens' => [AlphaScreen::class, BetaScreen::class]]);
        $this->app->make(Screens::class)->flush();

        Artisan::call('chikara:permissions');
        $output = Artisan::output();

        $this->assertSame(1, substr_count($output, 'alpha_entity_list'));
        $this->assertStringContainsString('alpha_entity_create', $output);
        $this->assertStringContainsString('alpha_entity_store', $output);
        $this->assertStringContainsString('beta_entity_show', $output);
        $this->assertStringNotContainsString('alpha_entity_edit', $output);
        $this->assertStringNotContainsString('beta_entity_list', $output);
    }
}

class AlphaScreen implements Screen
{
    public static function slug(): string
    {
        return 'alpha';
    }

    public static function model(): string
    {
        return self::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return null;
    }

    public function singular(): string
    {
        return 'Alfa';
    }

    public function plural(): string
    {
        return 'Alfa';
    }
}

class BetaScreen implements Screen
{
    public static function slug(): string
    {
        return 'beta';
    }

    public static function model(): string
    {
        return self::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return null;
    }

    public function singular(): string
    {
        return 'Beta';
    }

    public function plural(): string
    {
        return 'Beta';
    }
}
