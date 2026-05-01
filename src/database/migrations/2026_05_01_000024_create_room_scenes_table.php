<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('room_scenes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('width', 8, 2);
            $table->decimal('depth', 8, 2);
            $table->decimal('height', 8, 2);
            $table->string('share_token')->unique()->nullable();
            $table->boolean('is_public')->default(false);
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('room_scenes'); }
};
