<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SEO metadata for products: an editorial `meta_title` / `meta_description`
 * (what the storefront renders into <title> / <meta name="description"> and
 * Open Graph) plus a `focus_keyword` the admin targets. All nullable — products
 * fall back to name/description when these are empty.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('meta_title')->nullable()->after('description');
            $table->string('meta_description', 500)->nullable()->after('meta_title');
            $table->string('focus_keyword')->nullable()->after('meta_description');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['meta_title', 'meta_description', 'focus_keyword']);
        });
    }
};
