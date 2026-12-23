<?php

namespace Chikara\Install;

use Laravel\Ai\AiServiceProvider;
use ReflectionClass;

/**
 * Paths and route-file edits used by chikara:install.
 *
 * The route stub lives in stubs/routes. The menu stubs live in stubs/config/menu. The ACL stub
 * lives in stubs/acl. The empty entity directory lives in stubs/bootstrap. withWebRequire()
 * appends a require for routes/chikara.php when the web routes file does not already mention it.
 * The menu is configuration and is not required from the routes file. publishedConfig() copies
 * the package config and points acl at App\Acl\AclAdapter. publishAssistantMigrations() copies
 * the laravel/ai conversation migrations, which that package does not load on its own.
 */
class Installer
{
    /**
     * Read the panel routes stub.
     *
     * @return string Contents of stubs/routes/chikara.php.
     */
    public function routesStub(): string
    {
        $stub = dirname(__DIR__, 2).'/stubs/routes/chikara.php';

        return (string) file_get_contents($stub);
    }

    /**
     * Read the top-bar menu stub.
     *
     * @return string Contents of stubs/config/menu/top.php.
     */
    public function topStub(): string
    {
        return $this->stub('config/menu/top.php');
    }

    /**
     * Read the side-bar menu stub.
     *
     * @return string Contents of stubs/config/menu/sidebar.php.
     */
    public function sidebarStub(): string
    {
        return $this->stub('config/menu/sidebar.php');
    }

    /**
     * Read the application ACL adapter stub.
     *
     * @return string Contents of stubs/acl/AclAdapter.php.
     */
    public function aclStub(): string
    {
        return $this->stub('acl/AclAdapter.php');
    }

    /**
     * Read the empty entity directory stub.
     *
     * @return string Contents of stubs/bootstrap/chikara-entities.php.
     */
    public function entitiesStub(): string
    {
        return $this->stub('bootstrap/chikara-entities.php');
    }

    /**
     * Build the application config published by install.
     *
     * The package default stays GateAclAdapter. A newly published file points acl at
     * App\Acl\AclAdapter, which install writes beside this config.
     *
     * @return string Config contents ready to write to config/chikara.php.
     */
    public function publishedConfig(): string
    {
        $contents = (string) file_get_contents($this->configSource());
        $contents = str_replace(
            "use Chikara\\DataTables\\DatatablesAdapter;\nuse Chikara\\Support\\GateAclAdapter;\n",
            "use App\\Acl\\AclAdapter;\nuse Chikara\\DataTables\\DatatablesAdapter;\n",
            $contents,
        );

        return str_replace(
            "'acl' => GateAclAdapter::class,",
            "'acl' => AclAdapter::class,",
            $contents,
        );
    }

    /**
     * Read one package stub.
     *
     * @param  string  $path  Path inside the stubs directory.
     * @return string The stub contents.
     */
    private function stub(string $path): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2).'/stubs/'.$path);
    }

    /**
     * Path of the package config file that install publishes.
     *
     * @return string Absolute path of config/chikara.php inside the package.
     */
    public function configSource(): string
    {
        return dirname(__DIR__, 2).'/config/chikara.php';
    }

    /**
     * Path of the built front-end assets.
     *
     * @return string Absolute path of the package dist directory.
     */
    public function distPath(): string
    {
        return dirname(__DIR__, 2).'/dist';
    }

    /**
     * Directory of the Laravel AI conversation migrations.
     *
     * laravel/ai publishes these files and does not load them. Install copies them into the
     * application so migrate can create the assistant tables.
     *
     * @return string|null Absolute path, or null when laravel/ai is absent.
     */
    public function assistantMigrationDirectory(): ?string
    {
        if (! class_exists(AiServiceProvider::class)) {
            return null;
        }

        $provider = (new ReflectionClass(AiServiceProvider::class))->getFileName();

        if (! is_string($provider) || $provider === '') {
            return null;
        }

        $directory = dirname($provider, 2).'/database/migrations';

        return is_dir($directory) ? $directory : null;
    }

    /**
     * Report whether the application already has the conversation migration.
     *
     * A published copy keeps the original suffix, even when the timestamp prefix changes.
     */
    public function assistantMigrationsPublished(): bool
    {
        foreach (glob(database_path('migrations/*.php')) ?: [] as $file) {
            if (str_ends_with($file, 'create_agent_conversations_table.php')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Copy missing Laravel AI migrations into the application.
     *
     * An existing file with the same suffix is left as it is. The method does not run migrate.
     *
     * @return bool True when every source migration is present afterwards. False when the source is missing or a copy fails.
     */
    public function publishAssistantMigrations(): bool
    {
        $source = $this->assistantMigrationDirectory();

        if ($source === null) {
            return false;
        }

        $targetDirectory = database_path('migrations');

        if (! is_dir($targetDirectory) && ! mkdir($targetDirectory, 0755, true) && ! is_dir($targetDirectory)) {
            return false;
        }

        foreach (glob($source.'/*.php') ?: [] as $file) {
            $suffix = $this->migrationSuffix(basename($file));

            if ($this->applicationHasMigrationSuffix($suffix)) {
                continue;
            }

            $destination = $targetDirectory.'/'.basename($file);

            if (is_file($destination)) {
                $destination = $targetDirectory.'/'.date('Y_m_d_His').'_'.$suffix;
            }

            if (! copy($file, $destination)) {
                return false;
            }
        }

        return $this->assistantMigrationsPublished();
    }

    /**
     * Strip the timestamp prefix from a migration filename.
     *
     * @param  string  $filename  Migration basename.
     * @return string The suffix, including the .php extension.
     */
    private function migrationSuffix(string $filename): string
    {
        $suffix = preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', $filename);

        return is_string($suffix) && $suffix !== '' ? $suffix : $filename;
    }

    /**
     * Report whether the application already has a migration with this suffix.
     *
     * @param  string  $suffix  Filename without the timestamp prefix.
     */
    private function applicationHasMigrationSuffix(string $suffix): bool
    {
        foreach (glob(database_path('migrations/*.php')) ?: [] as $file) {
            if (str_ends_with($file, $suffix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Detect an existing require of the panel routes file.
     *
     * @param  string  $contents  Current contents of routes/web.php.
     * @return bool True when the contents mention chikara.php.
     */
    public function loadsPanel(string $contents): bool
    {
        return str_contains($contents, 'chikara.php');
    }

    /**
     * Append the panel route require when it is missing.
     *
     * @param  string  $contents  Current contents of routes/web.php.
     * @return string The same contents, plus a require of chikara.php when that file was not already mentioned.
     */
    public function withWebRequire(string $contents): string
    {
        if (! $this->loadsPanel($contents)) {
            $contents = rtrim($contents, "\r\n")."\n\nrequire __DIR__.'/chikara.php';\n";
        }

        return $contents;
    }
}
