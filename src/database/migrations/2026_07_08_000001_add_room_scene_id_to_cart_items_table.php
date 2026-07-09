<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('cart_items', function (Blueprint $table) {
            // null = added outside any room context (default, today's behavior).
            // nullOnDelete = deleting the room clears the tag so the Cart callback retires.
            $table->foreignId('room_scene_id')->nullable()->after('variant_id')
                  ->constrained('room_scenes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cart_items', function (Blueprint $table) {
            $table->dropForeign(['room_scene_id']);
            $table->dropColumn('room_scene_id');
        });
    }
};
