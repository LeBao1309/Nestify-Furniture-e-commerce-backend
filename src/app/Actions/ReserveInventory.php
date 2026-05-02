<?php
namespace App\Actions;
use App\Exceptions\InsufficientStockException;
use Illuminate\Support\Facades\DB;

class ReserveInventory
{
    public function execute(int $variantId, int $quantity): void
    {
        $affected = DB::update(
            'UPDATE product_variants SET reserved_quantity = reserved_quantity + ? WHERE id = ? AND stock_quantity - reserved_quantity >= ?',
            [$quantity, $variantId, $quantity]
        );

        if ($affected === 0) {
            $row = DB::selectOne('SELECT stock_quantity, reserved_quantity FROM product_variants WHERE id = ?', [$variantId]);
            $available = $row ? ($row->stock_quantity - $row->reserved_quantity) : 0;
            throw new InsufficientStockException($variantId, $quantity, $available);
        }
    }
}
