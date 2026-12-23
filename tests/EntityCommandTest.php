<?php

namespace Chikara\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class EntityCommandTest extends TestCase
{
    protected function tearDown(): void
    {
        try {
            DB::statement('DETACH DATABASE other');
        } catch (\Throwable) {
        }

        Schema::dropIfExists('chikara_current_articles');

        parent::tearDown();
    }

    public function test_create_lists_only_tables_from_the_current_database(): void
    {
        Schema::create('chikara_current_articles', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
        });

        DB::statement("ATTACH DATABASE ':memory:' AS other");
        DB::statement('CREATE TABLE other.chikara_foreign_articles (id INTEGER PRIMARY KEY)');

        $this->artisan('chikara:entity', ['operation' => 'create'])
            ->expectsOutputToContain('chikara_current_articles')
            ->doesntExpectOutputToContain('chikara_foreign_articles')
            ->expectsQuestion('Table', 'chikara_current_articles')
            ->expectsQuestion('Entity name', 'CurrentArticle')
            ->expectsQuestion('Slug', 'chikara-current-articles')
            ->expectsConfirmation('Include the list?', 'no')
            ->expectsChoice('Which CRUD operations?', [], ['Show', 'Create', 'Edit', 'Inline edit', 'Delete', 'show', 'create', 'update', 'inline', 'delete'])
            ->expectsOutputToContain('Nothing to create')
            ->assertFailed();
    }
}
