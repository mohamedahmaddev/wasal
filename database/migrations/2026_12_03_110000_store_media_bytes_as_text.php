<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Neon's pooled endpoint runs with emulated prepares, and PDO cannot inline
 * raw binary (a NUL byte is invalid UTF-8 for Postgres), so the bytes are kept
 * base64-encoded in a text column instead of a bytea one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->dropColumn('data');
        });

        Schema::table('media', function (Blueprint $table) {
            $table->longText('data');
        });
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->dropColumn('data');
        });

        Schema::table('media', function (Blueprint $table) {
            $table->binary('data');
        });
    }
};
