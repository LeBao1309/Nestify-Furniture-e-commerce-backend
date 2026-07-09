<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // ── product_media → asset per row (only rows not yet migrated) ──
        DB::table('product_media')->whereNull('media_asset_id')->orderBy('id')
          ->each(function ($row) {
              $assetId = DB::table('media_assets')->insertGetId([
                  'cloudinary_id' => $row->cloudinary_id,
                  'url'           => $row->url,
                  'type'          => $row->type,
                  'alt_text'      => $row->alt_text ?? null,
                  'created_at'    => now(),
                  'updated_at'    => now(),
              ]);
              DB::table('product_media')->where('id', $row->id)->update(['media_asset_id' => $assetId]);
          });

        // ── categories with an image → asset (only rows not yet migrated) ──
        DB::table('categories')
          ->whereNull('media_asset_id')->whereNotNull('image_public_id')->orderBy('id')
          ->each(function ($row) {
              $assetId = DB::table('media_assets')->insertGetId([
                  'cloudinary_id' => $row->image_public_id,
                  'url'           => $row->image_url,
                  'type'          => 'image',
                  'created_at'    => now(),
                  'updated_at'    => now(),
              ]);
              DB::table('categories')->where('id', $row->id)->update(['media_asset_id' => $assetId]);
          });

        // ── finalize product_media: non-nullable FK + drop moved columns ──
        Schema::table('product_media', function (Blueprint $table) {
            $table->dropUnique(['cloudinary_id']);
            $table->dropColumn(['cloudinary_id', 'url', 'type', 'alt_text']);
        });
        // Tighten media_asset_id to NOT NULL now every row is backfilled.
        // Driver-specific DDL: Postgres (prod) has no MODIFY/UNSIGNED, MySQL does,
        // and SQLite (tests) can't ALTER a column in place — so skip it there.
        $driver = DB::getDriverName();
        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE product_media ALTER COLUMN media_asset_id SET NOT NULL');
        } elseif ($driver === 'mysql' || $driver === 'mariadb') {
            DB::statement('ALTER TABLE product_media MODIFY media_asset_id BIGINT UNSIGNED NOT NULL');
        }
    }

    public function down(): void
    {
        Schema::table('product_media', function (Blueprint $table) {
            $table->string('cloudinary_id')->nullable();
            $table->string('url')->nullable();
            $table->string('type')->default('image');
            $table->string('alt_text')->nullable();
        });
        // (Down does not restore data — forward-only backfill.)
    }
};
