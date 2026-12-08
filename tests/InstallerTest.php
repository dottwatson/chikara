<?php

namespace Chikara\Tests;

use Chikara\Install\Installer;

class InstallerTest extends TestCase
{
    public function test_routes_stub_registers_only_the_panel_closure(): void
    {
        $stub = (new Installer)->routesStub();

        $this->assertStringContainsString('Chikara::routes(function (): void {', $stub);
        $this->assertStringNotContainsString("->name('login')", $stub);
        $this->assertStringNotContainsString("->name('dashboard')", $stub);
    }

    public function test_web_require_is_added_only_when_panel_is_not_loaded(): void
    {
        $installer = new Installer;

        $without = <<<'PHP'
<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => 'home');
PHP;

        $this->assertFalse($installer->loadsPanel($without));
        $this->assertFalse($installer->loadsMenu($without));
        $linked = $installer->withWebRequire($without);
        $this->assertStringContainsString("require __DIR__.'/chikara.php';", $linked);
        $this->assertStringContainsString("require __DIR__.'/menu.php';", $linked);

        $routesOnly = $without."\n\nrequire __DIR__.'/chikara.php';\n";
        $this->assertTrue($installer->loadsPanel($routesOnly));
        $this->assertStringContainsString("require __DIR__.'/menu.php';", $installer->withWebRequire($routesOnly));

        $with = $routesOnly."require __DIR__.'/menu.php';\n";
        $this->assertTrue($installer->loadsMenu($with));
        $this->assertSame($with, $installer->withWebRequire($with));
    }
}
