<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voucher_user_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voucher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('used_count')->default(0);
            $table->timestampsTz();
            $table->unique(['voucher_id', 'user_id'], 'voucher_user_counters_voucher_user_unique');
        });

        DB::table('voucher_usages')
            ->selectRaw('voucher_id, user_id, COUNT(*) AS used_count')
            ->groupBy('voucher_id', 'user_id')
            ->orderBy('voucher_id')
            ->chunk(200, function ($rows): void {
                $now = now();
                foreach ($rows as $row) {
                    DB::table('voucher_user_counters')->insertOrIgnore([
                        'voucher_id' => $row->voucher_id,
                        'user_id' => $row->user_id,
                        'used_count' => $row->used_count,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('voucher_user_counters');
    }
};
