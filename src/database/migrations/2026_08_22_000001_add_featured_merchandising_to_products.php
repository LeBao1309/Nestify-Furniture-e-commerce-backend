<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->boolean('is_featured')->default(false)->after('status');
            $table->unsignedInteger('featured_position')->nullable()->after('is_featured');
            $table->index(['is_featured', 'featured_position'], 'products_featured_order_idx');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropIndex('products_featured_order_idx');
            $table->dropColumn(['is_featured', 'featured_position']);
        });
    }
};
