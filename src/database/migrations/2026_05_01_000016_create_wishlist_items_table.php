<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('wishlist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wishlist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->boolean('notify_on_restock')->default(true);
            $table->timestamp('added_at')->useCurrent();
            $table->timestamps();
            $table->unique(['wishlist_id', 'variant_id']);
        });
    }
    public function down(): void { Schema::dropIfExists('wishlist_items'); }
};
