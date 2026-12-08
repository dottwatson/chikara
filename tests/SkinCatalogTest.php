<?php

namespace Chikara\Tests;

use Chikara\Support\Skin;
use PHPUnit\Framework\Attributes\Test;

class SkinCatalogTest extends TestCase
{
    #[Test]
    public function test_the_package_ships_neutral_and_the_bootswatch_css(): void
    {
        $this->assertSame('neutral', config('chikara.skin'));
        $this->assertCount(33, Skin::choices());
        $this->assertSame('neutral', Skin::choices()[0]);
        $this->assertSame('clean', Skin::choices()[1]);
        $this->assertContains('harbor', Skin::choices());
        $this->assertContains('parchment', Skin::choices());
        $this->assertContains('flatly', Skin::choices());
        $this->assertContains('cyborg', Skin::choices());
        $this->assertFileExists(dirname(__DIR__).'/resources/css/skins/'.basename(Skin::stylesheetPath('neutral')));

        foreach (Skin::STUDIO as $name) {
            $css = (string) file_get_contents(dirname(__DIR__).'/resources/css/skins/'.basename(Skin::stylesheetPath($name)));
            $this->assertStringContainsString('Chikara skin: '.$name, $css);
            $this->assertStringContainsString('data-bs-theme=dark', $css);
            $this->assertStringContainsString('--bs-body-bg:', $css);
        }

        $harbor = (string) file_get_contents(dirname(__DIR__).'/resources/css/skins/'.basename(Skin::stylesheetPath('harbor')));
        $this->assertStringContainsString('--bs-primary: #1e3a5f', $harbor);
        $this->assertStringContainsString('--bs-body-bg: #f3f5f8', $harbor);
        $this->assertStringContainsString('--bs-body-bg: #161d27', $harbor);
        $this->assertStringContainsString('Libre Franklin', $harbor);
        $this->assertStringContainsString('Libre Baskerville', (string) file_get_contents(dirname(__DIR__).'/resources/css/skins/'.basename(Skin::stylesheetPath('parchment'))));

        $clean = (string) file_get_contents(dirname(__DIR__).'/resources/css/skins/'.basename(Skin::stylesheetPath('clean')));
        $this->assertStringContainsString('Momo Trust Sans', $clean);
        $this->assertStringContainsString('--bs-primary: #3f72af', $clean);
        $this->assertStringContainsString('--bs-danger: #e74c5c', $clean);
        $this->assertStringContainsString('--bs-body-bg: #f9f9f9', $clean);
        $this->assertStringContainsString('--bs-body-bg: #17181e', $clean);
        $this->assertStringContainsString('--bs-font-sans-serif: "Momo Trust Sans", sans-serif', $clean);
        $this->assertStringContainsString('--chikara-input-bg: var(--bs-secondary-bg)', $clean);
        $this->assertStringContainsString('--chikara-input-padding-y: 0.4532rem', $clean);
        $this->assertStringContainsString('--chikara-input-focus-shadow: none', $clean);
        $widget = (string) file_get_contents(dirname(__DIR__).'/resources/css/chikara.css');
        $this->assertStringContainsString('background-color: var(--chikara-input-bg, var(--bs-body-bg))', $widget);
        $this->assertStringContainsString('border-radius: var(--bs-border-radius)', $widget);
        $this->assertStringContainsString('font-size: var(--bs-body-font-size)', $widget);

        foreach (Skin::BOOTSWATCH as $name) {
            $css = (string) file_get_contents(dirname(__DIR__).'/resources/css/skins/'.basename(Skin::stylesheetPath($name)));
            $this->assertStringContainsString('Bootswatch', $css);
            $this->assertStringContainsString('data-bs-theme=dark', $css);
        }

        $neutral = (string) file_get_contents(dirname(__DIR__).'/resources/css/skins/'.basename(Skin::stylesheetPath('neutral')));
        $this->assertStringContainsString('#3d4f63', $neutral);
        $this->assertStringContainsString('#8aa4c2', $neutral);
        $this->assertStringNotContainsString('--chikara-navbar-bg', $neutral);
        $this->assertStringNotContainsString('.btn', $neutral);
    }
}
