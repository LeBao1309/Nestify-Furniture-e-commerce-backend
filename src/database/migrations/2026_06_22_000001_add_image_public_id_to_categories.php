<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds Cloudinary public_id tracking to categories so that, when a category's
 * image is replaced or cleared, the old asset can be deleted from Cloudinary
 * (see CategoryService + MediaService::destroyRaw). `image_url` already exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('image_public_id')->nullable()->after('image_url');
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('image_public_id');
        });
    }
};
