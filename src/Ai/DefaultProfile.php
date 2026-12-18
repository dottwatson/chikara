<?php

namespace Chikara\Ai;

use Chikara\Ai\Contracts\Profile;

/**
 * Profile used when chikara.ai.profile is empty.
 *
 * The system prompt is chikara.ai.instructions. There are no skills and no extra tools.
 */
class DefaultProfile implements Profile
{
    public function instructions(): string
    {
        $instructions = config('chikara.ai.instructions');

        if (! is_string($instructions) || trim($instructions) === '') {
            return 'You are a helpful assistant. Answer in the language used by the person you are talking with.';
        }

        return $instructions;
    }

    public function skills(): iterable
    {
        return [];
    }

    public function tools(): iterable
    {
        return [];
    }
}
