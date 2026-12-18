<?php

namespace Chikara\Ai;

use Chikara\Ai\Contracts\Profile;
use Chikara\Ai\Tools\GenerateFile;
use InvalidArgumentException;
use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasSkills;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\RemembersConversations as RemembersConversationsContract;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * Panel assistant. The system prompt, skills, and extra tools come from a Profile.
 *
 * forUser() starts a conversation for the signed-in user. continue() resumes one.
 * The caller checks that the conversation belongs to that user before continue().
 * The file tool is added here because it stores the file for the signed-in user.
 */
class Assistant implements Agent, HasSkills, HasTools, RemembersConversationsContract
{
    use Promptable;
    use RemembersConversations;

    private ?Profile $profile = null;

    public function __construct(private readonly ?object $user = null) {}

    /**
     * Read the system prompt from the active profile.
     */
    public function instructions(): Stringable|string
    {
        return $this->profile()->instructions();
    }

    /**
     * Read the text provider name from config.
     *
     * The name must exist in config/ai.php. DeepSeek reads DEEPSEEK_API_KEY.
     *
     * @return string Provider name, deepseek when the config value is empty.
     */
    public function provider(): string
    {
        $provider = config('chikara.ai.provider');

        if (! is_string($provider) || trim($provider) === '') {
            return 'deepseek';
        }

        return $provider;
    }

    /**
     * Read an optional text model from config.
     *
     * @return string|null The configured model, or null so the provider uses its default.
     */
    public function model(): ?string
    {
        $model = config('chikara.ai.model');

        if (! is_string($model) || trim($model) === '') {
            return null;
        }

        return $model;
    }

    /**
     * File tool for the signed-in user, then the tools declared by the profile.
     *
     * @return list<mixed>
     */
    public function tools(): iterable
    {
        $tools = [];

        if ($this->user !== null) {
            $tools[] = new GenerateFile($this->user);
        }

        foreach ($this->profile()->tools() as $tool) {
            $tools[] = $tool;
        }

        return $tools;
    }

    /**
     * Skills declared by the profile. laravel/ai exposes them through the LoadSkill tool.
     *
     * @return iterable<int, mixed>
     */
    public function skills(): iterable
    {
        return $this->profile()->skills();
    }

    /**
     * Resolve chikara.ai.profile, or the package default when that value is empty.
     */
    private function profile(): Profile
    {
        if ($this->profile instanceof Profile) {
            return $this->profile;
        }

        $class = config('chikara.ai.profile');

        if (! is_string($class) || trim($class) === '') {
            return $this->profile = new DefaultProfile;
        }

        if (! class_exists($class) || ! is_a($class, Profile::class, true)) {
            throw new InvalidArgumentException('chikara.ai.profile must be a class that implements '.Profile::class.'.');
        }

        $profile = app($class);

        if (! $profile instanceof Profile) {
            throw new InvalidArgumentException('chikara.ai.profile must be a class that implements '.Profile::class.'.');
        }

        return $this->profile = $profile;
    }
}
