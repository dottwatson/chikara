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
        $linked = $installer->withWebRequire($without);
        $this->assertStringContainsString("require __DIR__.'/chikara.php';", $linked);
        $this->assertStringNotContainsString('menu.php', $linked);

        $routesOnly = $without."\n\nrequire __DIR__.'/chikara.php';\n";
        $this->assertTrue($installer->loadsPanel($routesOnly));
        $this->assertSame($routesOnly, $installer->withWebRequire($routesOnly));
    }

    public function test_assistant_migrations_are_copied_once_into_the_application(): void
    {
        $installer = new Installer;
        $directory = database_path('migrations');

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        foreach (glob($directory.'/*create_agent_conversations_table.php') ?: [] as $migration) {
            unlink($migration);
        }

        $this->assertFalse($installer->assistantMigrationsPublished());
        $this->assertTrue($installer->publishAssistantMigrations());
        $this->assertTrue($installer->assistantMigrationsPublished());
        $published = glob($directory.'/*create_agent_conversations_table.php') ?: [];
        $this->assertCount(1, $published);
        $this->assertTrue($installer->publishAssistantMigrations());
        $this->assertCount(1, glob($directory.'/*create_agent_conversations_table.php') ?: []);

        foreach (glob($directory.'/*create_agent_conversations_table.php') ?: [] as $migration) {
            unlink($migration);
        }
    }

    public function test_published_config_points_acl_at_the_application_adapter(): void
    {
        $config = (new Installer)->publishedConfig();

        $this->assertStringContainsString('use App\\Acl\\AclAdapter;', $config);
        $this->assertStringContainsString("'acl' => AclAdapter::class,", $config);
        $this->assertStringNotContainsString('superadmin_roles', $config);
        $this->assertStringNotContainsString('use Chikara\\Support\\GateAclAdapter;', $config);
        $this->assertStringNotContainsString("'acl' => GateAclAdapter::class,", $config);
    }

    public function test_acl_stub_opens_superadmin(): void
    {
        $stub = (new Installer)->aclStub();

        $this->assertStringContainsString('namespace App\\Acl;', $stub);
        $this->assertStringContainsString('return true;', $stub);
    }

    public function test_entities_stub_returns_an_empty_directory(): void
    {
        $stub = (new Installer)->entitiesStub();

        $this->assertSame("<?php\n\nreturn [];\n", $stub);
    }
}
