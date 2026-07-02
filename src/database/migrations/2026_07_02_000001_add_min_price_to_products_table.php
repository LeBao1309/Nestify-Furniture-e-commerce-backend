<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Denormalised lowest active-variant price, kept in sync by
     * ProductVariantObserver. Lets the public listing sort by price with a
     * real, indexable column (cursor pagination cannot keyset on an aggregate
     * subquery).
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('min_price', 12, 2)->nullable()->after('status');
            $table->index('min_price');
        });

        // Backfill from existing active variants (correlated subquery — works on
        // both PostgreSQL and SQLite).
        DB::statement(<<<'SQL'
            UPDATE products
               SET min_price = (
                   SELECT MIN(price)
                     FROM product_variants
                    WHERE product_variants.product_id = products.id
                      AND product_variants.is_active = true
               )
        SQL);
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['min_price']);
            $table->dropColumn('min_price');
        });
    }
};
