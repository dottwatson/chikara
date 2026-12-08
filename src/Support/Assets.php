<?php

namespace Chikara\Support;

use Illuminate\Support\HtmlString;
use RuntimeException;

/**
 * Published front-end files, read from public/vendor/chikara/manifest.json.
 *
 * PANEL_STYLE, PANEL_SCRIPT, TABLE_STYLE, TABLE_SCRIPT, and BOOTSTRAP are the manifest entry
 * names. skin() builds the entry name of a skin stylesheet. flush() drops the cached manifest. A
 * missing or invalid manifest throws and tells the caller to publish the chikara-assets tag.
 */
class Assets
{
    public const PANEL_STYLE = 'resources/css/chikara.css';

    public const PANEL_SCRIPT = 'resources/js/chikara.js';

    public const TABLE_STYLE = 'resources/css/datatables.css';

    public const TABLE_SCRIPT = 'resources/js/datatables.js';

    public const BOOTSTRAP = 'resources/css/bootstrap.css';

    /**
     * @var array<string, mixed>|null
     */
    private static ?array $manifest = null;

    /**
     * Drop the cached manifest so the next read loads the file again.
     */
    public static function flush(): void
    {
        self::$manifest = null;
    }

    /**
     * Build the manifest entry of one skin stylesheet.
     *
     * @param  string  $name  Skin name, used as the file name.
     * @return string resources/css/skins/{name}.css.
     */
    public static function skin(string $name): string
    {
        return 'resources/css/skins/'.$name.'.css';
    }

    /**
     * Return the public URL of one manifest entry.
     *
     * @param  string  $entry  Manifest key.
     * @return string The asset URL of the entry file. Throws when the entry is missing.
     */
    public static function url(string $entry): string
    {
        return self::publicUrl(self::entry($entry)['file']);
    }

    /**
     * List the stylesheet URLs of one entry.
     *
     * The entry file is included when it is CSS. CSS files the entry emitted are included too.
     *
     * @param  string  $entry  Manifest key.
     * @return list<string> Public stylesheet URLs. Empty when the entry has no CSS.
     */
    public static function styles(string $entry): array
    {
        $item = self::entry($entry);
        $files = [];
        $file = $item['file'] ?? null;

        if (is_string($file) && str_ends_with($file, '.css')) {
            $files[] = $file;
        }

        $css = $item['css'] ?? [];

        if (is_string($css)) {
            $css = [$css];
        }

        if (is_array($css)) {
            foreach ($css as $extra) {
                if (is_string($extra) && $extra !== '') {
                    $files[] = $extra;
                }
            }
        }

        return array_map(self::publicUrl(...), $files);
    }

    /**
     * Return the public URL of an entry when its file is JavaScript.
     *
     * @param  string  $entry  Manifest key.
     * @return string|null The script URL, or null when the entry file is not a .js file.
     */
    public static function script(string $entry): ?string
    {
        $file = self::entry($entry)['file'] ?? null;

        if (! is_string($file) || ! str_ends_with($file, '.js')) {
            return null;
        }

        return self::publicUrl($file);
    }

    /**
     * Render link and module-script tags for these entries.
     *
     * @param  list<string>  $entries  Manifest keys, in the order the tags are printed.
     * @return HtmlString The tags. A script tag receives a nonce attribute when the csp-nonce binding is a non-empty string. The HTML is not escaped again by Blade.
     */
    public static function render(array $entries): HtmlString
    {
        $nonce = self::cspNonce();
        $html = '';

        foreach ($entries as $entry) {
            foreach (self::styles($entry) as $href) {
                $html .= '<link rel="stylesheet" href="'.e($href).'">';
            }

            $script = self::script($entry);

            if ($script === null) {
                continue;
            }

            $attribute = $nonce === null ? '' : ' nonce="'.e($nonce).'"';
            $html .= '<script type="module" src="'.e($script).'"'.$attribute.'></script>';
        }

        return new HtmlString($html);
    }

    /**
     * Read one manifest record.
     *
     * @param  string  $entry  Manifest key.
     * @return array<string, mixed> The record, which includes a non-empty file. Throws when the entry is missing or has no file.
     */
    private static function entry(string $entry): array
    {
        $item = self::manifest()[$entry] ?? null;
        $file = is_array($item) ? ($item['file'] ?? null) : null;

        if (! is_array($item) || ! is_string($file) || $file === '') {
            throw new RuntimeException(self::missingEntry($entry));
        }

        return $item;
    }

    /**
     * Load and cache the published manifest.
     *
     * @return array<string, mixed> The decoded manifest. Throws when the file is missing or is not a JSON object or array.
     */
    private static function manifest(): array
    {
        if (self::$manifest !== null) {
            return self::$manifest;
        }

        $path = public_path('vendor/chikara/manifest.json');

        if (! is_file($path)) {
            throw new RuntimeException(
                'Gli asset di Chikara non sono pubblicati. Manca public/vendor/chikara/manifest.json. Esegui php artisan vendor:publish --tag=chikara-assets.',
            );
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (! is_array($decoded)) {
            throw new RuntimeException(
                'Il manifest degli asset di Chikara non è un JSON valido (public/vendor/chikara/manifest.json). Esegui php artisan vendor:publish --tag=chikara-assets.',
            );
        }

        self::$manifest = $decoded;

        return self::$manifest;
    }

    /**
     * Turn a manifest file path into a public asset URL.
     *
     * @param  string  $file  Path stored in the manifest, relative to public/vendor/chikara.
     * @return string The asset URL.
     */
    private static function publicUrl(string $file): string
    {
        return asset('vendor/chikara/'.ltrim($file, '/'));
    }

    /**
     * Build the exception message for an entry the manifest does not contain.
     *
     * @param  string  $entry  Manifest key that was requested.
     * @return string The message, including the publish command.
     */
    private static function missingEntry(string $entry): string
    {
        return 'Il manifest pubblicato non contiene l\'entry ['.$entry.']. Esegui php artisan vendor:publish --tag=chikara-assets.';
    }

    /**
     * Read the CSP nonce when the container has one.
     *
     * @return string|null The nonce, or null when csp-nonce is not bound or is empty.
     */
    private static function cspNonce(): ?string
    {
        if (! app()->bound('csp-nonce')) {
            return null;
        }

        $nonce = app('csp-nonce');

        if (! is_string($nonce) || $nonce === '') {
            return null;
        }

        return $nonce;
    }
}
