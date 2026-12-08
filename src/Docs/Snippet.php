<?php

namespace Chikara\Docs;

/**
 * One search hit from the manual.
 *
 * $title and $path identify the topic. $excerpt is the short match shown in the result list. $body
 * is the full topic text.
 */
final readonly class Snippet
{
    /**
     * Hold one manual search hit.
     *
     * @param  string  $title  Heading of the matching topic.
     * @param  string  $path  Path of the topic file, relative to the manual.
     * @param  string  $excerpt  Short passage around the match.
     * @param  string  $body  Full text of the matching topic.
     * @return void
     */
    public function __construct(
        public string $title,
        public string $path,
        public string $excerpt,
        public string $body,
    ) {}
}
