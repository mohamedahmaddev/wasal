<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_invites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inviter_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('invited_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            // One invitation per person per event, however many friends send it.
            $table->unique(['event_id', 'invited_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_invites');
    }
};
