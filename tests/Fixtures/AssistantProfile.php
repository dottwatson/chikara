<?php

namespace Chikara\Tests\Fixtures;

use Chikara\Ai\Contracts\Profile;
use Laravel\Ai\Providers\Tools\WebSearch;
use Laravel\Ai\Skills\Skill;

class AssistantProfile implements Profile
{
    public function instructions(): string
    {
        return 'Profile instructions.';
    }

    public function skills(): iterable
    {
        return [
            new Skill('house', 'Use when writing.', 'Be brief.'),
        ];
    }

    public function tools(): iterable
    {
        return [
            new WebSearch,
        ];
    }
}
