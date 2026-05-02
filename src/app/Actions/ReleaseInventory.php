<?php
namespace App\Actions;
use Illuminate\Support\Facades\DB;

class ReleaseInventory
{
    public function execute(int $variantId, int $quantity): void
    {
        DB::update(
            'UPDATE product_variants SET reserved_quantity = GREATEST(0, reserved_quantity - ?) WHERE id = ?',
            [$quantity, $variantId]
        );
    }
}
