<?php

namespace Chikara\Docs;

use FilesystemIterator;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Reads the package manual and answers document, caption, topic, and search requests.
 *
 * package() points the root at the package user-manual directory. documents() lists each Markdown file
 * with its title. document() returns the caption tree of one file. topics() returns a topic for each
 * level-1 or level-2 heading, except a level-1 heading with no text of its own. search() ranks
 * heading sections that contain every query word of at least two letters. Markdown files under the
 * review directory are skipped, and index.md is ordered first.
 */
final class Manual
{
    /**
     * Store the documentation root directory.
     *
     * @param  string  $root  Directory walked for Markdown files. It does not need to exist; a missing directory makes files() return an empty list.
     * @return void
     */
    public function __construct(private string $root) {}

    /**
     * Point a manual at the package user-manual directory.
     *
     * The directory is user-manual beside the package root, two levels above this class file.
     *
     * @return self A manual rooted at that user-manual directory.
     */
    public static function package(): self
    {
        return new self(dirname(__DIR__, 2).'/user-manual');
    }

    /**
     * Collect the topics of every manual file.
     *
     * Unreadable files are skipped. Headings deeper than level 2 are not topics. A level-1 heading
     * with no text of its own before the next heading is skipped.
     *
     * @return list<Topic> Topics in file order. index.md comes first, and each file keeps its heading order.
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
     * List every manual file with the title shown in the index.
     *
     * Unreadable files are skipped. The title is the first level-1 heading, or the file name without
     * the extension when the file has no level-1 heading.
     *
     * @return list<array{path: string, title: string}> Files in the same order as files(). index.md comes first.
     */
    public function documents(): array
    {
        $documents = [];

        foreach ($this->files() as $path) {
            $markdown = file_get_contents($path);

            if ($markdown === false) {
                continue;
            }

            $relative = $this->relative($path);
            $documents[] = [
                'path' => $relative,
                'title' => $this->captionIn($relative, $markdown)->title,
            ];
        }

        return $documents;
    }

    /**
     * Load the caption tree of one manual file.
     *
     * The path is relative to the manual root. A missing file, an unreadable file, a path outside the
     * listed Markdown files, or a path that contains `..` returns null.
     *
     * @param  string  $path  Relative manual path, with forward slashes.
     * @return Caption|null The document caption, or null when the file cannot be opened.
     */
    public function document(string $path): ?Caption
    {
        $path = str_replace('\\', '/', $path);

        if ($path === '' || str_contains($path, '..')) {
            return null;
        }

        $absolute = null;

        foreach ($this->files() as $file) {
            if ($this->relative($file) === $path) {
                $absolute = $file;
                break;
            }
        }

        if ($absolute === null) {
            return null;
        }

        $markdown = file_get_contents($absolute);

        if ($markdown === false) {
            return null;
        }

        return $this->captionIn($path, $markdown);
    }

    /**
     * Split a query into unique lowercase words of at least two characters.
     *
     * The query is trimmed and lowercased, then split on unicode whitespace. The first occurrence of
     * each surviving word is kept. A split failure yields an empty list.
     *
     * @param  string  $query  Raw search text.
     * @return list<string> Terms in first-seen order.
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
     * Find the manual sections that contain every search term.
     *
     * An empty term list returns no snippets and does not read files. Each readable file contributes
     * hits. Hits are ordered by score descending, then by path, line, and title ascending. Only the
     * first $limit hits become snippets. The snippet carries the title, path, excerpt, and body, not
     * the score.
     *
     * @param  string  $query  Text passed to terms().
     * @param  int  $limit  Maximum number of snippets. Defaults to 8.
     * @return list<Snippet> The highest ranked snippets, at most $limit of them.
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
     * List the Markdown files under the root, with index.md first.
     *
     * A root that is not a directory returns an empty list. The walk is recursive and skips dot
     * entries. Only files whose extension is md, compared case-insensitively, are kept. A relative
     * path that starts with review/ is skipped. The remaining paths are sorted so index.md is first
     * and the other relative paths are ascending.
     *
     * @return list<string> Absolute Markdown paths.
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
            if (! $file->isFile() || strtolower($file->getExtension()) !== 'md') {
                continue;
            }

            if (str_starts_with($this->relative($file->getPathname()), 'review/')) {
                continue;
            }

            $paths[] = $file->getPathname();
        }

        usort($paths, function (string $left, string $right): int {
            return [$this->relative($left) !== 'index.md', $this->relative($left)]
                <=> [$this->relative($right) !== 'index.md', $this->relative($right)];
        });

        return $paths;
    }

    /**
     * Return a path relative to the documentation root, with forward slashes.
     *
     * @param  string  $path  Absolute or already relative path.
     * @return string The path with the root prefix removed when it starts with that prefix. Backslashes are replaced by forward slashes either way.
     */
    private function relative(string $path): string
    {
        $root = rtrim($this->root, '/').'/';
        $relative = str_starts_with($path, $root) ? substr($path, strlen($root)) : $path;

        return str_replace('\\', '/', $relative);
    }

