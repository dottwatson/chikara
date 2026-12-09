<?php

namespace Chikara\Install;

/**
 * Paths and route-file edits used by chikara:install.
 *
 * The route stub lives in stubs/routes. The menu stubs live in stubs/config/menu. withWebRequire()
 * appends a require for routes/chikara.php when the web routes file does not already mention it.
 * The menu is configuration and is not required from the routes file.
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
