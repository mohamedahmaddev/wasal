<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Following a topic, so its posts reach the latest feed. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hashtag_follows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('hashtag_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'hashtag_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hashtag_follows');
    }
};
