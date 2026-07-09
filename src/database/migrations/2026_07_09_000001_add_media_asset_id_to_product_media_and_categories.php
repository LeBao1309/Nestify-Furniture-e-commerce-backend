<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('product_media', function (Blueprint $table) {
            // nullable now; made non-nullable + moved-columns dropped in Task 3's finalize migration.
            // restrictOnDelete: an asset can't be DB-deleted while attachments reference it
            // (defense-in-depth behind the app-layer usage guard).
            $table->foreignId('media_asset_id')->nullable()->after('product_id')
                  ->constrained('media_assets')->restrictOnDelete();
        });
        Schema::table('categories', function (Blueprint $table) {
            // nullOnDelete: a category losing its image is non-catastrophic (app guard blocks delete anyway).
            $table->foreignId('media_asset_id')->nullable()->after('id')
                  ->constrained('media_assets')->nullOnDelete();
        });
    }
    public function down(): void
    {
        Schema::table('product_media', function (Blueprint $table) {
            $table->dropForeign(['media_asset_id']);
            $table->dropColumn('media_asset_id');
        });
        Schema::table('categories', function (Blueprint $table) {
            $table->dropForeign(['media_asset_id']);
            $table->dropColumn('media_asset_id');
        });
    }
};
