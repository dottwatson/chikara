<?php

namespace Chikara\Tests;

use Chikara\Entities\EntitiesDescriptor;
use Chikara\Http\Entities\Screen;
use Illuminate\Support\Facades\Artisan;

class PermissionsCommandTest extends TestCase
{
    public function test_it_lists_one_name_for_each_declared_operation(): void
    {
        $this->app->make(EntitiesDescriptor::class)->write([
            'alpha' => [
                'screen' => AlphaScreen::class,
                'model' => AlphaScreen::model(),
                'definition' => null,
                'listing' => null,
                'operations' => ['list', 'create', 'inline'],
                'soft_deletes' => false,
            ],
            'beta' => [
                'screen' => BetaScreen::class,
                'model' => BetaScreen::model(),
                'definition' => null,
                'listing' => null,
                'operations' => ['show'],
                'soft_deletes' => false,
            ],
        ]);

        Artisan::call('chikara:permissions');
        $output = Artisan::output();

        $this->assertSame(1, substr_count($output, 'alpha_entity_list'));
        $this->assertStringContainsString('alpha_entity_create', $output);
        $this->assertStringContainsString('alpha_entity_store', $output);
        $this->assertStringContainsString('alpha_entity_inline', $output);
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
