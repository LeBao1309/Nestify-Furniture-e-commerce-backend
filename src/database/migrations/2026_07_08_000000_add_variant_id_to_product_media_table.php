<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Per-variant product images. `variant_id` is nullable: NULL = agnostic
     * (applies to every variant — the existing behaviour, so all current rows
     * stay valid), a value = the media belongs to exactly one variant.
     *
     * nullOnDelete: deleting a variant makes its media agnostic again, never
     * deletes the photo — media is owned by the product, not the variant.
     */
    public function up(): void
    {
        Schema::table('product_media', function (Blueprint $table) {
            $table->foreignId('variant_id')
                ->nullable()
                ->after('product_id')
                ->constrained('product_variants')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('product_media', function (Blueprint $table) {
            $table->dropForeign(['variant_id']);
            $table->dropColumn('variant_id');
        });
    }
};
