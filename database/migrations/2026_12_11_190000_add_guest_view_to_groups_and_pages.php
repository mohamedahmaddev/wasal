<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A group or a page can be opened to anyone, not only to people with an
 * account. Off by default: everything that exists today stays members-only,
 * and the owner turns it on per group or per page.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['groups', 'pages'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->boolean('guest_view')->default(false);
            });
        }
    }

    public function down(): void
    {
        foreach (['groups', 'pages'] as $table) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropColumn('guest_view');
            });
        }
    }
};
