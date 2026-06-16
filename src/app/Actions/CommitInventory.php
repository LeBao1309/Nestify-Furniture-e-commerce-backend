<?php

declare(strict_types=1);

namespace App\Actions;

use Illuminate\Support\Facades\DB;

/**
 * Commit a previously-reserved quantity once payment succeeds: the goods leave
 * stock for good, so we decrement BOTH stock_quantity (physical on-hand) and
 * reserved_quantity (the hold placed at checkout). Without this, reserved_quantity
 * would grow forever for paid orders and available_stock (stock - reserved) would
 * shrink to zero, falsely marking products out of stock.
 *
 * Clamped with GREATEST/CASE so a malformed state can never push either column
 * negative. Atomic single-statement UPDATE → safe under concurrency.
 */
class CommitInventory
{
    public function execute(int $variantId, int $quantity): void
    {
        DB::update(
            'UPDATE product_variants
             SET stock_quantity    = CASE WHEN stock_quantity    < ? THEN 0 ELSE stock_quantity    - ? END,
                 reserved_quantity = CASE WHEN reserved_quantity < ? THEN 0 ELSE reserved_quantity - ? END
             WHERE id = ?',
            [$quantity, $quantity, $quantity, $quantity, $variantId]
        );
    }
}
