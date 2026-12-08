<?php

namespace Database\Migrations;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Push needs one Google credential, and there are two shapes of it: a
     * service account (the whole key file) or an OAuth client plus the refresh
     * token its consent screen leaves behind. Both live here, encrypted, so the
     * server can be given them from the admin page instead of a dashboard.
     */
    public function up(): void
    {
        Schema::table('push_credentials', function (Blueprint $table) {
            $table->text('service_account')->nullable();
            $table->string('client_id')->nullable();
            $table->text('client_secret')->nullable();
        });

        // A service account key needs no refresh token, so the column can be empty.
        Schema::table('push_credentials', function (Blueprint $table) {
            $table->text('refresh_token')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('push_credentials', function (Blueprint $table) {
            $table->dropColumn(['service_account', 'client_id', 'client_secret']);
        });
    }
};
