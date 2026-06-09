<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('product_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();

            /*
             * Decision: store cloudinary_id separately from url.
             * - cloudinary_id is needed for delete/update operations on Cloudinary API.
             * - url (secure_url) is what we expose via the API.
             * - cloudinary_id is NEVER exposed in API responses (internal field).
             */
            $table->string('cloudinary_id')->unique();
            $table->string('url');                       // Cloudinary secure_url
            $table->string('type')->default('image');    // MediaType enum: image|video

            /*
             * Decision: renamed from `position` → `sort_order` to align with
             * the reorder() API semantics (caller submits ordered IDs, we write
             * sequential integers starting from 0).
             */
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('alt_text')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_media');
    }
};
