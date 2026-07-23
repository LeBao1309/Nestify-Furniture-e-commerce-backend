<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PRODUCT_UNIQUE = 'wishlist_items_wishlist_id_product_id_unique';

    private const VARIANT_UNIQUE = 'wishlist_items_wishlist_id_variant_id_unique';

    public function up(): void
    {
        if (! Schema::hasColumn('wishlist_items', 'product_id')) {
            Schema::table('wishlist_items', function (Blueprint $table) {
                $table->foreignId('product_id')
                    ->nullable()
                    ->after('wishlist_id')
                    ->constrained('products')
                    ->restrictOnDelete();
            });
        }

        DB::statement(<<<'SQL'
            UPDATE wishlist_items
            SET product_id = (
                SELECT product_variants.product_id
                FROM product_variants
                WHERE product_variants.id = wishlist_items.variant_id
            )
            WHERE product_id IS NULL
            SQL);

        // Existing variant-keyed data may contain several variants of one product.
        // Keep the most recently added row (then greatest id) before adding the new key.
        $duplicateGroups = DB::table('wishlist_items')
            ->select('wishlist_id', 'product_id')
            ->groupBy('wishlist_id', 'product_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicateGroups as $group) {
            $keepId = DB::table('wishlist_items')
                ->where('wishlist_id', $group->wishlist_id)
                ->where('product_id', $group->product_id)
                ->orderByDesc('added_at')
                ->orderByDesc('id')
                ->value('id');

            DB::table('wishlist_items')
                ->where('wishlist_id', $group->wishlist_id)
                ->where('product_id', $group->product_id)
                ->where('id', '!=', $keepId)
                ->delete();
        }

        Schema::table('wishlist_items', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable(false)->change();
        });

        if (Schema::hasIndex('wishlist_items', self::VARIANT_UNIQUE)) {
            Schema::table('wishlist_items', function (Blueprint $table) {
                $table->dropUnique(self::VARIANT_UNIQUE);
            });
        }

        if (! Schema::hasIndex('wishlist_items', self::PRODUCT_UNIQUE)) {
            Schema::table('wishlist_items', function (Blueprint $table) {
                $table->unique(['wishlist_id', 'product_id'], self::PRODUCT_UNIQUE);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('wishlist_items', self::PRODUCT_UNIQUE)) {
            Schema::table('wishlist_items', function (Blueprint $table) {
                $table->dropUnique(self::PRODUCT_UNIQUE);
            });
        }

        if (! Schema::hasIndex('wishlist_items', self::VARIANT_UNIQUE)) {
            Schema::table('wishlist_items', function (Blueprint $table) {
                $table->unique(['wishlist_id', 'variant_id'], self::VARIANT_UNIQUE);
            });
        }

        if (Schema::hasColumn('wishlist_items', 'product_id')) {
            Schema::table('wishlist_items', function (Blueprint $table) {
                $table->dropConstrainedForeignId('product_id');
            });
        }
    }
};
