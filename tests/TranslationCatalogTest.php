<?php

namespace Chikara\Tests;

use Chikara\Chikara;
use Chikara\Support\Locales;

class TranslationCatalogTest extends TestCase
{
    public function test_every_shipped_locale_has_the_english_keys(): void
    {
        $english = $this->flatten(include dirname(__DIR__).'/lang/en/chikara.php');
        $directories = array_values(array_filter(
            scandir(dirname(__DIR__).'/lang') ?: [],
            fn (string $name): bool => $name !== '.' && $name !== '..' && is_dir(dirname(__DIR__).'/lang/'.$name),
        ));
        sort($directories);

        $this->assertSame(Locales::shipped(), $directories);

        foreach (Locales::shipped() as $locale) {
            $catalog = include dirname(__DIR__).'/lang/'.$locale.'/chikara.php';

            $this->assertIsArray($catalog, $locale);
            $this->assertSame(array_keys($english), array_keys($this->flatten($catalog)), $locale);
            $this->assertStringContainsString(':seconds', $catalog['auth']['throttle'], $locale);
            $this->assertStringContainsString('_START_', $catalog['table']['info'], $locale);
            $this->assertStringContainsString(':count', $catalog['table']['selected_many'], $locale);
        }
    }

    public function test_a_regional_locale_uses_the_language_translation(): void
    {
        $this->assertSame('Enregistrer', trans('chikara::chikara.save', [], 'fr_FR'));
        $this->assertSame('Salvar', trans('chikara::chikara.save', [], 'pt_BR'));
        $this->assertSame('保存', trans('chikara::chikara.save', [], 'zh'));
        $this->assertSame('Lagre', trans('chikara::chikara.save', [], 'no'));
    }

    public function test_the_french_login_page_uses_the_panel_locale(): void
    {
        Chikara::routes();
        config(['chikara.locale' => 'fr']);

        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('Connexion', false)
            ->assertSee('lang="fr"', false);
    }

    public function test_the_arabic_login_page_is_right_to_left(): void
    {
        Chikara::routes();
        config(['chikara.locale' => 'ar']);

        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('تسجيل الدخول', false)
            ->assertSee('dir="rtl"', false);
    }

    /**
     * @param  array<string, mixed>  $catalog
     * @return array<string, mixed>
     */
    private function flatten(array $catalog, string $prefix = ''): array
    {
        $flat = [];

        foreach ($catalog as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;

            if (is_array($value)) {
                $flat += $this->flatten($value, $path);

                continue;
            }

            $flat[$path] = $value;
        }

        return $flat;
    }
}
