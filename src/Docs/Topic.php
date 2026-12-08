<?php

namespace Chikara\Docs;

/**
 * One manual topic loaded by Manual.
 *
 * $title is the heading, $path is the file path under the manual, and $body is the topic text.
 */
final readonly class Topic
{
    /**
     * Hold one manual topic.
     *
     * @param  string  $title  Heading shown for the topic.
     * @param  string  $path  Path of the topic file, relative to the manual.
     * @param  string  $body  Full text of the topic.
     * @return void
     */
    public function __construct(
        public string $title,
        public string $path,
        public string $body,
    ) {}
}
