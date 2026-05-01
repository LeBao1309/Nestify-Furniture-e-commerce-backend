<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->string('entity_type')->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->jsonb('old_values')->nullable();
            $table->jsonb('new_values')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE audit_logs ADD COLUMN ip_address inet');
        DB::statement('CREATE INDEX audit_logs_entity ON audit_logs (entity_type, entity_id)');
    }
    public function down(): void { Schema::dropIfExists('audit_logs'); }
};
