<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // The authenticator's shared secret, encrypted at rest by the model
            // cast. Null means "this account has no second step".
            $table->text('two_factor_secret')->nullable()->after('password');
            // Recovery codes, also encrypted: each one is stored hashed, and a
            // used code is struck out of the list.
            $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
            // Set when the person proved they can read a code from the app, so
            // a half-finished setup can never lock anyone out.
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_recovery_codes');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']);
        });
    }
};
