<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When a person last looked at their calls. Anything missed after that is what
 * the little number on the calls tab counts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('calls_seen_at')->nullable()->after('last_seen_at');
        });

        // Everyone who was already here has seen what was missed so far: start
        // them clean rather than throwing a badge for an old call.
        DB::table('users')->whereNull('calls_seen_at')->update(['calls_seen_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('calls_seen_at');
        });
    }
};
