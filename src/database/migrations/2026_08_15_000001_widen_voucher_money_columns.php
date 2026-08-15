<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->decimal('value', 12, 2)->change();
            $table->decimal('max_discount', 12, 2)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Intentionally irreversible: narrowing either column can fail or lose
        // valid multi-million voucher amounts created after this migration.
    }
};
