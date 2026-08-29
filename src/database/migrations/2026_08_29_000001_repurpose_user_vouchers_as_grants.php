<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('user_vouchers', 'granted_at')) {
            Schema::table('user_vouchers', fn (Blueprint $table) => $table->timestamp('granted_at')->nullable()->after('claimed_at'));
        }
        if (! Schema::hasColumn('user_vouchers', 'source')) {
            Schema::table('user_vouchers', fn (Blueprint $table) => $table->string('source', 20)->default('legacy_claim')->after('granted_at'));
        }

        DB::table('user_vouchers')->whereNull('granted_at')->update([
            'granted_at' => DB::raw('claimed_at'),
        ]);
    }

    public function down(): void
    {
        $columns = array_values(array_filter(
            ['granted_at', 'source'],
            fn (string $column) => Schema::hasColumn('user_vouchers', $column),
        ));
        if ($columns !== []) {
            Schema::table('user_vouchers', fn (Blueprint $table) => $table->dropColumn($columns));
        }
    }
};
