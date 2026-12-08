<?php

namespace Chikara\Install;

/**
 * Paths and route-file edits used by chikara:install.
 *
 * The stubs live in the package stubs/routes directory. withWebRequire() appends a require for
 * routes/chikara.php and routes/menu.php when the web routes file does not already mention those
 * names.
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
     * Read the menu stub.
     *
     * @return string Contents of stubs/routes/menu.php.
     */
    public function menuStub(): string
    {
        $stub = dirname(__DIR__, 2).'/stubs/routes/menu.php';

        return (string) file_get_contents($stub);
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
     * Detect an existing require of the menu file.
     *
     * @param  string  $contents  Current contents of routes/web.php.
     * @return bool True when the contents mention menu.php.
     */
    public function loadsMenu(string $contents): bool
    {
        return str_contains($contents, 'menu.php');
    }

    /**
     * Append the missing route requires.
     *
     * @param  string  $contents  Current contents of routes/web.php.
     * @return string The same contents, plus a require of chikara.php and then menu.php for each file that was not already mentioned.
     */
    public function withWebRequire(string $contents): string
    {
        if (! $this->loadsPanel($contents)) {
            $contents = rtrim($contents, "\r\n")."\n\nrequire __DIR__.'/chikara.php';\n";
        }

        if (! $this->loadsMenu($contents)) {
            $contents = rtrim($contents, "\r\n")."\nrequire __DIR__.'/menu.php';\n";
        }

        return $contents;
    }
}
