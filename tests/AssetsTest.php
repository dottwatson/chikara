<?php

namespace Chikara\Tests;

use Chikara\Support\Assets;
use Chikara\Support\Skin;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ViewErrorBag;
use RuntimeException;

class AssetsTest extends TestCase
{
    public function test_a_missing_manifest_names_the_publish_tag(): void
    {
        File::deleteDirectory(public_path('vendor/chikara'));
        Assets::flush();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('vendor:publish --tag=chikara-assets');

        Assets::url(Assets::PANEL_STYLE);
    }

    public function test_a_missing_entry_names_the_publish_tag(): void
    {
        File::put(public_path('vendor/chikara/manifest.json'), '{}');
        Assets::flush();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('vendor:publish --tag=chikara-assets');

        Assets::url(Assets::PANEL_STYLE);
    }

    public function test_the_panel_links_the_published_assets(): void
    {
        $this->app['view']->share('errors', new ViewErrorBag);
        Route::get('/login', fn () => 'login')->name('chikara.login');
        Route::post('/login', fn () => 'login')->name('chikara.login.store');
        Route::get('/forgot', fn () => 'forgot')->name('chikara.password.request');

        $html = view('chikara::auth.login')->render();

        $this->assertStringContainsString(e(Assets::url(Assets::PANEL_STYLE)), $html);
        $this->assertStringContainsString('type="module"', $html);
        $this->assertStringContainsString(e(Assets::url(Assets::PANEL_SCRIPT)), $html);
        $this->assertStringNotContainsString('@vite', $html);
    }

    public function test_the_datatables_view_links_the_published_assets(): void
    {
        $html = view('chikara::tables.datatables', ['columns' => []])->render();

        $this->assertStringContainsString(e(Assets::url(Assets::TABLE_STYLE)), $html);
        $this->assertStringContainsString(e(Assets::url(Assets::TABLE_SCRIPT)), $html);
    }

    public function test_script_css_from_the_manifest_is_linked(): void
    {
        $manifest = json_decode((string) file_get_contents(public_path('vendor/chikara/manifest.json')), true);
        $this->assertIsArray($manifest);
        $manifest[Assets::PANEL_SCRIPT]['css'] = ['assets/from-script.css'];
        File::put(
            public_path('vendor/chikara/manifest.json'),
            (string) json_encode($manifest, JSON_THROW_ON_ERROR),
        );
        Assets::flush();

        $html = Assets::render([Assets::PANEL_SCRIPT])->toHtml();

        $this->assertStringContainsString('vendor/chikara/assets/from-script.css', $html);
        $this->assertStringContainsString('type="module"', $html);
    }

    public function test_compiled_skins_come_from_the_manifest_and_only_an_unlisted_skin_uses_php(): void
    {
        config(['chikara.skin' => 'harbor']);

        $map = Skin::stylesheets();

        $this->assertSame(Assets::url(Assets::BOOTSTRAP), $map['neutral']['base']);
        $this->assertSame(Assets::url(Assets::skin('neutral')), $map['neutral']['extra']);
        $this->assertFalse($map['neutral']['php']);
        $this->assertSame(Assets::url(Assets::skin('harbor')), $map['harbor']['base']);
        $this->assertNull($map['harbor']['extra']);
        $this->assertFalse($map['harbor']['php']);
        $this->assertCount(count(Skin::compiled()), $map);
        $this->assertSame('', Skin::css());

        config(['chikara.skin' => 'workshop']);
        $directory = resource_path('chikara/skins');
        File::ensureDirectoryExists($directory);
        File::put($directory.'/workshop.php', <<<'PHP'
<?php

return [
    'light' => ['--bs-primary' => '#112233'],
    'dark' => ['--bs-body-bg' => '#010101'],
];
PHP);

        try {
            $custom = Skin::stylesheets();

            $this->assertTrue($custom['workshop']['php']);
            $this->assertSame(Assets::url(Assets::BOOTSTRAP), $custom['workshop']['base']);
            $this->assertNull($custom['workshop']['extra']);
            $this->assertFalse($custom['neutral']['php']);
            $this->assertStringContainsString('--bs-primary:#112233', Skin::css());
            $this->assertStringContainsString('--bs-body-bg:#010101', Skin::css());
        } finally {
            File::delete($directory.'/workshop.php');
        }
    }

    public function test_the_shipped_manifest_matches_the_static_skin_list(): void
    {
        $path = dirname(__DIR__).'/dist/manifest.json';
        $this->assertFileExists($path);

        $manifest = json_decode((string) file_get_contents($path), true);
        $this->assertIsArray($manifest);

        $built = [];

        foreach (array_keys($manifest) as $key) {
            if (preg_match('#^resources/css/skins/(.+)\.css$#', (string) $key, $matches) === 1) {
                $built[] = $matches[1];
            }
        }

        $compiled = Skin::compiled();
        sort($built);
        sort($compiled);

        $this->assertSame($compiled, $built);

        foreach ([
            Assets::PANEL_STYLE,
            Assets::PANEL_SCRIPT,
            Assets::TABLE_STYLE,
            Assets::TABLE_SCRIPT,
            Assets::BOOTSTRAP,
        ] as $entry) {
            $this->assertArrayHasKey($entry, $manifest);
        }
    }
}
