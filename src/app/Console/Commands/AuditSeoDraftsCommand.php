<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Audit command: detect any incomplete SEO drafts (with null/empty required fields).
 * Run BEFORE the cleanup migration to inspect what will be affected.
 *
 * Usage:
 *   php artisan seo:audit-drafts
 */
class AuditSeoDraftsCommand extends Command
{
    protected $signature = 'seo:audit-drafts';
    protected $description = 'Detect incomplete SEO drafts with null/empty required fields';

    public function handle(): int
    {
        $this->info('Auditing SEO drafts for incomplete data...');

        $requiredFields = ['meta_title', 'meta_description', 'description', 'focus_keyword'];

        // Find all incomplete drafts
        $drafts = DB::table('product_seo_drafts')
            ->select('id', 'product_id', 'status', 'created_at', 'meta_title', 'meta_description', 'description', 'focus_keyword')
            ->where(function ($q) use ($requiredFields) {
                foreach ($requiredFields as $field) {
                    $q->orWhereNull($field)
                        ->orWhere($field, '');
                }
            })
            ->orderBy('status')
            ->orderBy('created_at', 'desc')
            ->get();

        if ($drafts->isEmpty()) {
            $this->success('✓ No incomplete drafts found.');
            return 0;
        }

        $this->warn("⚠️ Found {$drafts->count()} incomplete draft(s):\n");

        $byStatus = $drafts->groupBy('status');

        foreach ($byStatus as $status => $group) {
            $this->line("<fg=yellow>Status: {$status}</> ({$group->count()})</>");

            foreach ($group as $draft) {
                $missingFields = [];
                foreach ($requiredFields as $field) {
                    if (empty($draft->{$field})) {
                        $missingFields[] = $field;
                    }
                }

                $this->line("  • ID {$draft->id} (product_id={$draft->product_id}): missing " . implode(', ', $missingFields));
            }

            $this->line('');
        }

        $this->info('To fix, run: php artisan migrate (will execute cleanup migration)');

        return 0;
    }
}

