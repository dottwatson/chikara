<?php

namespace Chikara\Tests;

use Chikara\Support\Locales;
use PHPUnit\Framework\TestCase;

class LocalesTest extends TestCase
{
    public function test_a_regional_french_tag_falls_back_to_french(): void
    {
        $this->assertSame(['fr_FR', 'fr'], Locales::candidates('fr_FR'));
    }

    public function test_brazilian_portuguese_keeps_the_region_before_portuguese(): void
    {
        $this->assertSame(['pt-BR', 'pt_BR', 'pt'], Locales::candidates('pt-BR'));
    }

    public function test_chinese_without_a_region_uses_simplified_chinese(): void
    {
        $this->assertSame(['zh', 'zh_CN'], Locales::candidates('zh'));
    }

    public function test_norwegian_aliases_use_bokmal(): void
    {
        $this->assertSame(['no', 'nb'], Locales::candidates('no'));
    }

    public function test_arabic_is_right_to_left(): void
    {
        $this->assertTrue(Locales::rtl('ar'));
        $this->assertTrue(Locales::rtl('ar_SA'));
        $this->assertFalse(Locales::rtl('fr'));
    }
}
