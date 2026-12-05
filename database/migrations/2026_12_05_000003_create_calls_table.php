<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per call attempt. The SDP offer and answer are kept so a phone that
 * was asleep when the ring went out can pick the call up from the API instead
 * of relying on the websocket having been connected at the right moment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('caller_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('callee_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 10)->default('audio');          // audio | video
            $table->string('status', 16)->default('ringing');      // ringing | accepted | declined | ended | missed
            $table->json('offer')->nullable();
            $table->json('answer')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('ended_by', 16)->nullable();            // caller | callee | system
            $table->timestamps();

            $table->index(['callee_id', 'status']);
            $table->index(['caller_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calls');
    }
};
