<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cleanup: After introducing validation that all 4 SEO fields must be non-empty,
 * this migration handles any existing product_seo_drafts rows that have null fields
 * from earlier code that allowed partial AI generation.
 *
 * Strategy:
 * 1. Find drafts with ANY null/empty field among (meta_title, meta_description, description, focus_keyword)
 * 2. If status=pending: mark as failed (will show in admin "Lỗi" tab to retry)
 * 3. If status=applied/dismissed: delete (no longer useful; admin should regenerate if needed)
 * 4. Log count for audit trail
 *
 * Idempotent: checking for null-ness is deterministic, safe to run multiple times.
 */
return new class extends Migration
{
    public function up(): void
    {
        $requiredFields = ['meta_title', 'meta_description', 'description', 'focus_keyword'];

        // Find all drafts that have at least one null/empty required field
        $query = DB::table('product_seo_drafts')
            ->where(function ($q) use ($requiredFields) {
                foreach ($requiredFields as $field) {
                    $q->orWhereNull($field)
                        ->orWhere($field, '');
                }
            });

        $count = $query->count();

        if ($count === 0) {
            // No action needed; log and exit
            echo "\n✓ No incomplete drafts found. Migration skipped.\n";
            return;
        }

        echo "\n⚠️ Found {$count} draft(s) with null/empty required fields. Cleaning up...\n";

        // Move pending drafts to failed status (admin sees them in "Lỗi" tab and can regenerate)
        $pendingCount = DB::table('product_seo_drafts')
            ->where('status', 'pending')
            ->where(function ($q) use ($requiredFields) {
                foreach ($requiredFields as $field) {
                    $q->orWhereNull($field)
                        ->orWhere($field, '');
                }
            })
            ->update([
                'status' => 'failed',
                'error' => 'Incomplete draft from pre-validation code: missing required field(s). Please regenerate.',
                'updated_at' => now(),
            ]);

        echo "  → Moved {$pendingCount} pending draft(s) to failed status\n";

        // Delete applied/dismissed drafts (they've either been used or discarded already)
        $deletedCount = DB::table('product_seo_drafts')
            ->whereIn('status', ['applied', 'dismissed'])
            ->where(function ($q) use ($requiredFields) {
                foreach ($requiredFields as $field) {
                    $q->orWhereNull($field)
                        ->orWhere($field, '');
                }
            })
            ->delete();

        echo "  → Deleted {$deletedCount} applied/dismissed draft(s)\n";

        echo "\n✓ Cleanup complete. Admin should regenerate failed drafts if needed.\n";
    }

    public function down(): void
    {
        // Cannot reliably restore deleted rows; migration is one-way.
        // If needed, restore from backup.
        echo "⚠️ This migration cannot be reversed. Restore from database backup if needed.\n";
    }
};

