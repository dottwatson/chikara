<?php

namespace Chikara\Console;

use Chikara\Install\Installer;
use Illuminate\Console\Command;

/**
 * Artisan command chikara:install.
 *
 * Publishes config/chikara.php, routes/chikara.php, and routes/menu.php when those files are
 * absent, appends their requires to routes/web.php when they are not already loaded, and publishes
 * the chikara-assets tag when the package dist directory exists. An existing file is left as it
 * is. --dry-run prints the writes without performing them. A missing routes/web.php fails the
 * command. A panel already required from bootstrap/app.php is treated as loaded when the menu is
 * also loaded.
 */
class InstallCommand extends Command
{
    protected $signature = 'chikara:install {--dry-run : Stampa le operazioni senza scrivere file}';

    protected $description = 'Pubblica config, rotte e asset di Chikara';

    /**
     * Publish the config, the routes, the menu, the web requires, and the assets.
     *
     * @param  Installer  $installer  Paths and stub contents.
     * @return int Command::SUCCESS, or Command::FAILURE when routes/web.php is missing.
     */
    public function handle(Installer $installer): int
    {
        $dry = (bool) $this->option('dry-run');

        $this->publishConfig($installer, $dry);
        $this->publishRoutes($installer, $dry);
        $this->publishMenu($installer, $dry);

        if (! $this->linkWeb($installer, $dry)) {
            return self::FAILURE;
        }

        $this->publishAssets($installer, $dry);

        return self::SUCCESS;
    }

    /**
     * Copy the package config when the application does not have one.
     *
     * @param  Installer  $installer  Source of config/chikara.php.
     * @param  bool  $dry  True prints the planned copy and does not write.
     */
    private function publishConfig(Installer $installer, bool $dry): void
    {
        $target = config_path('chikara.php');

        if (is_file($target)) {
            $this->components->twoColumnDetail('Config', 'già presente');

            return;
        }

        if ($dry) {
            $this->components->twoColumnDetail('Config', 'pubblicherei config/chikara.php');

            return;
        }

        copy($installer->configSource(), $target);
        $this->components->twoColumnDetail('Config', 'pubblicata');
    }

    /**
     * Write the routes stub when routes/chikara.php does not exist.
     *
     * @param  Installer  $installer  Source of the stub.
     * @param  bool  $dry  True prints the planned write and does not write.
     */
    private function publishRoutes(Installer $installer, bool $dry): void
    {
        $target = base_path('routes/chikara.php');

        if (is_file($target)) {
            $this->components->twoColumnDetail('Rotte', 'già presenti');

            return;
        }

        if ($dry) {
            $this->components->twoColumnDetail('Rotte', 'scriverei routes/chikara.php');

            return;
        }

        file_put_contents($target, $installer->routesStub());
        $this->components->twoColumnDetail('Rotte', 'scritte');
    }

    /**
     * Write the menu stub when routes/menu.php does not exist.
     *
     * @param  Installer  $installer  Source of the stub.
     * @param  bool  $dry  True prints the planned write and does not write.
     */
    private function publishMenu(Installer $installer, bool $dry): void
    {
        $target = base_path('routes/menu.php');

        if (is_file($target)) {
            $this->components->twoColumnDetail('Menu', 'già presente');

            return;
        }

        if ($dry) {
            $this->components->twoColumnDetail('Menu', 'scriverei routes/menu.php');

            return;
        }

        file_put_contents($target, $installer->menuStub());
        $this->components->twoColumnDetail('Menu', 'scritto');
    }

    /**
     * Append the missing requires to routes/web.php.
     *
     * @param  Installer  $installer  Decides which requires are already present and builds the new contents.
     * @param  bool  $dry  True prints the planned requires and does not write.
     * @return bool False when routes/web.php is missing. True when the file was already linked, is loaded from bootstrap/app.php, or was updated.
     */
    private function linkWeb(Installer $installer, bool $dry): bool
    {
        $path = base_path('routes/web.php');

        if (! is_file($path)) {
            $this->components->error('Manca routes/web.php.');

            return false;
        }

        $contents = (string) file_get_contents($path);

        if ($installer->loadsPanel($contents) && $installer->loadsMenu($contents)) {
            $this->components->twoColumnDetail('Web', 'già presente');

            return true;
        }

        $bootstrap = base_path('bootstrap/app.php');

        if (is_file($bootstrap) && str_contains((string) file_get_contents($bootstrap), 'routes/chikara.php') && $installer->loadsMenu($contents)) {
            $this->components->twoColumnDetail('Web', 'già caricato da bootstrap/app.php');

            return true;
        }

        if ($dry) {
            if (! $installer->loadsPanel($contents)) {
                $this->components->twoColumnDetail('Web', "aggiungerei require __DIR__.'/chikara.php'");
            }

            if (! $installer->loadsMenu($contents)) {
                $this->components->twoColumnDetail('Web', "aggiungerei require __DIR__.'/menu.php'");
            }

            return true;
        }

        file_put_contents($path, $installer->withWebRequire($contents));
        $this->components->twoColumnDetail('Web', 'collegato');

        return true;
    }

    /**
     * Publish the chikara-assets tag when dist exists.
     *
     * @param  Installer  $installer  Supplies the dist path.
     * @param  bool  $dry  True prints the planned publish and does not call vendor:publish.
     * @return void Does nothing beyond a notice when dist is absent.
     */
    private function publishAssets(Installer $installer, bool $dry): void
    {
        if (! is_dir($installer->distPath())) {
            $this->components->twoColumnDetail('Asset', 'dist assente');

            return;
        }

        if ($dry) {
            $this->components->twoColumnDetail('Asset', 'pubblicherei il tag chikara-assets');

            return;
        }

        $this->call('vendor:publish', [
            '--tag' => 'chikara-assets',
        ]);
    }
}
