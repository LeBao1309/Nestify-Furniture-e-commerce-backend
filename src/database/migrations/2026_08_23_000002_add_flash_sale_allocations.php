<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            if (! Schema::hasColumn('product_variants', 'flash_sale_enabled')) {
                $table->boolean('flash_sale_enabled')->default(false)->after('sale_ends_at');
            }
            if (! Schema::hasColumn('product_variants', 'flash_sale_stock')) {
                $table->unsignedInteger('flash_sale_stock')->nullable()->after('flash_sale_enabled');
            }
            if (! Schema::hasColumn('product_variants', 'flash_sale_reserved_quantity')) {
                $table->unsignedInteger('flash_sale_reserved_quantity')->default(0)->after('flash_sale_stock');
            }
            if (! Schema::hasColumn('product_variants', 'flash_sale_limit_per_order')) {
                $table->unsignedInteger('flash_sale_limit_per_order')->nullable()->after('flash_sale_reserved_quantity');
            }
        });

        if (! Schema::hasTable('flash_sale_allocations')) {
            Schema::create('flash_sale_allocations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('order_id')->constrained()->cascadeOnDelete();
                $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
                $table->unsignedInteger('quantity');
                $table->string('status', 20)->default('allocated');
                $table->timestamp('released_at')->nullable();
                $table->timestamps();
                $table->unique(['order_id', 'variant_id']);
                $table->index(['variant_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('flash_sale_allocations');
        Schema::table('product_variants', function (Blueprint $table) {
            $columns = array_values(array_filter([
                'flash_sale_enabled', 'flash_sale_stock', 'flash_sale_reserved_quantity', 'flash_sale_limit_per_order',
            ], fn (string $column) => Schema::hasColumn('product_variants', $column)));
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
