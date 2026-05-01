<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('room_scene_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_scene_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            // Transform: position, rotation, scale
            $table->decimal('pos_x', 10, 4)->default(0);
            $table->decimal('pos_y', 10, 4)->default(0);
            $table->decimal('pos_z', 10, 4)->default(0);
            $table->decimal('rot_x', 10, 4)->default(0);
            $table->decimal('rot_y', 10, 4)->default(0);
            $table->decimal('rot_z', 10, 4)->default(0);
            $table->decimal('scale_x', 10, 4)->default(1);
            $table->decimal('scale_y', 10, 4)->default(1);
            $table->decimal('scale_z', 10, 4)->default(1);
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('room_scene_items'); }
};
