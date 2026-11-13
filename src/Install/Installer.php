<?php

namespace Chikara\Install;

class Installer
{
    public const CSS = 'vendor/dottwatson/chikara/resources/css/chikara.css';

    public const JS = 'vendor/dottwatson/chikara/resources/js/chikara.js';

    public function routesStub(): string
    {
        $stub = dirname(__DIR__, 2).'/stubs/routes/chikara.php';

        return (string) file_get_contents($stub);
    }

    public function configSource(): string
    {
        return dirname(__DIR__, 2).'/config/chikara.php';
    }

    public function workspacePath(string $basePath): string
    {
        if (is_file($basePath.'/packages/chikara/package.json')) {
            return 'packages/chikara';
        }

        return 'vendor/dottwatson/chikara';
    }

    public function patchBootstrap(string $contents): string
    {
        if (! str_contains($contents, 'routes/chikara.php')) {
            $patched = preg_replace(
                "/health: '\\/up',\r?\n/",
                "health: '/up',\n        then: function (): void {\n            require base_path('routes/chikara.php');\n        },\n",
                $contents,
                1,
                $count,
            );

            if ($count === 1) {
                $contents = $patched;
            }
        }

        if (! str_contains($contents, 'shouldRenderJsonWhen')) {
            $patched = preg_replace(
                '/->withExceptions\(function \(Exceptions \$exceptions\): void \{\r?\n/',
                "->withExceptions(function (Exceptions \$exceptions): void {\n        \$exceptions->shouldRenderJsonWhen(\n            fn (Request \$request) => \$request->is('api/*') || \$request->expectsJson() || \$request->ajax(),\n        );\n",
                $contents,
                1,
                $count,
            );

            if ($count === 1) {
                $contents = $patched;
            }
        }

        if (str_contains($contents, 'Request $request') && ! str_contains($contents, 'use Illuminate\Http\Request;')) {
            $contents = $this->addRequestImport($contents);
        }

        return $contents;
    }

    public function patchPackageJson(string $json, string $workspace): string
    {
        $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $workspaces = $data['workspaces'] ?? [];

        if (in_array($workspace, $workspaces, true)) {
            return $json;
        }

        $data['workspaces'][] = $workspace;

        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
    }

    public function patchViteConfig(string $contents): string
    {
        if (! str_contains($contents, 'preserveSymlinks')) {
            $patched = preg_replace(
                '/export default defineConfig\(\{\r?\n/',
                "export default defineConfig({\n    resolve: {\n        preserveSymlinks: true,\n    },\n",
                $contents,
                1,
                $count,
            );

            if ($count === 1) {
                $contents = $patched;
            }
        }

        if (str_contains($contents, self::JS)) {
            return $contents;
        }

        foreach (["'resources/js/app.js'", '"resources/js/app.js"'] as $needle) {
            if (! str_contains($contents, $needle)) {
                continue;
            }

            $quote = $needle[0];

            return str_replace(
                $needle,
                $needle.",\n                {$quote}".self::CSS."{$quote},\n                {$quote}".self::JS.$quote,
                $contents,
            );
        }

        return $contents;
    }

    private function addRequestImport(string $contents): string
    {
        if (preg_match('/^use [^;]+;$/m', $contents)) {
            return preg_replace(
                '/^(use [^;]+;\n)(?!use )/m',
                "$1use Illuminate\\Http\\Request;\n",
                $contents,
                1,
            ) ?? $contents;
        }

        return preg_replace(
            '/<\?php\r?\n/',
            "<?php\n\nuse Illuminate\\Http\\Request;\n",
            $contents,
            1,
        ) ?? $contents;
    }
}
