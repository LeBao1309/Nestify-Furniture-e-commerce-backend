<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type');
            $table->integer('quantity_delta');
            $table->unsignedInteger('stock_before');
            $table->unsignedInteger('stock_after');
            $table->unsignedInteger('reserved_before');
            $table->unsignedInteger('reserved_after');
            $table->string('reason')->nullable();
            $table->string('idempotency_key');
            $table->timestamps();
            $table->unique(['variant_id', 'idempotency_key']);
            $table->index(['order_id', 'type']);
        });

        DB::table('product_variants')->orderBy('id')->chunkById(500, function ($variants): void {
            $now = now();
            $rows = $variants->map(fn ($variant) => [
                'variant_id' => $variant->id,
                'order_id' => null,
                'actor_id' => null,
                'type' => 'opening_balance',
                'quantity_delta' => $variant->stock_quantity,
                'stock_before' => 0,
                'stock_after' => $variant->stock_quantity,
                'reserved_before' => $variant->reserved_quantity,
                'reserved_after' => $variant->reserved_quantity,
                'reason' => 'commerce_core_opening_balance',
                'idempotency_key' => "variant:{$variant->id}:opening_balance",
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();
            DB::table('stock_movements')->insertOrIgnore($rows);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
