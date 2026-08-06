<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('room_scenes', 'obstacles')) {
            Schema::table('room_scenes', fn (Blueprint $table) => $table->json('obstacles')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('room_scenes', 'obstacles')) {
            Schema::table('room_scenes', fn (Blueprint $table) => $table->dropColumn('obstacles'));
        }
    }
};
