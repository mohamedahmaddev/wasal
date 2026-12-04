<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            // What was reported: a post or a comment (both null = the account itself).
            $table->foreignId('post_id')->nullable()->after('reported_id')->constrained('posts')->nullOnDelete();
            $table->foreignId('comment_id')->nullable()->after('post_id')->constrained('comments')->nullOnDelete();
            $table->string('category', 30)->nullable()->after('comment_id');
            // Kept even if the content is deleted later: what kind of thing it was and what it said.
            $table->string('target_type', 10)->default('user')->after('category');
            $table->text('snapshot')->nullable()->after('target_type');
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('comment_id');
            $table->dropConstrainedForeignId('post_id');
            $table->dropColumn(['category', 'target_type', 'snapshot']);
        });
    }
};
