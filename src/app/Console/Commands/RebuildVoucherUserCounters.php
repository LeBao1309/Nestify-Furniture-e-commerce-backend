<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RebuildVoucherUserCounters extends Command
{
    protected $signature = 'commerce:rebuild-voucher-user-counters';
    protected $description = 'Rebuild per-user voucher counters from authoritative voucher usage rows';

    public function handle(): int
    {
        $changed = DB::transaction(function (): int {
            $changed = DB::table('voucher_user_counters')->where('used_count', '!=', 0)->update(['used_count' => 0, 'updated_at' => now()]);
            $rows = DB::table('voucher_usages')->selectRaw('voucher_id, user_id, COUNT(*) AS used_count')->groupBy('voucher_id', 'user_id')->get();
            foreach ($rows as $row) {
                DB::table('voucher_user_counters')->updateOrInsert(
                    ['voucher_id' => $row->voucher_id, 'user_id' => $row->user_id],
                    ['used_count' => $row->used_count, 'updated_at' => now(), 'created_at' => now()],
                );
            }
            return $changed + $rows->count();
        }, 3);
        $this->info("Reconciled {$changed} voucher counter row(s) from voucher usages.");
        return self::SUCCESS;
    }
}
