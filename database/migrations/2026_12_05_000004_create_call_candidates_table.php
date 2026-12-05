<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ICE candidates are usually pushed over the websocket. A phone that is not
 * connected (the app was in the background, the socket was reconnecting) still
 * has to find the other side, so every candidate is also kept here for a minute
 * and the client can ask for the ones it missed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('call_candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('call_id')->constrained('calls')->cascadeOnDelete();
            $table->foreignId('from_user_id')->constrained('users')->cascadeOnDelete();
            $table->json('candidate');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['call_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_candidates');
    }
};
