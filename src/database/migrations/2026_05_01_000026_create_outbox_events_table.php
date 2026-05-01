<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('outbox_events', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type');
            $table->unsignedBigInteger('entity_id');
            $table->string('event_type');                          // EventType enum
            $table->string('status')->default('pending');          // OutboxEventStatus
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('processed_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
        // Partial index — only pending/failed rows (processed rows excluded)
        DB::statement("CREATE INDEX outbox_events_worker ON outbox_events (status, created_at) WHERE status IN ('pending', 'failed')");
    }
    public function down(): void { Schema::dropIfExists('outbox_events'); }
};
