<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('room_scenes', function (Blueprint $table) {
            if (! Schema::hasColumn('room_scenes', 'preview_url')) {
                $table->text('preview_url')->nullable()->after('is_public');
            }
            if (! Schema::hasColumn('room_scenes', 'preview_public_id')) {
                $table->string('preview_public_id')->nullable()->after('preview_url');
            }
        });
    }

    public function down(): void
    {
        Schema::table('room_scenes', function (Blueprint $table) {
            foreach (['preview_url', 'preview_public_id'] as $col) {
                if (Schema::hasColumn('room_scenes', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
