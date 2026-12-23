<?php

namespace Chikara\Console;

use Chikara\Install\Installer;
use Chikara\Install\Readiness;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Artisan command chikara:install.
 *
 * Publishes config/chikara.php, routes/chikara.php, config/menu/top.php,
 * config/menu/sidebar.php, app/Acl/AclAdapter.php, and bootstrap/chikara-entities.php when those
 * files are absent, appends the panel require to routes/web.php when it is not already loaded,
 * and publishes the chikara-assets tag when the package dist directory exists. It also copies
 * the Laravel AI conversation migrations, which that package does not load on its own. An
 * existing file is left as it is. A newly published config points acl at App\Acl\AclAdapter.
 * After the files, the
 * command checks required tables and, on an interactive terminal, offers migrate and the first
 * account. It then runs chikara:doctor on the same output. --dry-run prints the writes without
 * performing them. --no-interaction skips migrate and account creation. A missing routes/web.php
 * fails the command. A panel already required from bootstrap/app.php is treated as loaded.
 */
class InstallCommand extends Command
{
    protected $signature = 'chikara:install {--dry-run : Print the operations without writing files}';

    protected $description = 'Publish Chikara config, routes, ACL adapter, entity directory, and assets';

    /**
     * Publish the panel files, offer migrations and the first account, then run the doctor.
     *
     * @param  Installer  $installer  Paths and stub contents.
     * @param  Readiness  $readiness  Table and user checks.
     * @return int Command::SUCCESS, or Command::FAILURE when routes/web.php is missing or migrate fails.
     */
    public function handle(Installer $installer, Readiness $readiness): int
    {
        $dry = (bool) $this->option('dry-run');

        $this->publishConfig($installer, $dry);
        $this->publishAcl($installer, $dry);
        $this->publishEntities($installer, $dry);
        $this->publishRoutes($installer, $dry);
        $this->publishMenu($installer, $dry);

        if (! $this->linkWeb($installer, $dry)) {
            return self::FAILURE;
        }

        $this->publishAssets($installer, $dry);
        $this->publishAssistantMigrations($installer, $dry);

        if ($dry) {
            $this->planReadiness();
            $this->components->twoColumnDetail('Doctor', 'would run chikara:doctor');

            return self::SUCCESS;
        }

        if (! $this->ensureMigrations($readiness)) {
            return self::FAILURE;
        }

        $this->ensureSuperadmin($readiness);
        $this->runDoctor();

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

        file_put_contents($target, $installer->publishedConfig());
        $this->components->twoColumnDetail('Config', 'published');
    }

    /**
     * Write the application ACL adapter when app/Acl/AclAdapter.php does not exist.
     *
     * @param  Installer  $installer  Source of the stub.
     * @param  bool  $dry  True prints the planned write and does not write.
     */
    private function publishAcl(Installer $installer, bool $dry): void
    {
        $target = app_path('Acl/AclAdapter.php');

        if (is_file($target)) {
            $this->components->twoColumnDetail('ACL', 'already present');

            return;
        }

        if ($dry) {
            $this->components->twoColumnDetail('ACL', 'would write app/Acl/AclAdapter.php');

            return;
        }

        $directory = dirname($target);

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        file_put_contents($target, $installer->aclStub());
        $this->components->twoColumnDetail('ACL', 'app/Acl/AclAdapter.php written');
    }

