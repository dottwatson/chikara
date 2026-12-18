<?php

namespace Chikara\Ai\Contracts;

use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Providers\Tools\ProviderTool;

/**
 * System prompt, skills, and extra tools for the panel assistant.
 *
 * The application class that implements this is the place to edit those three.
 * The package still adds the file tool for the signed-in user.
 */
interface Profile
{
    /**
     * System prompt sent with every conversation.
     */
    public function instructions(): string;

    /**
     * Skill directories, Skill instances, or closures that return them.
     *
     * @return iterable<int, mixed>
     */
    public function skills(): iterable;

    /**
     * Tools besides the package file tool.
     *
     * @return iterable<int, Tool|ProviderTool>
     */
    public function tools(): iterable;
}
