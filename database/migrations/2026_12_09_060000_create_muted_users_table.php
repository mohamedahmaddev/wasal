<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Muting someone keeps their posts out of your feed and search without
 * blocking them: you can still open their profile, and they never know.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('muted_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('muted_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['owner_id', 'muted_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('muted_users');
    }
};
