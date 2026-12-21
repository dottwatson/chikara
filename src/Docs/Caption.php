<?php

namespace Chikara\Docs;

/**
 * One heading in a manual file, with the nested headings under it.
 *
 * $title is the heading, $path is the file path under the manual, $level is the Markdown heading
 * level, $body is the section including nested headings, and $children are the captions nested
 * directly under this one.
 */
final readonly class Caption
{
    /**
     * Hold one caption and the captions nested under it.
     *
     * @param  string  $title  Heading shown for the caption.
     * @param  string  $path  Path of the caption file, relative to the manual.
     * @param  int  $level  Markdown heading level. A synthetic file root uses 0.
     * @param  string  $body  Full text of the caption, including nested headings.
     * @param  list<Caption>  $children  Captions nested directly under this one, in document order.
     * @return void
     */
    public function __construct(
        public string $title,
        public string $path,
        public int $level,
        public string $body,
        public array $children,
    ) {}
}
