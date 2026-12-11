<?php

namespace Chikara\Tests;

use App\Entities\Trial\Definition;
use App\Entities\TrialEntity;
use App\Models\Trial;
use Chikara\Entities\EntitiesDescriptor;
use Illuminate\Support\Facades\File;

class EntityRemoveCommandTest extends TestCase
{
    private ?string $routesBackup = null;

    private ?string $menuBackup = null;

    private bool $routesExisted = false;

    private bool $menuExisted = false;

    private string $routesSource = '';

    protected function setUp(): void
    {
        parent::setUp();

        $routes = base_path('routes/chikara.php');
        $menu = config_path('menu/top.php');
        $this->routesExisted = is_file($routes);
        $this->menuExisted = is_file($menu);
        $this->routesBackup = $this->routesExisted ? (string) file_get_contents($routes) : null;
        $this->menuBackup = $this->menuExisted ? (string) file_get_contents($menu) : null;
        $this->plant();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        $this->restore(base_path('routes/chikara.php'), $this->routesBackup, $this->routesExisted);
        $this->restore(config_path('menu/top.php'), $this->menuBackup, $this->menuExisted);

        parent::tearDown();
    }

    public function test_preview_without_a_terminal_does_not_delete(): void
    {
        $this->artisan('chikara:entity', ['operation' => 'remove', 'slug' => 'trial', '--no-interaction' => true])
            ->expectsOutputToContain('Preview')
            ->expectsOutputToContain('Entities/TrialEntity.php')
            ->expectsOutputToContain('trial_entity_list')
            ->expectsOutputToContain('trial_entity_show')
            ->expectsOutputToContain('Without an interactive terminal nothing is deleted')
            ->expectsOutputToContain('TrialKeepTest.php')
            ->assertFailed();

        $this->assertFileExists(app_path('Entities/TrialEntity.php'));
        $this->assertFileExists(app_path('Models/Trial.php'));
    }

    public function test_a_refused_confirmation_does_not_delete(): void
    {
        $this->artisan('chikara:entity', ['operation' => 'remove', 'slug' => 'trial'])
            ->expectsConfirmation('Delete these files?', 'no')
            ->assertFailed();

        $this->assertFileExists(app_path('Entities/TrialEntity.php'));
        $this->assertSame($this->routesSource, (string) file_get_contents(base_path('routes/chikara.php')));
        $this->assertNotNull(app(EntitiesDescriptor::class)->get('trial'));
    }

    public function test_confirmation_removes_the_entity_and_the_model_file(): void
    {
        $this->artisan('chikara:entity', ['operation' => 'remove', 'slug' => 'trial'])
            ->expectsConfirmation('Delete these files?', 'yes')
            ->expectsOutputToContain('the database table is kept')
            ->assertSuccessful();

        $this->assertFileDoesNotExist(app_path('Entities/TrialEntity.php'));
        $this->assertDirectoryDoesNotExist(app_path('Entities/Trial'));
        $this->assertFileDoesNotExist(app_path('Http/Controllers/Entities/Trial/TrialIndexController.php'));
        $this->assertFileDoesNotExist(app_path('Models/Trial.php'));
        $this->assertFileExists(base_path('tests/Feature/TrialKeepTest.php'));
        $this->assertSame($this->routesSource, (string) file_get_contents(base_path('routes/chikara.php')));
        $this->assertNull(app(EntitiesDescriptor::class)->get('trial'));
        $menu = (string) file_get_contents(config_path('menu/top.php'));
        $this->assertStringNotContainsString('@chikara:menu-begin trial', $menu);
        $this->assertStringNotContainsString('TrialEntity', $menu);
    }

    public function test_an_unknown_slug_stops_the_command(): void
    {
        $this->artisan('chikara:entity', ['operation' => 'remove', 'slug' => 'missing'])
            ->expectsOutputToContain('is not in the directory')
            ->assertFailed();

        $this->assertFileExists(app_path('Entities/TrialEntity.php'));
        $this->assertSame($this->routesSource, (string) file_get_contents(base_path('routes/chikara.php')));
    }

