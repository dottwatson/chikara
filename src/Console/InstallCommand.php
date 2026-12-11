<?php

namespace Chikara\Console;

use Chikara\Install\Installer;
use Illuminate\Console\Command;

/**
 * Artisan command chikara:install.
 *
 * Publishes config/chikara.php, routes/chikara.php, config/menu/top.php, and
 * config/menu/sidebar.php when those files are absent, appends the panel require to routes/web.php
 * when it is not already loaded, and publishes the chikara-assets tag when the package dist
 * directory exists. An existing file is left as it is. --dry-run prints the writes without
 * performing them. A missing routes/web.php fails the command. A panel already required from
 * bootstrap/app.php is treated as loaded.
 */
class InstallCommand extends Command
{
    protected $signature = 'chikara:install {--dry-run : Print the operations without writing files}';

    protected $description = 'Publish Chikara config, routes, and assets';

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
            $this->components->twoColumnDetail('Config', 'already present');

            return;
        }

        if ($dry) {
            $this->components->twoColumnDetail('Config', 'would publish config/chikara.php');

            return;
        }

        copy($installer->configSource(), $target);
        $this->components->twoColumnDetail('Config', 'published');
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
            $this->components->twoColumnDetail('Routes', 'already present');

            return;
        }

        if ($dry) {
            $this->components->twoColumnDetail('Routes', 'would write routes/chikara.php');

            return;
        }

        file_put_contents($target, $installer->routesStub());
        $this->components->twoColumnDetail('Routes', 'written');
    }

    /**
     * Write the menu stubs when the config files do not exist.
     *
     * @param  Installer  $installer  Source of the stubs.
     * @param  bool  $dry  True prints the planned writes and does not write.
     */
    private function publishMenu(Installer $installer, bool $dry): void
    {
        $this->writeMenu($installer->topStub(), config_path('menu/top.php'), 'config/menu/top.php', $dry);
        $this->writeMenu($installer->sidebarStub(), config_path('menu/sidebar.php'), 'config/menu/sidebar.php', $dry);
    }

    /**
     * Write one menu stub when its target is absent.
     *
     * @param  string  $stub  Stub contents.
     * @param  string  $target  Absolute path of the config file.
     * @param  string  $label  Path printed in the command output.
     * @param  bool  $dry  True prints the planned write and does not write.
     */
    private function writeMenu(string $stub, string $target, string $label, bool $dry): void
    {
        if (is_file($target)) {
            $this->components->twoColumnDetail('Menu', $label.' already present');

            return;
        }

        if ($dry) {
            $this->components->twoColumnDetail('Menu', 'would write '.$label);

            return;
        }

        $directory = dirname($target);

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        file_put_contents($target, $stub);
        $this->components->twoColumnDetail('Menu', $label.' written');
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
            $this->components->error('routes/web.php is missing.');

            return false;
        }

        $contents = (string) file_get_contents($path);

        if ($installer->loadsPanel($contents)) {
            $this->components->twoColumnDetail('Web', 'already present');

            return true;
        }

        $bootstrap = base_path('bootstrap/app.php');

        if (is_file($bootstrap) && str_contains((string) file_get_contents($bootstrap), 'routes/chikara.php')) {
            $this->components->twoColumnDetail('Web', 'already loaded from bootstrap/app.php');

            return true;
        }

        if ($dry) {
            $this->components->twoColumnDetail('Web', "would add require __DIR__.'/chikara.php'");

            return true;
        }

        file_put_contents($path, $installer->withWebRequire($contents));
        $this->components->twoColumnDetail('Web', 'linked');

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
            $this->components->twoColumnDetail('Asset', 'dist is missing');

            return;
        }

        if ($dry) {
            $this->components->twoColumnDetail('Asset', 'would publish the chikara-assets tag');

            return;
        }

        $this->call('vendor:publish', [
            '--tag' => 'chikara-assets',
        ]);
    }
}
