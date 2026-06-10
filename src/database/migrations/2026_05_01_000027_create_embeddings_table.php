<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('embeddings', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type');
            $table->unsignedBigInteger('entity_id');
            $table->unsignedSmallInteger('chunk_index')->default(0);
            $table->text('content');
            $table->string('model_version');
            $table->timestamps();
            $table->unique(['entity_type', 'entity_id', 'chunk_index']);
        });

        // Only add vector column and HNSW index on PostgreSQL
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE embeddings ADD COLUMN embedding vector(1536)');
            DB::statement('CREATE INDEX embeddings_hnsw ON embeddings USING hnsw (embedding vector_cosine_ops)');
        }
    }
    public function down(): void { Schema::dropIfExists('embeddings'); }
};
