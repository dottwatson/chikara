<?php

namespace Chikara\Tests;

use Chikara\Install\Readiness;
use Chikara\Tests\Fixtures\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class ReadinessTest extends TestCase
{
    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.users.model', User::class);
    }

    public function test_missing_tables_include_the_user_and_attachment_tables(): void
    {
        $missing = (new Readiness)->missingTables();

        $this->assertContains('users', $missing);
        $this->assertContains('password_reset_tokens', $missing);
        $this->assertContains('entity_attachments', $missing);
        $this->assertContains('entity_attachment_refs', $missing);
        $this->assertContains('agent_conversations', $missing);
        $this->assertContains('agent_conversation_messages', $missing);
        $this->assertNotContains('sessions', $missing);
    }

    public function test_user_count_is_null_when_the_users_table_is_missing(): void
    {
        $this->assertNull((new Readiness)->userCount());
    }

    public function test_create_user_stores_a_hashed_password(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
        });

        $errors = (new Readiness)->createUser('Ada Lovelace', 'ada@example.test', 'password-one', 'password-one');

        $this->assertSame([], $errors);
        $this->assertSame(1, (new Readiness)->userCount());
        $row = Schema::getConnection()->table('users')->where('email', 'ada@example.test')->first();
        $this->assertNotNull($row);
        $this->assertTrue(Hash::check('password-one', (string) $row->password));
    }

    public function test_create_user_rejects_a_password_confirmation_mismatch(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
        });

        $errors = (new Readiness)->createUser('Ada Lovelace', 'ada@example.test', 'password-one', 'password-two');

        $this->assertNotSame([], $errors);
        $this->assertSame(0, (new Readiness)->userCount());
    }
}
