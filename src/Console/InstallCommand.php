<?php

namespace Chikara\Console;

use Chikara\Install\Installer;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

class InstallCommand extends Command
{
    protected $signature = 'chikara:install {--no-npm : Salta npm install e la build}';

    protected $description = 'Collega config, rotte, Vite e il workspace npm di Chikara';

    public function handle(Installer $installer): int
    {
        $this->publishConfig($installer);
        $this->publishRoutes($installer);
        $bootstrapReady = $this->linkBootstrap($installer);
        $viteReady = $this->linkVite($installer);
        $workspaceAdded = $this->linkWorkspace($installer);

        if (! $bootstrapReady || ! $viteReady) {
            return self::FAILURE;
        }

        if ($this->option('no-npm')) {
            $this->components->twoColumnDetail('npm', 'saltato');

            return self::SUCCESS;
        }

        return $this->installFrontend($workspaceAdded);
    }

    private function publishConfig(Installer $installer): void
    {
        $target = config_path('chikara.php');

        if (is_file($target)) {
            $this->components->twoColumnDetail('Config', 'già presente');

            return;
        }

        copy($installer->configSource(), $target);
        $this->components->twoColumnDetail('Config', 'pubblicata');
    }

    private function publishRoutes(Installer $installer): void
    {
        $target = base_path('routes/chikara.php');

        if (is_file($target)) {
            $this->components->twoColumnDetail('Rotte', 'già presenti');

            return;
        }

        file_put_contents($target, $installer->routesStub());
        $this->components->twoColumnDetail('Rotte', 'scritte');
    }

    private function linkBootstrap(Installer $installer): bool
    {
        $path = base_path('bootstrap/app.php');
        $original = (string) file_get_contents($path);
        $patched = $installer->patchBootstrap($original);

        if ($patched !== $original) {
            file_put_contents($path, $patched);
            $this->components->twoColumnDetail('Bootstrap', 'collegato');
        } else {
            $this->components->twoColumnDetail('Bootstrap', 'già collegato');
        }

        $ready = str_contains($patched, 'routes/chikara.php')
            && str_contains($patched, 'shouldRenderJsonWhen')
            && str_contains($patched, 'ajax()');

        if (! $ready) {
            $this->components->error('bootstrap/app.php non ha la forma attesa. Servono il require di routes/chikara.php e shouldRenderJsonWhen per le richieste ajax.');
        }

        return $ready;
    }

    private function linkVite(Installer $installer): bool
    {
        $path = base_path('vite.config.js');

        if (! is_file($path)) {
            $this->components->error('Manca vite.config.js.');

            return false;
        }

        $original = (string) file_get_contents($path);
        $patched = $installer->patchViteConfig($original);

        if ($patched !== $original) {
            file_put_contents($path, $patched);
            $this->components->twoColumnDetail('Vite', 'collegato');
        } else {
            $this->components->twoColumnDetail('Vite', 'già collegato');
        }

        $ready = str_contains($patched, Installer::JS) && str_contains($patched, 'preserveSymlinks');

        if (! $ready) {
            $this->components->error('vite.config.js non ha la forma attesa. Servono preserveSymlinks e gli input di Chikara.');
        }

        return $ready;
    }

    private function linkWorkspace(Installer $installer): bool
    {
        $path = base_path('package.json');
        $workspace = $installer->workspacePath(base_path());
        $original = (string) file_get_contents($path);
        $patched = $installer->patchPackageJson($original, $workspace);

        if ($patched !== $original) {
            file_put_contents($path, $patched);
            $this->components->twoColumnDetail('Workspace', $workspace);

            return true;
        }

        $this->components->twoColumnDetail('Workspace', 'già presente');

        return false;
    }

    private function installFrontend(bool $workspaceAdded): int
    {
        $needsInstall = $workspaceAdded
            || ! is_file(base_path('node_modules/bootstrap/package.json'))
            || ! is_file(base_path('node_modules/@tabler/icons-webfont/package.json'));
        $needsBuild = $needsInstall || ! $this->manifestHasChikara();

        if ($needsInstall && ! $this->runNpm(['install'])) {
            return self::FAILURE;
        }

        if (! $needsInstall) {
            $this->components->twoColumnDetail('npm install', 'dipendenze presenti');
        }

        if ($needsBuild && ! $this->runNpm(['run', 'build'])) {
            return self::FAILURE;
        }

        if (! $needsBuild) {
            $this->components->twoColumnDetail('Build', 'manifest presente');
        }

        return self::SUCCESS;
    }

    private function manifestHasChikara(): bool
    {
        $manifest = base_path('public/build/manifest.json');

        if (! is_file($manifest)) {
            return false;
        }

        $contents = (string) file_get_contents($manifest);

        return str_contains($contents, Installer::JS)
            && str_contains($contents, Installer::DATATABLES_JS);
    }

    /**
     * @param  list<string>  $arguments
     */
    private function runNpm(array $arguments): bool
    {
        $process = new Process(['npm', ...$arguments], base_path());
        $process->setTimeout(300);
        $process->run(function (string $type, string $output): void {
            $this->output->write($output);
        });

        if ($process->isSuccessful()) {
            return true;
        }

        $this->components->error('npm '.implode(' ', $arguments).' non è riuscito.');

        return false;
    }
}
