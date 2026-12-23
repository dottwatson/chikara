<?php

namespace Chikara\Tests;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class AgentSkillTest extends TestCase
{
    /**
     * @return list<string>
     */
    private function skillNames(): array
    {
        return ['chikara-development', 'chikara-package'];
    }

    /**
     * @return list<string>
     */
    private function discoveryRoots(): array
    {
        $root = dirname(__DIR__);

        return [
            $root.'/resources/boost/skills',
            $root.'/.agents/skills',
            $root.'/.claude/skills',
            $root.'/.cursor/skills',
            $root.'/.github/skills',
        ];
    }

    public function test_canonical_skills_match_the_agent_skills_directory_contract(): void
    {
        foreach ($this->skillNames() as $name) {
            $directory = dirname(__DIR__).'/resources/boost/skills/'.$name;
            $skill = $directory.'/SKILL.md';
            $manual = $directory.'/references/manual.md';

            $this->assertDirectoryExists($directory);
            $this->assertFileExists($skill);
            $this->assertFileExists($manual);
            $this->assertSame($name, basename($directory));

            $content = file_get_contents($skill);
            $this->assertNotFalse($content);
            $this->assertMatchesRegularExpression('/^---\R/', $content);
            $this->assertMatchesRegularExpression('/^name: '.$name.'$/m', $content);
            $this->assertMatchesRegularExpression('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $name);
            $this->assertLessThanOrEqual(64, strlen($name));

            preg_match('/^description: (.+)$/m', $content, $description);
            $this->assertNotEmpty($description[1] ?? null);
            $this->assertLessThanOrEqual(1024, strlen($description[1]));
            $this->assertLessThanOrEqual(500, substr_count($content, "\n") + 1);
            $this->assertStringContainsString('references/manual.md', $content);
            $this->assertStringContainsString('user-manual/', (string) file_get_contents($manual));
            $this->assertStringNotContainsString('packages/chikara', $content);
        }
    }

    public function test_discovery_copies_match_the_canonical_boost_skills(): void
    {
        foreach ($this->skillNames() as $name) {
            $canonical = $this->filesIn(dirname(__DIR__).'/resources/boost/skills/'.$name);

            foreach ($this->discoveryRoots() as $root) {
                $this->assertSame($canonical, $this->filesIn($root.'/'.$name), $root.'/'.$name);
            }
        }
    }

    public function test_manual_map_lists_every_user_manual_page(): void
    {
        $pages = glob(dirname(__DIR__).'/user-manual/*.md') ?: [];
        $map = (string) file_get_contents(dirname(__DIR__).'/resources/boost/skills/chikara-development/references/manual.md');

        $this->assertNotSame([], $pages);

        foreach ($pages as $page) {
            $this->assertStringContainsString('user-manual/'.basename($page), $map);
        }
    }

    /**
     * @return array<string, string>
     */
    private function filesIn(string $directory): array
    {
        $this->assertDirectoryExists($directory);

        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $relative = substr($file->getPathname(), strlen($directory) + 1);
            $files[$relative] = (string) file_get_contents($file->getPathname());
        }

        ksort($files);

        return $files;
    }
}
