<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columns = [
            'color_accuracy' => fn (Blueprint $table) => $table->string('color_accuracy')->nullable(),
            'size_fit' => fn (Blueprint $table) => $table->string('size_fit')->nullable(),
            'material_quality' => fn (Blueprint $table) => $table->unsignedTinyInteger('material_quality')->nullable(),
            'delivery_experience' => fn (Blueprint $table) => $table->unsignedTinyInteger('delivery_experience')->nullable(),
            'usage_duration' => fn (Blueprint $table) => $table->string('usage_duration')->nullable(),
            'moderation_flags' => fn (Blueprint $table) => $table->json('moderation_flags')->nullable(),
        ];

        foreach ($columns as $name => $addColumn) {
            if (! Schema::hasColumn('reviews', $name)) {
                Schema::table('reviews', $addColumn);
            }
        }
    }

    public function down(): void
    {
        foreach (['color_accuracy', 'size_fit', 'material_quality', 'delivery_experience', 'usage_duration', 'moderation_flags'] as $column) {
            if (Schema::hasColumn('reviews', $column)) {
                Schema::table('reviews', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
