<?php

declare(strict_types=1);

namespace Tests\Feature\Order;

use App\Actions\SnapshotOrderData;
use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\RoomScene;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoomOrderEvidenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_room_link_and_snapshot_survive_checkout_snapshot(): void
    {
        $user = User::factory()->create();
        $room = RoomScene::factory()->create(['user_id' => $user->id, 'name' => 'Phòng khách']);
        $variant = ProductVariant::factory()->create();
        $cart = Cart::create(['user_id' => $user->id]);
        CartItem::create(['cart_id' => $cart->id, 'variant_id' => $variant->id, 'room_scene_id' => $room->id, 'quantity' => 1, 'unit_price_snapshot' => $variant->price]);
        $order = Order::factory()->create(['user_id' => $user->id]);
        $address = Address::factory()->create(['user_id' => $user->id]);

        app(SnapshotOrderData::class)->execute($order, $cart, $address->id);
        $item = $order->items()->firstOrFail();
        $this->assertSame($room->id, $item->room_scene_id);
        $this->assertSame('Phòng khách', $item->room_snapshot['name']);
    }
}
