<?php
namespace App\Actions;
use Illuminate\Support\Facades\DB;

class ReleaseInventory
{
    public function execute(int $variantId, int $quantity): void
    {
        DB::update(
            'UPDATE product_variants
             SET reserved_quantity = CASE WHEN reserved_quantity < ? THEN 0 ELSE reserved_quantity - ? END
             WHERE id = ?',
            [$quantity, $quantity, $variantId]
        );
    }
}
