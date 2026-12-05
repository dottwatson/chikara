<?php

namespace Chikara\Docs;

use FilesystemIterator;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class Manual
{
    public function __construct(private string $root) {}

    public static function package(): self
    {
        return new self(dirname(__DIR__, 2).'/docs');
    }

    /**
     * @return list<Topic>
     */
    public function topics(): array
    {
        $topics = [];

        foreach ($this->files() as $path) {
            $markdown = file_get_contents($path);

            if ($markdown === false) {
                continue;
            }

            array_push($topics, ...$this->topicsIn($this->relative($path), $markdown));
        }

        return $topics;
    }

    /**
     * Parole della query, in minuscolo, lunghe almeno due lettere.
     *
     * @return list<string>
     */
    public function terms(string $query): array
    {
        $parts = preg_split('/\s+/u', Str::lower(trim($query))) ?: [];

        return array_values(array_unique(array_filter(
            $parts,
            fn (string $term): bool => Str::length($term) >= 2,
        )));
    }

    /**
     * @return list<Snippet>
     */
    public function search(string $query, int $limit = 8): array
    {
        $terms = $this->terms($query);

        if ($terms === []) {
            return [];
        }

        $hits = [];

        foreach ($this->files() as $path) {
            $markdown = file_get_contents($path);

            if ($markdown === false) {
                continue;
            }

            array_push($hits, ...$this->hitsIn($this->relative($path), $markdown, $terms));
        }

        usort($hits, function (array $left, array $right): int {
            return [$right['score'], $left['path'], $left['line'], $left['title']]
                <=> [$left['score'], $right['path'], $right['line'], $right['title']];
        });

        $snippets = [];

        foreach (array_slice($hits, 0, $limit) as $hit) {
            $snippets[] = new Snippet($hit['title'], $hit['path'], $hit['excerpt'], $hit['body']);
        }

        return $snippets;
    }

    /**
     * @return list<string>
     */
    private function files(): array
    {
        if (! is_dir($this->root)) {
            return [];
        }

        $paths = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && strtolower($file->getExtension()) === 'md') {
                $paths[] = $file->getPathname();
            }
        }

        usort($paths, function (string $left, string $right): int {
            return [$this->relative($left) !== 'manuale.md', $this->relative($left)]
                <=> [$this->relative($right) !== 'manuale.md', $this->relative($right)];
        });

        return $paths;
    }

    private function relative(string $path): string
    {
        $root = rtrim($this->root, '/').'/';
        $relative = str_starts_with($path, $root) ? substr($path, strlen($root)) : $path;

        return str_replace('\\', '/', $relative);
    }

    /**
     * @return list<Topic>
     */
    private function topicsIn(string $path, string $markdown): array
    {
        $lines = $this->lines($markdown);
        $headings = $this->headings($lines);
        $topics = [];

        foreach ($headings as $index => $heading) {
            if ($heading['level'] > 2) {
                continue;
            }

            $next = $this->nextHeading($headings, $index, $heading['level'] === 1 ? 6 : $heading['level']);
            $ownEnd = $headings[$index + 1]['line'] ?? count($lines);

            if ($heading['level'] === 1 && trim(implode("\n", array_slice($lines, $heading['line'] + 1, $ownEnd - $heading['line'] - 1))) === '') {
                continue;
            }

            $topics[] = new Topic(
                $heading['title'],
                $path,
                $this->slice($lines, $heading['line'], $next),
            );
        }

        return $topics;
    }

    /**
     * @param  list<string>  $terms
     * @return list<array{title: string, path: string, excerpt: string, body: string, score: int, line: int}>
     */
    private function hitsIn(string $path, string $markdown, array $terms): array
    {
        $lines = $this->lines($markdown);
        $headings = $this->headings($lines);
        $own = [];

        foreach ($headings as $index => $heading) {
            $ownEnd = $headings[$index + 1]['line'] ?? count($lines);
            $prose = trim(implode("\n", array_slice($lines, $heading['line'] + 1, $ownEnd - $heading['line'] - 1)));
            $haystack = Str::lower($heading['title']."\n".$prose);

            if (! $this->containsAll($haystack, $terms)) {
                continue;
            }

            $end = $this->nextHeading($headings, $index, $heading['level'] === 1 ? 6 : $heading['level']);
            $own[] = $this->hit($path, $heading, $terms, $prose, $this->slice($lines, $heading['line'], $end));
        }

        if ($own !== []) {
            return $own;
        }

        $fallback = [];

        foreach ($headings as $index => $heading) {
            $end = $this->nextHeading($headings, $index, $heading['level']);
            $body = $this->slice($lines, $heading['line'], $end);

            if (! $this->containsAll(Str::lower($body), $terms)) {
                continue;
            }

            $fallback[$index] = $this->hit($path, $heading, $terms, $this->prose($body), $body);
        }

        foreach (array_keys($fallback) as $index) {
            foreach (array_keys($fallback) as $other) {
                if ($this->ancestor($headings, $index, $other)) {
                    unset($fallback[$index]);
                    break;
                }
            }
        }

        return array_values($fallback);
    }

    /**
     * @param  array{level: int, title: string, line: int}  $heading
     * @param  list<string>  $terms
     * @return array{title: string, path: string, excerpt: string, body: string, score: int, line: int}
     */
    private function hit(string $path, array $heading, array $terms, string $prose, string $body): array
    {
        $title = Str::lower($heading['title']);
        $score = 0;

        foreach ($terms as $term) {
            $score += substr_count(Str::lower($prose), $term);

            if (str_contains($title, $term)) {
                $score += substr_count($title, $term) + 5;
            }
        }

        return [
            'title' => $heading['title'],
            'path' => $path,
            'excerpt' => $this->excerpt($prose !== '' ? $prose : $heading['title'], $terms),
            'body' => $body,
            'score' => $score,
            'line' => $heading['line'],
        ];
    }

    /**
     * @return list<string>
     */
    private function lines(string $markdown): array
    {
        return preg_split("/\R/u", $markdown) ?: [];
    }

    /**
     * @param  list<string>  $lines
     * @return list<array{level: int, title: string, line: int}>
     */
    private function headings(array $lines): array
    {
        $headings = [];
        $inFence = false;

        foreach ($lines as $number => $line) {
            if (preg_match('/^ {0,3}(```|~~~)/', $line) === 1) {
                $inFence = ! $inFence;
            }

            if ($inFence || preg_match('/^ {0,3}(#{1,6})[ \t]+(.+)$/', $line, $matches) !== 1) {
                continue;
            }

            $headings[] = [
                'level' => strlen($matches[1]),
                'title' => trim(rtrim(rtrim($matches[2]), '#')),
                'line' => $number,
            ];
        }

        return $headings;
    }

    /**
     * @param  list<array{level: int, title: string, line: int}>  $headings
     */
    private function nextHeading(array $headings, int $index, int $level): int
    {
        $total = count($headings);

        for ($next = $index + 1; $next < $total; $next++) {
            if ($headings[$next]['level'] <= $level) {
                return $headings[$next]['line'];
            }
        }

        return PHP_INT_MAX;
    }

    /**
     * @param  list<string>  $lines
     */
    private function slice(array $lines, int $start, int $end): string
    {
        $length = max(0, min($end, count($lines)) - $start);

        return rtrim(implode("\n", array_slice($lines, $start, $length)));
    }

    private function prose(string $body): string
    {
        $lines = $this->lines($body);
        array_shift($lines);

        return trim(implode("\n", $lines));
    }

    /**
     * @param  list<array{level: int, title: string, line: int}>  $headings
     */
    private function ancestor(array $headings, int $ancestor, int $child): bool
    {
        if ($child <= $ancestor) {
            return false;
        }

        $level = $headings[$ancestor]['level'];

        for ($index = $ancestor + 1; $index < $child; $index++) {
            if ($headings[$index]['level'] <= $level) {
                return false;
            }
        }

        return $headings[$child]['level'] > $level;
    }

    /**
     * @param  list<string>  $terms
     */
    private function containsAll(string $haystack, array $terms): bool
    {
        foreach ($terms as $term) {
            if (! str_contains($haystack, $term)) {
                return false;
            }
        }

        return true;
    }

    private function visibleProse(string $prose): string
    {
        $visible = [];
        $inFence = false;

        foreach ($this->lines($prose) as $line) {
            if (preg_match('/^ {0,3}(```|~~~)/', $line) === 1) {
                $inFence = ! $inFence;

                continue;
            }

            if (! $inFence) {
                $visible[] = $line;
            }
        }

        return trim(implode("\n", $visible));
    }

    /**
     * @param  list<string>  $terms
     */
    private function excerpt(string $prose, array $terms): string
    {
        $visible = $this->visibleProse($prose);
        $lowerVisible = Str::lower($visible);

        foreach ($terms as $term) {
            if ($visible !== '' && str_contains($lowerVisible, $term)) {
                $prose = $visible;
                break;
            }
        }

        $flat = trim(preg_replace('/\s+/u', ' ', $prose) ?? '');
        $lower = Str::lower($flat);
        $focus = Str::length($lower);

        foreach ($terms as $term) {
            $position = Str::position($lower, $term);

            if ($position !== false) {
                $focus = min($focus, $position);
            }
        }

        $start = max(0, $focus - 50);
        $excerpt = Str::substr($flat, $start, 160);

        if ($start > 0) {
            $excerpt = (string) preg_replace('/^\S*\s+/u', '', $excerpt);
            $excerpt = '…'.$excerpt;
        }

        if ($start + 160 < Str::length($flat)) {
            $excerpt = (string) preg_replace('/\s+\S*$/u', '', $excerpt);
            $excerpt .= '…';
        }

        return $excerpt;
    }
}
