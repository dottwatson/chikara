<?php

namespace Chikara\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class InstallCommandTest extends TestCase
{
    private bool $createdWeb = false;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([base_path('routes/chikara.php'), config_path('menu/top.php'), config_path('menu/sidebar.php'), config_path('chikara.php'), app_path('Acl/AclAdapter.php'), base_path('bootstrap/chikara-entities.php')] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        foreach (glob(database_path('migrations/*create_agent_conversations_table.php')) ?: [] as $migration) {
            unlink($migration);
        }

        $web = base_path('routes/web.php');
        $this->createdWeb = ! is_file($web);

        if ($this->createdWeb) {
            file_put_contents($web, "<?php\n");
        }
    }

    protected function tearDown(): void
    {
        if ($this->createdWeb && is_file(base_path('routes/web.php'))) {
            unlink(base_path('routes/web.php'));
        }

        foreach ([base_path('routes/chikara.php'), config_path('menu/top.php'), config_path('menu/sidebar.php'), config_path('chikara.php'), app_path('Acl/AclAdapter.php'), base_path('bootstrap/chikara-entities.php')] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        foreach (glob(database_path('migrations/*create_agent_conversations_table.php')) ?: [] as $migration) {
            unlink($migration);
        }

        parent::tearDown();
    }

    public function test_dry_run_prints_the_plan_and_writes_nothing(): void
    {
        $web = (string) file_get_contents(base_path('routes/web.php'));

        $this->artisan('chikara:install', ['--dry-run' => true])
            ->expectsOutputToContain('would write routes/chikara.php')
            ->expectsOutputToContain('would write config/menu/top.php')
            ->expectsOutputToContain('would write config/menu/sidebar.php')
            ->expectsOutputToContain('would publish config/chikara.php')
            ->expectsOutputToContain('would write app/Acl/AclAdapter.php')
            ->expectsOutputToContain('would write bootstrap/chikara-entities.php')
            ->expectsOutputToContain("would add require __DIR__.'/chikara.php'")
            ->expectsOutputToContain('would publish laravel/ai conversation migrations')
            ->expectsOutputToContain('would check required tables, including assistant conversations')
            ->expectsOutputToContain('would run chikara:doctor')
            ->assertSuccessful();

        $this->assertSame($web, (string) file_get_contents(base_path('routes/web.php')));
        $this->assertFileDoesNotExist(base_path('routes/chikara.php'));
        $this->assertFileDoesNotExist(config_path('menu/top.php'));
        $this->assertFileDoesNotExist(config_path('menu/sidebar.php'));
        $this->assertFileDoesNotExist(config_path('chikara.php'));
        $this->assertFileDoesNotExist(app_path('Acl/AclAdapter.php'));
        $this->assertFileDoesNotExist(base_path('bootstrap/chikara-entities.php'));
        $this->assertFalse(Schema::hasTable('entity_attachments'));
        $this->assertSame([], glob(database_path('migrations/*create_agent_conversations_table.php')) ?: []);
    }

    public function test_install_writes_config_routes_and_the_web_require(): void
    {
        $this->artisan('chikara:install', ['--no-interaction' => true])
            ->expectsOutputToContain('Without an interactive terminal migrations are not run')
            ->expectsOutputToContain('running chikara:doctor')
            ->expectsOutputToContain('superadmin() accepted 10 random users')
            ->assertSuccessful();

        $this->assertFileExists(config_path('chikara.php'));
        $this->assertStringContainsString(
            "'acl' => AclAdapter::class,",
            (string) file_get_contents(config_path('chikara.php')),
        );
        $this->assertFileExists(app_path('Acl/AclAdapter.php'));
        $this->assertStringContainsString(
            'return true;',
            (string) file_get_contents(app_path('Acl/AclAdapter.php')),
        );
        $this->assertFileExists(base_path('bootstrap/chikara-entities.php'));
        $this->assertSame(
            "<?php\n\nreturn [];\n",
            (string) file_get_contents(base_path('bootstrap/chikara-entities.php')),
        );
        $this->assertStringContainsString(
            'Chikara::routes(',
            (string) file_get_contents(base_path('routes/chikara.php')),
        );
        $this->assertStringContainsString(
            'return [',
            (string) file_get_contents(config_path('menu/top.php')),
        );
        $this->assertStringContainsString(
            'chikara.dashboard',
            (string) file_get_contents(config_path('menu/sidebar.php')),
        );
        $web = (string) file_get_contents(base_path('routes/web.php'));
        $this->assertStringContainsString("require __DIR__.'/chikara.php';", $web);
        $this->assertStringNotContainsString("require __DIR__.'/menu.php';", $web);
        $this->assertFalse(Schema::hasTable('users'));
        $this->assertNotSame([], glob(database_path('migrations/*create_agent_conversations_table.php')) ?: []);
        $this->assertFalse(Schema::hasTable('agent_conversations'));
    }

    public function test_existing_entity_directory_is_left_untouched(): void
    {
        $path = base_path('bootstrap/chikara-entities.php');
        $directory = dirname($path);

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $original = "<?php\n\nreturn ['kept' => true];\n";
        file_put_contents($path, $original);

        $this->artisan('chikara:install', ['--no-interaction' => true])
            ->expectsOutputToContain('already present')
            ->assertSuccessful();

        $this->assertSame($original, (string) file_get_contents($path));
    }

    public function test_no_interaction_does_not_migrate_or_create_a_user(): void
    {
        $this->artisan('chikara:install', ['--no-interaction' => true])
            ->expectsOutputToContain('Run php artisan migrate')
            ->doesntExpectOutputToContain('Create the superadmin now?')
            ->assertSuccessful();

        $this->assertFalse(Schema::hasTable('users'));
        $this->assertFalse(Schema::hasTable('entity_attachments'));
    }

    public function test_confirmed_migrate_creates_the_attachment_tables(): void
    {
        $this->artisan('chikara:install')
            ->expectsConfirmation('Required tables are missing. Run php artisan migrate now?', 'yes')
            ->assertSuccessful();

        $this->assertTrue(Schema::hasTable('entity_attachments'));
        $this->assertTrue(Schema::hasTable('entity_attachment_refs'));
        $this->assertTrue(Schema::hasTable('agent_conversations'));
        $this->assertTrue(Schema::hasTable('agent_conversation_messages'));
    }

    public function test_empty_users_table_creates_the_superadmin_when_confirmed(): void
    {
        $this->createRequiredTables();

        $this->artisan('chikara:install')
            ->expectsConfirmation('No users found. Create the superadmin now?', 'yes')
            ->expectsQuestion('Name', 'Ada Lovelace')
            ->expectsQuestion('Email', 'ada@example.test')
            ->expectsQuestion('Password', 'password-one')
            ->expectsQuestion('Confirm password', 'password-one')
            ->expectsOutputToContain('ada@example.test created')
            ->assertSuccessful();

        $this->assertSame(1, (int) Schema::getConnection()->table('users')->count());
        $row = Schema::getConnection()->table('users')->where('email', 'ada@example.test')->first();
        $this->assertNotNull($row);
        $this->assertSame('Ada Lovelace', $row->name);
        $this->assertTrue(Hash::check('password-one', (string) $row->password));
    }

    public function test_existing_users_skip_the_superadmin_prompt(): void
    {
        $this->createRequiredTables();
        Schema::getConnection()->table('users')->insert([
            'name' => 'Existing',
            'email' => 'existing@example.test',
            'password' => Hash::make('password-one'),
        ]);

        $this->artisan('chikara:install')
            ->expectsOutputToContain('User')
            ->doesntExpectOutputToContain('Create the superadmin now?')
            ->assertSuccessful();

        $this->assertSame(1, (int) Schema::getConnection()->table('users')->count());
    }

    /**
     * Create the tables install looks for before offering migrate.
     */
    private function createRequiredTables(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('entity_attachments', function (Blueprint $table): void {
            $table->id();
        });

        Schema::create('entity_attachment_refs', function (Blueprint $table): void {
            $table->id();
        });

        Schema::create('agent_conversations', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
        });

        Schema::create('agent_conversation_messages', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
        });
    }
}
