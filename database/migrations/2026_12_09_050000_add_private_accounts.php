<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A private account keeps its posts for the people it accepted. Following one
 * asks first, so the answer lives in its own table until it is accepted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_private')->default(false)->after('is_admin');
        });

        Schema::create('follow_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('target_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['requester_id', 'target_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_requests');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_private');
        });
    }
};
