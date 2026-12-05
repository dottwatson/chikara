<?php

namespace Chikara\Console;

use FilesystemIterator;
use Illuminate\Console\Command;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class PublishCommand extends Command
{
    /**
     * Percorsi, relativi a resources/views del pacchetto, per ogni tipo del contesto view.
     *
     * @var array<string, list<string>>
     */
    private const VIEW_TYPES = [
        'auth' => ['auth'],
        'components' => ['components'],
        'entity' => ['entity'],
        'errors' => ['errors'],
        'form' => ['form'],
        'layouts' => ['layouts'],
        'pages' => ['account.blade.php', 'dashboard.blade.php'],
        'tables' => ['tables'],
    ];

    protected $signature = 'chikara:publish
        {context : Contesto da pubblicare}
        {targets : all, oppure tipi separati da virgola}
        {--force : Sovrascrive i file già presenti}';

    protected $description = 'Pubblica i file di un contesto di Chikara nell\'applicazione';

    public function handle(): int
    {
        $context = (string) $this->argument('context');

        if ($context !== 'view') {
            $this->components->error('Contesto sconosciuto: '.$context.'. Adesso è disponibile solo view.');

            return self::FAILURE;
        }

        $types = $this->types((string) $this->argument('targets'));

        if ($types === null) {
            return self::FAILURE;
        }

        $files = $this->files($types);
        $existing = [];

        foreach ($files as $destination) {
            if (is_file($destination)) {
                $existing[] = $destination;
            }
        }

        $force = (bool) $this->option('force');

        if ($existing !== [] && ! $force) {
            foreach ($existing as $path) {
                $this->components->twoColumnDetail('Già presente', $this->relative($path));
            }

            $this->components->info('I file già presenti restano. --force sovrascrive il lavoro fatto.');
        }

        if ($existing !== [] && $force) {
            $this->components->warn('--force sovrascrive i file già pubblicati.');

            foreach ($existing as $path) {
                $this->components->twoColumnDetail('Sovrascrivo', $this->relative($path));
            }

            if (! $this->confirm('Continuo e sovrascrivo questi file?', false)) {
                return self::FAILURE;
            }
        }

        foreach ($files as $source => $destination) {
            if (is_file($destination) && ! $force) {
                continue;
            }

            $directory = dirname($destination);

            if (! is_dir($directory)) {
                mkdir($directory, 0755, true);
            }

            copy($source, $destination);
            $this->components->twoColumnDetail($force && in_array($destination, $existing, true) ? 'Sovrascritto' : 'File', $this->relative($destination));
        }

        return self::SUCCESS;
    }

    /**
     * @return list<string>|null
     */
    private function types(string $targets): ?array
    {
        $known = array_keys(self::VIEW_TYPES);

        if ($targets === 'all') {
            return $known;
        }

        $selected = array_values(array_filter(
            array_map(trim(...), explode(',', $targets)),
            fn (string $type): bool => $type !== '',
        ));

        if ($selected === []) {
            $this->components->error('Indica all, oppure almeno un tipo.');

            return null;
        }

        if (in_array('all', $selected, true)) {
            $this->components->error('all si usa da solo, non insieme ad altri tipi.');

            return null;
        }

        $unknown = array_values(array_diff($selected, $known));

        if ($unknown !== []) {
            $this->components->error('Tipi sconosciuti: '.implode(', ', $unknown).'. Disponibili: '.implode(', ', $known).'.');

            return null;
        }

        return array_values(array_unique($selected));
    }

    /**
     * @param  list<string>  $types
     * @return array<string, string>
     */
    private function files(array $types): array
    {
        $views = dirname(__DIR__, 2).'/resources/views';
        $files = [];

        foreach ($types as $type) {
            foreach (self::VIEW_TYPES[$type] as $relative) {
                $source = $views.'/'.$relative;

                if (is_dir($source)) {
                    foreach ($this->filesUnder($source) as $file) {
                        $suffix = ltrim(substr($file, strlen($views)), '/');
                        $files[$file] = resource_path('views/vendor/chikara/'.$suffix);
                    }

                    continue;
                }

                $files[$source] = resource_path('views/vendor/chikara/'.$relative);
            }
        }

        ksort($files);

        return $files;
    }

    /**
     * @return list<string>
     */
    private function filesUnder(string $directory): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    private function relative(string $path): string
    {
        return ltrim(str_replace(base_path(), '', $path), '/');
    }
}
