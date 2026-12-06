<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A highlight cover: instead of always showing the newest story in the ring,
 * the owner can pick which story represents the highlight on their profile.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('story_highlights', function (Blueprint $table) {
            $table->foreignId('cover_story_id')->nullable()->after('title')
                ->constrained('stories')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('story_highlights', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cover_story_id');
        });
    }
};
