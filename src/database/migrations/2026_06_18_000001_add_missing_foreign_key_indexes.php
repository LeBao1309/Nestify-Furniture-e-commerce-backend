<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PostgreSQL does NOT auto-create an index on foreign-key columns (unlike MySQL),
 * so these hot child-table FKs were doing sequential scans on join/filter/cascade.
 * Index the ones still missing one (others are already covered by an explicit index
 * or a composite unique whose leftmost column is the FK).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->index('order_id', 'order_items_order_id_index');
            $table->index('variant_id', 'order_items_variant_id_index');
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->index('product_id', 'product_variants_product_id_index');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->index('category_id', 'products_category_id_index');
        });

        Schema::table('product_media', function (Blueprint $table) {
            $table->index('product_id', 'product_media_product_id_index');
        });

        Schema::table('review_comments', function (Blueprint $table) {
            $table->index('review_id', 'review_comments_review_id_index');
        });

        Schema::table('room_scene_items', function (Blueprint $table) {
            $table->index('room_scene_id', 'room_scene_items_room_scene_id_index');
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->index('order_id', 'reviews_order_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropIndex('order_items_order_id_index');
            $table->dropIndex('order_items_variant_id_index');
        });
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropIndex('product_variants_product_id_index');
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_category_id_index');
        });
        Schema::table('product_media', function (Blueprint $table) {
            $table->dropIndex('product_media_product_id_index');
        });
        Schema::table('review_comments', function (Blueprint $table) {
            $table->dropIndex('review_comments_review_id_index');
        });
        Schema::table('room_scene_items', function (Blueprint $table) {
            $table->dropIndex('room_scene_items_room_scene_id_index');
        });
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropIndex('reviews_order_id_index');
        });
    }
};
