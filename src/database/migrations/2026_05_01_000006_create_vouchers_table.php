<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('type');                              // VoucherType enum
            $table->decimal('value', 8, 2);
            $table->decimal('max_discount', 8, 2)->nullable();  // cap for percentage
            $table->decimal('min_order_value', 12, 2)->default(0);
            $table->unsignedInteger('max_usage_total');
            $table->unsignedInteger('current_usage')->default(0);
            $table->unsignedInteger('max_usage_per_user')->default(1);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('vouchers'); }
};
