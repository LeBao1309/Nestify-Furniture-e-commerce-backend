<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('product_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('url');
            $table->string('type')->default('image'); // MediaType enum
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('alt_text')->nullable();
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('product_media'); }
};
