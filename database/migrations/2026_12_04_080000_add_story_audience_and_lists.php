<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stories', function (Blueprint $table) {
            // NULL means "follow the account default", which is what stories
            // posted before this column existed get.
            $table->string('audience')->nullable()->after('body');
        });

        // People the owner counts as close friends, and people the owner hides
        // stories from. Both are per account and applied to every story.
        Schema::create('close_friends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('friend_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['owner_id', 'friend_id']);
        });

        Schema::create('story_hidden', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('hidden_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['owner_id', 'hidden_id']);
        });

        // Existing stories keep the audience the account had when they were
        // posted, so nobody's followers-only story turns public.
        DB::table('stories')->update([
            'audience' => DB::raw("(select case when users.story_privacy = 'followers' then 'followers' else 'everyone' end from users where users.id = stories.user_id)"),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('story_hidden');
        Schema::dropIfExists('close_friends');

        Schema::table('stories', function (Blueprint $table) {
            $table->dropColumn('audience');
        });
    }
};
