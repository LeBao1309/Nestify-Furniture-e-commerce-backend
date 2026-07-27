<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('product_media', 'is_thumbnail')) {
            Schema::table('product_media', function (Blueprint $table) {
                $table->boolean('is_thumbnail')->default(false)->after('variant_id');
                $table->index(['product_id', 'is_thumbnail'], 'product_media_thumbnail_lookup');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('product_media', 'is_thumbnail')) {
            Schema::table('product_media', function (Blueprint $table) {
                $table->dropIndex('product_media_thumbnail_lookup');
                $table->dropColumn('is_thumbnail');
            });
        }
    }
};
