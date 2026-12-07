<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A person keeps one conversation at the top of their list. Owned by the person who pinned. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_pins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pinned_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'pinned_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_pins');
    }
};
