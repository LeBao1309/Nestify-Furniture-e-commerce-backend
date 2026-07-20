<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Address;
use App\Models\Cart;
use App\Models\Order;

class SnapshotOrderData
{
    /**
     * Snapshot variant data + shipping address into the order.
     *
     * Order items capture variant info at time of purchase — immutable after creation.
     * Shipping address is copied from user's address — independent of future address changes.
     */
    public function execute(Order $order, Cart $cart, int $addressId): void
    {
        // Eager load variant.product to avoid N+1 inside the loop
        $cart->loadMissing('items.variant.product.media.asset', 'items.roomScene');

        foreach ($cart->items as $item) {
            $variant = $item->variant;

            $order->items()->create([
                'variant_id'       => $item->variant_id,
                'room_scene_id'    => $item->room_scene_id,
                'room_snapshot'    => $item->roomScene ? [
                    'id' => $item->roomScene->id,
                    'name' => $item->roomScene->name,
                    'preview_url' => $item->roomScene->preview_url,
                ] : null,
                'variant_snapshot' => [
                    'product_name'  => $variant->product->name,
                    'product_slug'  => $variant->product->slug,
                    'thumbnail'     => $variant->product->media->first()?->asset?->url,
                    'sku'           => $variant->sku,
                    'name'          => $variant->name,
                    'attributes'    => $variant->attributes,
                    'price'         => (float) $variant->price,
                ],
                'quantity'   => $item->quantity,
                'unit_price' => $item->unit_price_snapshot,
            ]);
        }

        // Snapshot shipping address — decoupled from user's address table
        $address = Address::findOrFail($addressId);

        $order->shippingAddress()->create([
            'recipient_name' => $address->recipient_name,
            'phone'          => $address->phone,
            'address_line1'  => $address->address_line1,
            'address_line2'  => $address->address_line2,
            'city'           => $address->city,
            'province'       => $address->province,
            'postal_code'    => $address->postal_code,
        ]);
    }
}
