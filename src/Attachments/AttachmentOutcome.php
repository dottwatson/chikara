<?php

namespace Chikara\Attachments;

/**
 * Result of EntityAttachment::process().
 *
 * The endpoint turns this into JSON. process() does not return a response. keep() means the file
 * already stored at the path process() received. A slot that transforms the file rewrites that path.
 */
final class AttachmentOutcome
{
    /**
     * @param  bool  $accepted  True when the file is kept.
     * @param  string  $message  Error text. Empty when the file is accepted.
     */
    private function __construct(
        public bool $accepted,
        public string $message,
    ) {}

    /**
     * Keep the file that is already stored at the path passed to process().
     */
    public static function keep(): self
    {
        return new self(true, '');
    }

    /**
     * Reject the file. Nothing is stored and the draft gains no entry.
     *
     * @param  string  $message  Text returned to the operator.
     */
    public static function reject(string $message): self
    {
        return new self(false, $message);
    }
}
