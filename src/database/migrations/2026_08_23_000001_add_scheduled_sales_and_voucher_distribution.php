<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('product_variants', 'sale_price')) {
            Schema::table('product_variants', fn (Blueprint $table) => $table->decimal('sale_price', 12, 2)->nullable()->after('price'));
        }
        if (! Schema::hasColumn('product_variants', 'sale_starts_at')) {
            Schema::table('product_variants', fn (Blueprint $table) => $table->timestamp('sale_starts_at')->nullable()->after('sale_price'));
        }
        if (! Schema::hasColumn('product_variants', 'sale_ends_at')) {
            Schema::table('product_variants', fn (Blueprint $table) => $table->timestamp('sale_ends_at')->nullable()->after('sale_starts_at'));
        }
        if (! Schema::hasIndex('product_variants', 'variants_sale_window_idx')) {
            Schema::table('product_variants', fn (Blueprint $table) => $table->index(['sale_starts_at', 'sale_ends_at'], 'variants_sale_window_idx'));
        }

        if (! Schema::hasColumn('vouchers', 'is_public')) {
            Schema::table('vouchers', fn (Blueprint $table) => $table->boolean('is_public')->default(false)->after('status'));
        }
        if (! Schema::hasColumn('vouchers', 'claim_required')) {
            Schema::table('vouchers', fn (Blueprint $table) => $table->boolean('claim_required')->default(false)->after('is_public'));
        }
        if (! Schema::hasColumn('vouchers', 'stack_with_sale')) {
            Schema::table('vouchers', fn (Blueprint $table) => $table->boolean('stack_with_sale')->default(false)->after('claim_required'));
        }

        if (! Schema::hasTable('user_vouchers')) {
            Schema::create('user_vouchers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('voucher_id')->constrained()->cascadeOnDelete();
                $table->timestamp('claimed_at');
                $table->timestamps();
                $table->unique(['user_id', 'voucher_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_vouchers');
        $voucherColumns = array_values(array_filter(
            ['is_public', 'claim_required', 'stack_with_sale'],
            fn (string $column) => Schema::hasColumn('vouchers', $column),
        ));
        if ($voucherColumns !== []) {
            Schema::table('vouchers', fn (Blueprint $table) => $table->dropColumn($voucherColumns));
        }

        if (Schema::hasIndex('product_variants', 'variants_sale_window_idx')) {
            Schema::table('product_variants', fn (Blueprint $table) => $table->dropIndex('variants_sale_window_idx'));
        }
        $variantColumns = array_values(array_filter(
            ['sale_price', 'sale_starts_at', 'sale_ends_at'],
            fn (string $column) => Schema::hasColumn('product_variants', $column),
        ));
        if ($variantColumns !== []) {
            Schema::table('product_variants', fn (Blueprint $table) => $table->dropColumn($variantColumns));
        }
    }
};
