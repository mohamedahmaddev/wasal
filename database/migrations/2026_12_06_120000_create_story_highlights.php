<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Story highlights: a person picks stories from their archive and pins them to
 * their profile, where they stay past the 24 hour life of a normal story.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('story_highlights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 40);
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('story_highlight_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('story_highlight_id')->constrained('story_highlights')->cascadeOnDelete();
            $table->foreignId('story_id')->constrained('stories')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['story_highlight_id', 'story_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('story_highlight_items');
        Schema::dropIfExists('story_highlights');
    }
};
