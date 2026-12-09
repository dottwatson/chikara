<?php

namespace Chikara\Tests;

use Chikara\Console\EntityRoutes;
use Illuminate\Support\Facades\File;

class EntityRemoveCommandTest extends TestCase
{
    private ?string $routesBackup = null;

    private ?string $menuBackup = null;

    private bool $routesExisted = false;

    private bool $menuExisted = false;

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
        $this->artisan('chikara:entity:remove', ['slug' => 'trial', '--no-interaction' => true])
            ->expectsOutputToContain('Anteprima')
            ->expectsOutputToContain('Entities/TrialEntity.php')
            ->expectsOutputToContain('trial_entity_list')
            ->expectsOutputToContain('trial_entity_show')
            ->expectsOutputToContain('Senza un terminale interattivo non cancello')
            ->expectsOutputToContain('TrialKeepTest.php')
            ->assertFailed();

        $this->assertFileExists(app_path('Entities/TrialEntity.php'));
        $this->assertFileExists(app_path('Models/Trial.php'));
    }

    public function test_a_refused_confirmation_does_not_delete(): void
    {
        $this->artisan('chikara:entity:remove', ['slug' => 'trial'])
            ->expectsConfirmation('Cancello questi file?', 'no')
            ->assertFailed();

        $this->assertFileExists(app_path('Entities/TrialEntity.php'));
        $this->assertStringContainsString('@chikara:begin trial', (string) file_get_contents(base_path('routes/chikara.php')));
    }

    public function test_confirmation_removes_the_entity_and_keeps_the_model(): void
    {
        $this->artisan('chikara:entity:remove', ['slug' => 'trial'])
            ->expectsConfirmation('Cancello questi file?', 'yes')
            ->expectsOutputToContain('resta, nessuna tabella viene eliminata')
            ->assertSuccessful();

        $this->assertFileDoesNotExist(app_path('Entities/TrialEntity.php'));
        $this->assertDirectoryDoesNotExist(app_path('Entities/Trial'));
        $this->assertFileDoesNotExist(app_path('Http/Controllers/Entities/Trial/TrialIndexController.php'));
        $this->assertFileExists(app_path('Models/Trial.php'));
        $this->assertFileExists(base_path('tests/Feature/TrialKeepTest.php'));
        $routes = (string) file_get_contents(base_path('routes/chikara.php'));
        $this->assertStringNotContainsString('@chikara:begin trial', $routes);
        $this->assertStringNotContainsString('TrialIndexController', $routes);
        $menu = (string) file_get_contents(config_path('menu/top.php'));
        $this->assertStringNotContainsString('@chikara:menu-begin trial', $menu);
        $this->assertStringNotContainsString('TrialEntity', $menu);
    }

    public function test_force_removes_without_asking(): void
    {
        $this->artisan('chikara:entity:remove', ['slug' => 'trial', '--force' => true])
            ->assertSuccessful();

        $this->assertFileDoesNotExist(app_path('Entities/TrialEntity.php'));
        $this->assertFileExists(app_path('Models/Trial.php'));
    }

    public function test_a_modified_route_block_stops_the_command(): void
    {
        $path = base_path('routes/chikara.php');
        file_put_contents($path, str_replace('List page.', 'Changed page.', (string) file_get_contents($path)));

        $this->artisan('chikara:entity:remove', ['slug' => 'trial'])
            ->expectsOutputToContain('Il blocco rotte differisce')
            ->assertFailed();

        $this->assertFileExists(app_path('Entities/TrialEntity.php'));
        $this->assertStringContainsString('Changed page.', (string) file_get_contents($path));
    }

    public function test_model_flag_deletes_only_the_model_file(): void
    {
        $this->artisan('chikara:entity:remove', ['slug' => 'trial', '--force' => true, '--model' => true])
            ->expectsOutputToContain('lo cancello')
            ->assertSuccessful();

        $this->assertFileDoesNotExist(app_path('Models/Trial.php'));
        $this->assertFileDoesNotExist(app_path('Entities/TrialEntity.php'));
    }

    public function test_an_unmarked_menu_reference_is_not_rewritten(): void
    {
        $path = config_path('menu/top.php');
        $before = (string) file_get_contents($path);
        file_put_contents($path, $before."\n// nota TrialEntity\n");
        $marked = (string) file_get_contents($path);

        $this->artisan('chikara:entity:remove', ['slug' => 'trial', '--force' => true])
            ->expectsOutputToContain('fuori dai marcatori')
            ->expectsOutputToContain('nota TrialEntity')
            ->assertSuccessful();

        $this->assertSame($marked, (string) file_get_contents($path));
    }

    private function plant(): void
    {
        $block = EntityRoutes::block('trial', 'Trial', true, ['show'], false);
        File::ensureDirectoryExists(base_path('routes'));
        File::ensureDirectoryExists(config_path('menu'));
        File::ensureDirectoryExists(app_path('Entities/Trial'));
        File::ensureDirectoryExists(app_path('Http/Controllers/Entities/Trial'));
        File::ensureDirectoryExists(app_path('Models'));
        File::ensureDirectoryExists(base_path('tests/Feature'));

        file_put_contents(base_path('routes/chikara.php'), <<<PHP
<?php

use App\\Http\\Controllers\\Entities\\Trial\\TrialIndexController;
use App\\Http\\Controllers\\Entities\\Trial\\TrialShowController;
use Chikara\\Chikara;

Chikara::routes(function (): void {
{$block}
});
PHP);
        file_put_contents(config_path('menu/top.php'), <<<'PHP'
<?php

return [
    // @chikara:menu-begin trial
    [
        'label' => 'Trial',
        'order' => 100,
        'children' => [
            ['screen' => \App\Entities\TrialEntity::class, 'action' => 'index', 'label' => 'Elenco', 'icon' => 'list', 'order' => 1],
        ],
    ],
    // @chikara:menu-end trial
];
PHP);
        file_put_contents(app_path('Entities/TrialEntity.php'), "<?php\n");
        file_put_contents(app_path('Entities/Trial/Definition.php'), "<?php\n");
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
