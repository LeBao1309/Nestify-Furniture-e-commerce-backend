<?php

declare(strict_types=1);

namespace Tests\Feature\Order;

use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class VoucherUsageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    /** Build a cart for $user with one variant priced at $unitPrice × $qty. */
    private function seedCart(User $user, int $unitPrice = 500000, int $qty = 1): void
    {
        $variant = ProductVariant::factory()->create(['price' => $unitPrice, 'stock_quantity' => 50]);
        // carts.user_id is unique and the row survives checkout (only items are cleared),
        // so reuse it when seeding a second cart for the same user.
        $cart = Cart::firstOrCreate(['user_id' => $user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => $qty,
            'unit_price_snapshot' => $unitPrice,
        ]);
    }

    private function placeOrder(User $user, Address $address, string $voucherCode)
    {
        return $this->actingAs($user)->withHeader('Idempotency-Key', 'voucher-test-'.str()->uuid())->postJson('/api/orders', [
            'address_id' => $address->id,
            'voucher_code' => $voucherCode,
            'source' => 'cart',
        ]);
    }

    public function test_cart_preview_does_not_consume_voucher_usage(): void
    {
        $user = User::factory()->verified()->create();
        $voucher = Voucher::factory()->create(['value' => 50000, 'min_order_value' => 0]);
        $this->seedCart($user);

        $this->actingAs($user)
            ->postJson('/api/cart/apply-voucher', ['code' => $voucher->code])
            ->assertOk();

        // Preview must not burn a use.
        $this->assertSame(0, $voucher->fresh()->current_usage);
        $this->assertDatabaseCount('voucher_usages', 0);
    }

    public function test_creating_an_order_consumes_the_voucher_once(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);
        $voucher = Voucher::factory()->create(['value' => 50000, 'min_order_value' => 0]);
        $this->seedCart($user);

        $this->placeOrder($user, $address, $voucher->code)->assertCreated();

        $this->assertSame(1, $voucher->fresh()->current_usage);
        $this->assertDatabaseHas('voucher_usages', [
            'voucher_id' => $voucher->id,
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseHas('orders', [
            'voucher_id' => $voucher->id,
            'voucher_code' => $voucher->code,
        ]);
    }

    public function test_per_user_limit_is_enforced(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);
        $voucher = Voucher::factory()->create([
            'value' => 50000,
            'min_order_value' => 0,
            'max_usage_per_user' => 1,
            'max_usage_total' => 100,
        ]);

        $this->seedCart($user);
        $this->placeOrder($user, $address, $voucher->code)->assertCreated();

        // Second order by the same user with the same voucher must be rejected.
        $this->seedCart($user);
        $this->placeOrder($user, $address, $voucher->code)
            ->assertJsonPath('error.code', 'VOUCHER_NOT_APPLICABLE');

        $this->assertSame(1, $voucher->fresh()->current_usage);
        $this->assertDatabaseCount('voucher_usages', 1);
    }

    public function test_cancelling_an_order_refunds_the_voucher_usage(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);
        $voucher = Voucher::factory()->create(['value' => 50000, 'min_order_value' => 0]);
        $this->seedCart($user);

        $orderId = $this->placeOrder($user, $address, $voucher->code)
            ->assertCreated()
            ->json('data.id');

        $this->assertSame(1, $voucher->fresh()->current_usage);

        $this->actingAs($user)->postJson("/api/orders/{$orderId}/cancel")->assertOk();

        $this->assertSame(0, $voucher->fresh()->current_usage);
        $this->assertDatabaseMissing('voucher_usages', ['order_id' => $orderId]);
    }
}