    /**
     * Write the empty entity directory when bootstrap/chikara-entities.php does not exist.
     *
     * @param  Installer  $installer  Source of the stub.
     * @param  bool  $dry  True prints the planned write and does not write.
     */
    private function publishEntities(Installer $installer, bool $dry): void
    {
        $target = base_path('bootstrap/chikara-entities.php');

        if (is_file($target)) {
            $this->components->twoColumnDetail('Entities', 'already present');

            return;
        }

        if ($dry) {
            $this->components->twoColumnDetail('Entities', 'would write bootstrap/chikara-entities.php');

            return;
        }

        $directory = dirname($target);

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        file_put_contents($target, $installer->entitiesStub());
        $this->components->twoColumnDetail('Entities', 'bootstrap/chikara-entities.php written');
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

    /**
     * Copy the Laravel AI conversation migrations when the application does not have them.
     *
     * laravel/ai publishes those files and does not load them. The copy does not run migrate.
     *
     * @param  Installer  $installer  Source and destination of the conversation migrations.
     * @param  bool  $dry  True prints the planned copy and does not write.
     */
    private function publishAssistantMigrations(Installer $installer, bool $dry): void
    {
        if ($installer->assistantMigrationsPublished()) {
            $this->components->twoColumnDetail('AI migrations', 'already present');

            return;
        }

        if ($dry) {
            $this->components->twoColumnDetail('AI migrations', 'would publish laravel/ai conversation migrations');

            return;
        }

        if (! $installer->publishAssistantMigrations()) {
            $this->components->warn('Laravel AI conversation migrations could not be published.');

            return;
        }

        $this->components->twoColumnDetail('AI migrations', 'published');
    }

    /**
     * Print the migration and account steps that a real install would consider.
     */
    private function planReadiness(): void
    {
        $this->components->twoColumnDetail('Migrate', 'would check required tables, including assistant conversations');
        $this->components->twoColumnDetail('User', 'would create a superadmin when the users table is empty');
    }

    /**
     * Offer migrate when required tables are missing.
     *
     * An interactive terminal is asked before migrate runs. --no-interaction prints the missing
     * tables and does not migrate. A declined prompt leaves the tables as they are.
     *
     * @param  Readiness  $readiness  Table checks.
     * @return bool False when migrate was started and failed. True otherwise.
     */
    private function ensureMigrations(Readiness $readiness): bool
    {
        if (! $readiness->connected()) {
            $this->components->twoColumnDetail('Migrate', 'database connection failed');

            return true;
        }

        $missing = $readiness->missingTables();

        if ($missing === []) {
            $this->components->twoColumnDetail('Migrate', 'required tables already present');

            return true;
        }

        $this->components->twoColumnDetail('Migrate', 'missing '.implode(', ', $missing));

        if (! $this->input->isInteractive()) {
            $this->components->warn('Without an interactive terminal migrations are not run. Run php artisan migrate.');

            return true;
        }

        if (! $this->confirm('Required tables are missing. Run php artisan migrate now?', true)) {
            $this->components->twoColumnDetail('Migrate', 'skipped');

            return true;
        }

        $status = $this->call('migrate', [
            '--force' => true,
        ]);

        if ($status !== self::SUCCESS) {
            $this->components->error('Migrations failed.');

            return false;
        }

        $stillMissing = $readiness->missingTables();

        if ($stillMissing !== []) {
            $this->components->warn('Still missing '.implode(', ', $stillMissing).'.');
        } else {
            $this->components->twoColumnDetail('Migrate', 'required tables ready');
        }

        return true;
    }

    /**
     * Offer the first account when the guard user table is empty.
     *
     * Superadmin is not stored on the user. After the account exists, App\Acl\AclAdapter::superadmin()
     * decides who bypasses panel checks. --no-interaction skips creation.
     *
     * @param  Readiness  $readiness  User table checks and account write.
     */
    private function ensureSuperadmin(Readiness $readiness): void
    {
        $count = $readiness->userCount();

        if ($count === null) {
            $this->components->twoColumnDetail('User', 'users table is missing');

            return;
        }

        if ($count > 0) {
            $this->components->twoColumnDetail('User', 'already present');

            return;
        }

        if (! $this->input->isInteractive()) {
            $this->components->warn('Without an interactive terminal no user is created.');

            return;
        }

        if (! $this->confirm('No users found. Create the superadmin now?', true)) {
            $this->components->twoColumnDetail('User', 'skipped');

            return;
        }

        $name = trim((string) $this->ask('Name'));
        $email = trim((string) $this->ask('Email'));
        $password = (string) $this->secret('Password');
        $confirmation = (string) $this->secret('Confirm password');
        $errors = $readiness->createUser($name, $email, $password, $confirmation);

        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->components->error($error);
            }

            $this->components->twoColumnDetail('User', 'not created');

            return;
        }

        $this->components->twoColumnDetail('User', $email.' created');
    }

    /**
     * Reload published panel files into this process and run chikara:doctor.
     *
     * Doctor output is written on the same terminal. A doctor failure does not change the install
     * exit code: the files are already in place, and doctor reports what still needs attention.
     */
    private function runDoctor(): void
    {
        $this->reloadPublishedPanel();
        $this->newLine();
        $this->components->twoColumnDetail('Doctor', 'running chikara:doctor');

        try {
            $this->call('chikara:doctor');
        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());
        }
    }

    /**
     * Load the published ACL class and panel routes so doctor sees the files just written.
     */
    private function reloadPublishedPanel(): void
    {
        $config = config_path('chikara.php');

        if (is_file($config)) {
            $published = include $config;

            if (is_array($published) && isset($published['acl'])) {
                config(['chikara.acl' => $published['acl']]);
            }
        }

        $acl = config('chikara.acl');
        $adapter = app_path('Acl/AclAdapter.php');

        if (is_string($acl) && $acl !== '' && ! class_exists($acl) && is_file($adapter)) {
            require_once $adapter;
        }

        if (Route::has('chikara.login')) {
            return;
        }

        $routes = base_path('routes/chikara.php');

        if (is_file($routes)) {
            require $routes;
        }
    }
}
