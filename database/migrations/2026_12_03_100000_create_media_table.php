<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Uploaded files live in the database itself when MEDIA_DRIVER=database:
 * the free instance has no persistent disk, so anything written to storage/
 * disappears on redeploy. On a normal server MEDIA_DRIVER=disk is used instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->string('folder', 40)->default('');
            $table->string('mime', 100);
            $table->unsignedBigInteger('byte_size');
            $table->binary('data');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
    }
};
