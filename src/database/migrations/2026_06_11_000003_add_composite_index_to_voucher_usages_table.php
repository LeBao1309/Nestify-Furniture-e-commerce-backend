<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('voucher_usages', function (Blueprint $table) {
            $table->index(['voucher_id', 'user_id'], 'voucher_usages_voucher_id_user_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('voucher_usages', function (Blueprint $table) {
            $table->dropIndex('voucher_usages_voucher_id_user_id_index');
        });
    }
};
