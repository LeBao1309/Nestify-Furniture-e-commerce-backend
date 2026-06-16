<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The admin audit list runs `ORDER BY created_at DESC` (AuditLogService::list,
     * via ->latest()), optionally filtered by entity_type. Without these indexes the
     * query does a full sort, which degrades as the table grows.
     *
     * - created_at            → the default, unfiltered "newest first" listing.
     * - (entity_type, created_at) → the filtered-by-entity-type listing.
     * The existing (entity_type, entity_id) index stays for entity lookups.
     */
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->index('created_at', 'audit_logs_created_at_index');
            $table->index(['entity_type', 'created_at'], 'audit_logs_entity_type_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('audit_logs_created_at_index');
            $table->dropIndex('audit_logs_entity_type_created_at_index');
        });
    }
};
