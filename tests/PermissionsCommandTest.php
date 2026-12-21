<?php

namespace Chikara\Tests;

use Chikara\Entities\EntitiesDescriptor;
use Chikara\Http\Entities\Screen;

class PermissionsCommandTest extends TestCase
{
    public function test_it_tables_each_permission_with_the_entity_it_belongs_to(): void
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

        $this->artisan('chikara:permissions')
            ->expectsTable(
                ['Entity', 'Permission'],
                [
                    ['alpha', 'alpha_entity_create'],
                    ['alpha', 'alpha_entity_inline'],
                    ['alpha', 'alpha_entity_list'],
                    ['alpha', 'alpha_entity_store'],
                    ['beta', 'beta_entity_show'],
                ],
            )
            ->doesntExpectOutputToContain('alpha_entity_edit')
            ->doesntExpectOutputToContain('beta_entity_list')
            ->assertSuccessful();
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
