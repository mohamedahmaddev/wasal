<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comments', function (Blueprint $table) {
            $table->timestamp('edited_at')->nullable();
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->timestamp('pinned_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('comments', fn (Blueprint $t) => $t->dropColumn('edited_at'));
        Schema::table('posts', fn (Blueprint $t) => $t->dropColumn('pinned_at'));
    }
};
