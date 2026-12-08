<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Words a person never wants to see in the feed. One row per word, per person. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('muted_words', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('word', 40);
            $table->timestamps();

            // The same word twice does nothing useful, so it cannot happen.
            $table->unique(['user_id', 'word']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('muted_words');
    }
};
