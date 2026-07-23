<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('order_items', 'room_scene_id')) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->foreignId('room_scene_id')->nullable()->after('variant_id')->constrained('room_scenes')->nullOnDelete();
            });
        }
        if (! Schema::hasColumn('order_items', 'room_snapshot')) {
            Schema::table('order_items', fn (Blueprint $table) => $table->json('room_snapshot')->nullable()->after('variant_snapshot'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('order_items', 'room_scene_id')) {
            Schema::table('order_items', function (Blueprint $table) { $table->dropForeign(['room_scene_id']); $table->dropColumn('room_scene_id'); });
        }
        if (Schema::hasColumn('order_items', 'room_snapshot')) {
            Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('room_snapshot'));
        }
    }
};
