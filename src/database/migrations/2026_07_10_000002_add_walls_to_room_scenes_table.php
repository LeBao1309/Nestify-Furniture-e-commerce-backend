<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('room_scenes', function (Blueprint $table) {
            if (! Schema::hasColumn('room_scenes', 'wall_back')) {
                $table->boolean('wall_back')->default(true);
            }
            if (! Schema::hasColumn('room_scenes', 'wall_left')) {
                $table->boolean('wall_left')->default(true);
            }
            if (! Schema::hasColumn('room_scenes', 'wall_right')) {
                $table->boolean('wall_right')->default(true);
            }
        });
    }

    public function down(): void
    {
        Schema::table('room_scenes', function (Blueprint $table) {
            foreach (['wall_back', 'wall_left', 'wall_right'] as $col) {
                if (Schema::hasColumn('room_scenes', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
