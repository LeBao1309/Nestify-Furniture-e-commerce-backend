<?php

declare(strict_types=1);

namespace App\Actions;

use Illuminate\Support\Facades\DB;

/**
 * Return sold goods to physical stock when a PAID order is cancelled/refunded.
 *
 * A paid order has already had its stock committed (stock_quantity decremented,
 * reservation cleared by {@see CommitInventory}). Cancelling it must add the units
 * back to stock_quantity — unlike {@see ReleaseInventory}, which only unwinds a
 * still-held reservation on a never-paid order. Atomic single-statement UPDATE.
 */
class RestockInventory
{
    public function execute(int $variantId, int $quantity): void
    {
        DB::update(
            'UPDATE product_variants SET stock_quantity = stock_quantity + ? WHERE id = ?',
            [$quantity, $variantId]
        );
    }
}
