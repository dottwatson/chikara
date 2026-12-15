<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Create the permanent attachment row and its belongsTo references.
     */
    public function up(): void
    {
        Schema::create('entity_attachments', function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->morphs('attachable');
            $table->string('slot');
            $table->string('disk');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime');
            $table->unsignedBigInteger('size');
            $table->unsignedInteger('position');
            $table->json('meta');
            $table->timestamps();
        });

        Schema::create('entity_attachment_refs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('attachment_id');
            $table->string('field');
            $table->string('related_type');
            $table->unsignedBigInteger('related_id');
            $table->foreign('attachment_id')->references('id')->on('entity_attachments')->cascadeOnDelete();
            $table->unique(['attachment_id', 'field']);
            $table->index(['related_type', 'related_id']);
        });
    }

    /**
     * Drop both tables.
     */
    public function down(): void
    {
        Schema::dropIfExists('entity_attachment_refs');
        Schema::dropIfExists('entity_attachments');
    }
};