    public function test_an_unmarked_menu_reference_is_not_rewritten(): void
    {
        $path = config_path('menu/top.php');
        $before = (string) file_get_contents($path);
        file_put_contents($path, $before."\n// nota TrialEntity\n");
        $marked = (string) file_get_contents($path);

        $this->artisan('chikara:entity', ['operation' => 'remove', 'slug' => 'trial'])
            ->expectsConfirmation('Delete these files?', 'yes')
            ->expectsOutputToContain('outside the markers')
            ->expectsOutputToContain('nota TrialEntity')
            ->assertSuccessful();

        $this->assertSame($marked, (string) file_get_contents($path));
    }

    private function plant(): void
    {
        File::ensureDirectoryExists(base_path('routes'));
        File::ensureDirectoryExists(config_path('menu'));
        File::ensureDirectoryExists(app_path('Entities/Trial'));
        File::ensureDirectoryExists(app_path('Http/Controllers/Entities/Trial'));
        File::ensureDirectoryExists(app_path('Models'));
        File::ensureDirectoryExists(base_path('tests/Feature'));

        $this->routesSource = <<<'PHP'
<?php

use Chikara\Chikara;
use Illuminate\Support\Facades\Route;

Chikara::routes(function (): void {
    Route::get('async/trial', fn () => 'ok')->name('chikara.async.trial');
});
PHP;
        file_put_contents(base_path('routes/chikara.php'), $this->routesSource);
        file_put_contents(config_path('menu/top.php'), <<<'PHP'
<?php

return [
    // @chikara:menu-begin trial
    [
        'label' => 'Trial',
        'children' => [
            ['screen' => \App\Entities\TrialEntity::class, 'action' => 'index', 'label' => 'Elenco', 'icon' => 'list'],
        ],
    ],
    // @chikara:menu-end trial
];
PHP);
        file_put_contents(app_path('Entities/TrialEntity.php'), <<<'PHP'
<?php

namespace App\Entities;

use Chikara\Http\Entities\Screen;

class TrialEntity implements Screen
{
    public static function slug(): string
    {
        return 'trial';
    }

    public static function model(): string
    {
        return \App\Models\Trial::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return \App\Entities\Trial\Definition::class;
    }

    public function singular(): string
    {
        return 'Trial';
    }

    public function plural(): string
    {
        return 'Trial';
    }
}
PHP);
        file_put_contents(app_path('Entities/Trial/Definition.php'), "<?php\n");
        app(EntitiesDescriptor::class)->put('trial', [
            'screen' => TrialEntity::class,
            'model' => Trial::class,
            'definition' => Definition::class,
            'listing' => null,
            'operations' => ['list', 'show'],
            'soft_deletes' => false,
        ]);
        file_put_contents(app_path('Http/Controllers/Entities/Trial/TrialIndexController.php'), "<?php\n");
        file_put_contents(app_path('Http/Controllers/Entities/Trial/TrialShowController.php'), "<?php\n");
        file_put_contents(app_path('Models/Trial.php'), "<?php\n");
        file_put_contents(base_path('tests/Feature/TrialKeepTest.php'), "<?php\n// trial TrialEntity\n");
    }

    private function wipe(): void
    {
        foreach ([
            app_path('Entities/TrialEntity.php'),
            app_path('Entities/Trial/Definition.php'),
            app_path('Http/Controllers/Entities/Trial/TrialIndexController.php'),
            app_path('Http/Controllers/Entities/Trial/TrialShowController.php'),
            app_path('Models/Trial.php'),
            base_path('tests/Feature/TrialKeepTest.php'),
        ] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        foreach ([
            app_path('Http/Controllers/Entities/Trial'),
            app_path('Entities/Trial'),
        ] as $path) {
            if (is_dir($path)) {
                rmdir($path);
            }
        }
    }

    private function restore(string $path, ?string $backup, bool $existed): void
    {
        if ($existed) {
            file_put_contents($path, (string) $backup);

            return;
        }

        if (is_file($path)) {
            unlink($path);
        }
    }
}

namespace App\Entities;

use App\Entities\Trial\Definition;
use App\Models\Trial;
use Chikara\Http\Entities\Screen;

class TrialEntity implements Screen
{
    public static function slug(): string
    {
        return 'trial';
    }

    public static function model(): string
    {
        return Trial::class;
    }

    public static function listing(): ?string
    {
        return null;
    }

    public static function definition(): ?string
    {
        return Definition::class;
    }

    public function singular(): string
    {
        return 'Trial';
    }

    public function plural(): string
    {
        return 'Trial';
    }
}
