<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            // Set by the sender's browser so a retry or a poll that returns the
            // message first can be matched to the bubble the sender already sees.
            $table->string('client_id', 40)->nullable();
            $table->unique(['sender_id', 'client_id']);
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropUnique(['sender_id', 'client_id']);
            $table->dropColumn('client_id');
        });
    }
};
