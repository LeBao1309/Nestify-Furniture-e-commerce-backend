<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Staging area for AI-generated SEO content. Bulk generation writes drafts here
 * (status `pending`) instead of touching the live product; an admin reviews each
 * draft and only on "Áp dụng" is it copied onto the product. One live draft per
 * product (unique) — regenerating upserts the row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_seo_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('batch_id')->nullable();
            $table->string('status')->default('pending'); // pending|applied|failed|dismissed
            $table->text('description')->nullable();
            $table->string('meta_title')->nullable();
            $table->string('meta_description', 500)->nullable();
            $table->string('focus_keyword')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_seo_drafts');
    }
};
