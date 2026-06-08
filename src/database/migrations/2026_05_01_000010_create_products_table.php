<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->jsonb('attributes')->default('{}');
            $table->string('status')->default('active'); // ProductStatus
            $table->timestamps();
        });

        // PostgreSQL-specific indexes and columns
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE INDEX products_attributes_gin ON products USING GIN (attributes)');
            // Generated tsvector for full-text search
            DB::statement("ALTER TABLE products ADD COLUMN search_vector tsvector GENERATED ALWAYS AS (to_tsvector('simple', coalesce(name,'') || ' ' || coalesce(description,''))) STORED");
            DB::statement('CREATE INDEX products_search_vector_gin ON products USING GIN (search_vector)');
        }
    }
    public function down(): void { Schema::dropIfExists('products'); }
};