    /**
     * Build the caption tree of one Markdown document.
     *
     * Headings nest by level. A skipped level still nests under the nearest shallower heading. When
     * the file has exactly one top-level heading, that heading is the document caption and its body
     * is the whole file. Otherwise a synthetic caption titled from the file name holds the top-level
     * headings. A file with no headings is a synthetic caption whose body is the whole file.
     *
     * @param  string  $path  Relative manual path stored on each caption.
     * @param  string  $markdown  Full Markdown contents of that file.
     * @return Caption The document caption.
     */
    private function captionIn(string $path, string $markdown): Caption
    {
        $lines = $this->lines($markdown);
        $headings = $this->headings($lines);
        $children = $this->captionsFrom($path, $lines, $headings, 0, 0);
        $body = rtrim($markdown);

        if (count($children) === 1) {
            $root = $children[0];

            return new Caption($root->title, $path, $root->level, $body, $root->children);
        }

        return new Caption(
            $this->fileTitle($path),
            $path,
            0,
            $body,
            $children,
        );
    }

    /**
     * Collect the captions that start at a heading index and sit under a parent level.
     *
     * Each caption includes the headings nested under it. The walk stops at a heading whose level is
     * less than or equal to the parent level.
     *
     * @param  string  $path  Relative manual path stored on each caption.
     * @param  list<string>  $lines  Document lines.
     * @param  list<array{level: int, title: string, line: int}>  $headings  Headings in the document.
     * @param  int  $start  Index in $headings of the first heading that may belong to this parent.
     * @param  int  $parentLevel  Level of the parent caption. Zero collects the top-level headings.
     * @return list<Caption> Direct child captions, in document order.
     */
    private function captionsFrom(string $path, array $lines, array $headings, int $start, int $parentLevel): array
    {
        $captions = [];
        $total = count($headings);
        $index = $start;

        while ($index < $total && $headings[$index]['level'] > $parentLevel) {
            $heading = $headings[$index];
            $end = $this->nextHeading($headings, $index, $heading['level']);
            $captions[] = new Caption(
                $heading['title'],
                $path,
                $heading['level'],
                $this->slice($lines, $heading['line'], $end),
                $this->captionsFrom($path, $lines, $headings, $index + 1, $heading['level']),
            );

            $index++;

            while ($index < $total && $headings[$index]['level'] > $heading['level']) {
                $index++;
            }
        }

        return $captions;
    }

    /**
     * Title a file from its name when it has no single top-level heading.
     *
     * @param  string  $path  Relative manual path.
     * @return string The file name without the Markdown extension.
     */
    private function fileTitle(string $path): string
    {
        $name = basename($path);

        return str_ends_with(strtolower($name), '.md') ? substr($name, 0, -3) : $name;
    }

    /**
     * Build the level-1 and level-2 topics in one Markdown document.
     *
     * A level-1 body stops at the next heading of any level. A level-2 body stops at the next level-1
     * or level-2 heading, so it includes deeper headings. A level-1 heading whose own lines before the
     * next heading are empty is omitted. Deeper headings do not become topics.
     *
     * @param  string  $path  Relative manual path stored on each topic.
     * @param  string  $markdown  Full Markdown contents of that file.
     * @return list<Topic> Topics in heading order.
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
     * Find the heading sections in one file that contain every term.
     *
     * The first pass keeps a heading when its title plus the lines before the next heading contain
     * every term. For those hits, a level-1 body stops at the next heading, and any other body stops
     * at the next heading of the same or higher level. When this pass finds anything, it is the whole
     * result. Otherwise a heading matches when its full body, through the next heading of the same or
     * higher level, contains every term. A fallback hit that is an ancestor of another fallback hit is
     * removed, so the deeper heading is kept.
     *
     * @param  string  $path  Relative manual path stored on each hit.
     * @param  string  $markdown  Full Markdown contents of that file.
     * @param  list<string>  $terms  Lowercase terms that must all occur.
     * @return list<array{title: string, path: string, excerpt: string, body: string, score: int, line: int}> Matching sections. Empty when neither pass matches.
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
     * Score one heading and build its search hit.
     *
     * Each term adds its number of occurrences in the lowercased prose. A term that also occurs in the
     * lowercased title adds its title occurrences plus 5. The excerpt is taken from the prose when the
     * prose is not empty, and otherwise from the title.
     *
     * @param  string  $path  Relative manual path.
     * @param  array{level: int, title: string, line: int}  $heading  Heading that matched. Level is not copied into the hit.
     * @param  list<string>  $terms  Lowercase terms counted in the prose and title.
     * @param  string  $prose  Text scored and excerpted. Own matches pass the heading's own prose, and fallback matches pass the body without its heading line.
     * @param  string  $body  Section text stored on the hit, including the heading line.
     * @return array{title: string, path: string, excerpt: string, body: string, score: int, line: int} The hit. Line is the heading's zero-based line number.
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
     * Split Markdown into lines without keeping the line breaks.
     *
     * @param  string  $markdown  Full document or section.
     * @return list<string> Lines split on unicode newlines. A split failure returns an empty list.
     */
    private function lines(string $markdown): array
    {
        return preg_split("/\R/u", $markdown) ?: [];
    }

