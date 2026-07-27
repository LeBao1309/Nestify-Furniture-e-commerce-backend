<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('room_scenes', 'room_type')) {
            Schema::table('room_scenes', function (Blueprint $table): void {
                $table->string('room_type', 32)->default('other')->after('description')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('room_scenes', 'room_type')) {
            Schema::table('room_scenes', function (Blueprint $table): void {
                $table->dropColumn('room_type');
            });
        }
    }
};
