<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('stock_movements', 'reference')) {
            Schema::table('stock_movements', function (Blueprint $table): void {
                $table->string('reference', 100)->nullable()->after('reason')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('stock_movements', 'reference')) {
            Schema::table('stock_movements', function (Blueprint $table): void {
                $table->dropIndex(['reference']);
                $table->dropColumn('reference');
            });
        }
    }
};