    /**
     * Collect ATX headings that are outside fenced code.
     *
     * A line of zero to three spaces followed by a fence of backticks or tildes toggles the fence and
     * is not a heading. Inside a fence, heading-shaped lines are ignored. Outside, a heading is zero
     * to three spaces, one to six hashes, whitespace, and a title. The title is trimmed and trailing
     * hash marks are removed.
     *
     * @param  list<string>  $lines  Markdown lines from lines().
     * @return list<array{level: int, title: string, line: int}> Headings in document order. Line is the zero-based index in $lines.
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
     * Find the next heading at the given level or higher.
     *
     * A smaller level number is a higher heading. Level 6 therefore stops at the next heading of any
     * level.
     *
     * @param  list<array{level: int, title: string, line: int}>  $headings  Headings in the document.
     * @param  int  $index  Index in $headings of the heading being left.
     * @param  int  $level  Deepest level that ends the section. The search looks for a following heading whose level is less than or equal to this number.
     * @return int Zero-based line of that heading, or PHP_INT_MAX when none exists.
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
     * Join a line range into the text of a section.
     *
     * The range is clamped to the lines. The start line is included and the end line is not. The
     * joined text is right-trimmed.
     *
     * @param  list<string>  $lines  Document lines.
     * @param  int  $start  First line to include.
     * @param  int  $end  Line at which to stop, or a value past the end such as PHP_INT_MAX.
     * @return string The section text, without trailing whitespace. An end at or before the start returns an empty string.
     */
    private function slice(array $lines, int $start, int $end): string
    {
        $length = max(0, min($end, count($lines)) - $start);

        return rtrim(implode("\n", array_slice($lines, $start, $length)));
    }

    /**
     * Drop the first line of a section body.
     *
     * The first line is the heading. The remaining lines are joined and trimmed, so the result is the
     * text under that heading.
     *
     * @param  string  $body  Section text that begins with its heading line.
     * @return string The body without the heading line.
     */
    private function prose(string $body): string
    {
        $lines = $this->lines($body);
        array_shift($lines);

        return trim(implode("\n", $lines));
    }

    /**
     * Report whether one heading contains another later heading.
     *
     * The ancestor index must be less than the child index. Every heading strictly between them must
     * be deeper than the ancestor, and the child itself must be deeper than the ancestor.
     *
     * @param  list<array{level: int, title: string, line: int}>  $headings  Headings in the document.
     * @param  int  $ancestor  Index of the possible parent heading.
     * @param  int  $child  Index of the possible descendant heading.
     * @return bool True when the ancestor heading contains the child heading.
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
     * Report whether every term occurs in a haystack.
     *
     * The comparison is case-sensitive. Callers lowercase the haystack and pass the already lowercase
     * terms.
     *
     * @param  string  $haystack  Text to search.
     * @param  list<string>  $terms  Terms that must each occur at least once. An empty list returns true.
     * @return bool True when no term is missing.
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

    /**
     * Remove fenced code blocks from prose before an excerpt is chosen.
     *
     * A line of zero to three spaces followed by a fence of backticks or tildes toggles the fence and
     * is dropped. Lines inside the fence are dropped. The remaining lines are joined and trimmed.
     *
     * @param  string  $prose  Section prose, which may still contain fences.
     * @return string Prose with fenced blocks removed.
     */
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
     * Build a short excerpt around the earliest search term.
     *
     * When any term occurs in the prose after fenced blocks are removed, that visible prose is used.
     * Otherwise the original prose is used, fences included. Whitespace is collapsed to single spaces.
     * The window starts 50 characters before the earliest term and is at most 160 characters. A window
     * that does not start at the beginning drops its first partial word and gains a leading ellipsis.
     * A window that does not reach the end drops its last partial word and gains a trailing ellipsis.
     *
     * @param  string  $prose  Text to excerpt.
     * @param  list<string>  $terms  Lowercase terms. The earliest match in the flattened text sets the window.
     * @return string The clipped excerpt.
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
