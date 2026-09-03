<?php

declare(strict_types=1);

namespace Tests\Feature\Order;

use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CreateOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->withHeader('Idempotency-Key', 'create-order-default-test-key');
    }

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_create_order(): void
    {
        $this->postJson('/api/orders', ['address_id' => 1, 'source' => 'cart'])
            ->assertUnauthorized();
    }

    public function test_staff_cannot_create_order(): void
    {
        $staff = $this->makeSuperAdmin(User::factory()->verified()->create());
        $address = Address::factory()->create(['user_id' => $staff->id]);
        $variant = ProductVariant::factory()->create(['price' => 500000, 'stock_quantity' => 10]);

        $cart = Cart::create(['user_id' => $staff->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => 1,
            'unit_price_snapshot' => $variant->price,
        ]);

        $this->actingAs($staff)
            ->postJson('/api/orders', ['address_id' => $address->id, 'source' => 'cart'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'STAFF_CANNOT_PURCHASE');

        $this->assertDatabaseMissing('orders', ['user_id' => $staff->id]);
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_create_order_from_cart(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);
        $variant = ProductVariant::factory()->create([
            'price' => 500000,
            'stock_quantity' => 10,
        ]);

        // Add item to cart
        $cart = Cart::create(['user_id' => $user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => 2,
            'unit_price_snapshot' => $variant->price,
        ]);

        $this->actingAs($user)
            ->postJson('/api/orders', [
                'address_id' => $address->id,
                'source' => 'cart',
            ])
            ->assertCreated()
            ->assertJsonStructure([
                'data' => ['id', 'status', 'subtotal', 'discount_amount', 'total', 'items', 'shipping_address', 'created_at'],
            ])
            ->assertJsonPath('data.status', 'pending_confirmation')
            ->assertJsonPath('data.total', 1000000);

        $this->assertDatabaseHas('orders', [
            'user_id' => $user->id,
            'status' => 'pending_confirmation',
            'total' => '1000000.00',
        ]);

        // Cart should be cleared after checkout
        $this->assertDatabaseMissing('cart_items', ['cart_id' => $cart->id]);
    }

    public function test_fully_discounted_payos_order_is_marked_paid_without_opening_gateway(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);
        $variant = ProductVariant::factory()->create([
            'price' => 500000,
            'stock_quantity' => 10,
            'reserved_quantity' => 0,
        ]);
        $voucher = Voucher::factory()->create([
            'code' => 'FREE-ORDER',
            'value' => 500000,
        ]);

        $cart = Cart::create(['user_id' => $user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => 1,
            'unit_price_snapshot' => $variant->price,
        ]);

        $response = $this->actingAs($user)
            ->postJson('/api/orders', [
                'address_id' => $address->id,
                'source' => 'cart',
                'payment_method' => 'payos',
                'voucher_code' => $voucher->code,
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending_confirmation')
            ->assertJsonPath('data.total', 0);

        $this->assertDatabaseHas('orders', [
            'id' => $response->json('data.id'),
            'status' => 'pending_confirmation',
            'total' => '0.00',
        ]);
        $this->assertDatabaseHas('product_variants', [
            'id' => $variant->id,
            'stock_quantity' => 10,
            'reserved_quantity' => 1,
        ]);
        $this->assertDatabaseHas('payments', [
            'order_id' => $response->json('data.id'),
            'gateway' => 'payos',
            'status' => 'paid',
            'amount' => '0.00',
            'paid_amount' => '0.00',
        ]);
        $this->assertNotNull(Payment::query()->where('order_id', $response->json('data.id'))->value('paid_at'));

        $this->actingAs($this->makeSuperAdmin())
            ->patchJson("/api/admin/orders/{$response->json('data.id')}/status", ['status' => 'processing'])
            ->assertOk();
        $this->assertDatabaseHas('product_variants', [
            'id' => $variant->id,
            'stock_quantity' => 9,
            'reserved_quantity' => 0,
        ]);
    }

    public function test_fully_discounted_cod_order_stays_pending_for_zero_value_collection(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);
        $variant = ProductVariant::factory()->create([
            'price' => 500000,
            'stock_quantity' => 10,
            'reserved_quantity' => 0,
        ]);
        $voucher = Voucher::factory()->create([
            'code' => 'FREE-COD-ORDER',
            'value' => 500000,
        ]);

        $cart = Cart::create(['user_id' => $user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => 1,
            'unit_price_snapshot' => $variant->price,
        ]);

        $response = $this->actingAs($user)
            ->postJson('/api/orders', [
                'address_id' => $address->id,
                'source' => 'cart',
                'payment_method' => 'cod',
                'voucher_code' => $voucher->code,
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending_confirmation')
            ->assertJsonPath('data.total', 0);

        $this->assertDatabaseHas('payments', [
            'order_id' => $response->json('data.id'),
            'gateway' => 'cod',
            'status' => 'pending',
            'amount' => '0.00',
            'paid_amount' => '0.00',
        ]);
    }

    public function test_order_gets_a_human_friendly_order_number(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);
        $variant = ProductVariant::factory()->create(['price' => 500000, 'stock_quantity' => 10]);

        $cart = Cart::create(['user_id' => $user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => 1,
            'unit_price_snapshot' => $variant->price,
        ]);

        $response = $this->actingAs($user)
            ->postJson('/api/orders', ['address_id' => $address->id, 'source' => 'cart'])
            ->assertCreated();

        $orderNumber = $response->json('data.order_number');
        $this->assertMatchesRegularExpression('/^NES-\d{6}-\d{4,}$/', $orderNumber);
        $this->assertDatabaseHas('orders', ['id' => $response->json('data.id'), 'order_number' => $orderNumber]);
    }

    public function test_order_creates_variant_snapshot(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);
        $variant = ProductVariant::factory()->create([
            'price' => 300000,
            'stock_quantity' => 5,
        ]);

        $cart = Cart::create(['user_id' => $user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => 1,
            'unit_price_snapshot' => $variant->price,
        ]);

        $response = $this->actingAs($user)
            ->postJson('/api/orders', ['address_id' => $address->id, 'source' => 'cart'])
            ->assertCreated();

        // Order items should have variant snapshot
        $this->assertNotEmpty($response->json('data.items.0.variant_snapshot'));
        $this->assertEquals($variant->sku, $response->json('data.items.0.variant_snapshot.sku'));
    }

    public function test_order_creates_shipping_address_snapshot(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create([
            'user_id' => $user->id,
            'recipient_name' => 'Nguyen Van A',
            'city' => 'Hồ Chí Minh',
        ]);
        $variant = ProductVariant::factory()->create(['stock_quantity' => 5, 'price' => 100000]);

        $cart = Cart::create(['user_id' => $user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => 1,
            'unit_price_snapshot' => $variant->price,
        ]);

        $response = $this->actingAs($user)
            ->postJson('/api/orders', ['address_id' => $address->id, 'source' => 'cart'])
            ->assertCreated();

        $this->assertDatabaseHas('order_shipping_addresses', [
            'recipient_name' => 'Nguyen Van A',
            'city' => 'Hồ Chí Minh',
        ]);
    }

    public function test_order_reserves_inventory(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);
        $variant = ProductVariant::factory()->create([
            'stock_quantity' => 10,
            'reserved_quantity' => 0,
            'price' => 200000,
        ]);

        $cart = Cart::create(['user_id' => $user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => 3,
            'unit_price_snapshot' => $variant->price,
        ]);

        $this->actingAs($user)
            ->postJson('/api/orders', ['address_id' => $address->id, 'source' => 'cart'])
            ->assertCreated();

        // Reserved quantity should be incremented
        $this->assertDatabaseHas('product_variants', [
            'id' => $variant->id,
            'reserved_quantity' => 3,
        ]);
    }

    public function test_same_idempotency_key_and_payload_replays_the_existing_order_once(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);
        $variant = ProductVariant::factory()->create([
            'stock_quantity' => 10,
            'reserved_quantity' => 0,
            'price' => 200000,
        ]);

        $cart = Cart::create(['user_id' => $user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => 2,
            'unit_price_snapshot' => $variant->price,
        ]);

        $payload = [
            'address_id' => $address->id,
            'source' => 'cart',
            'payment_method' => 'payos',
        ];

        $first = $this->actingAs($user)
            ->withHeader('Idempotency-Key', 'checkout-attempt-1')
            ->postJson('/api/orders', $payload)
            ->assertCreated();

        $second = $this->actingAs($user)
            ->withHeader('Idempotency-Key', 'checkout-attempt-1')
            ->postJson('/api/orders', $payload)
            ->assertCreated();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('order_items', 1);
        $this->assertDatabaseMissing('cart_items', ['cart_id' => $cart->id]);
        $this->assertDatabaseHas('product_variants', [
            'id' => $variant->id,
            'stock_quantity' => 10,
            'reserved_quantity' => 2,
        ]);
    }

    public function test_same_idempotency_key_with_different_payload_is_rejected(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);
        $variant = ProductVariant::factory()->create([
            'stock_quantity' => 10,
            'reserved_quantity' => 0,
            'price' => 200000,
        ]);

        $cart = Cart::create(['user_id' => $user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => 2,
            'unit_price_snapshot' => $variant->price,
        ]);

        $first = $this->actingAs($user)
            ->withHeader('Idempotency-Key', 'checkout-attempt-2')
            ->postJson('/api/orders', [
                'address_id' => $address->id,
                'source' => 'cart',
                'payment_method' => 'payos',
            ])
            ->assertCreated();

        $this->actingAs($user)
            ->withHeader('Idempotency-Key', 'checkout-attempt-2')
            ->postJson('/api/orders', [
                'address_id' => $address->id,
                'source' => 'cart',
                'payment_method' => 'cod',
            ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'DUPLICATE_IDEMPOTENCY_KEY')
            ->assertJsonPath('error.details.order_id', $first->json('data.id'));

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseHas('product_variants', [
            'id' => $variant->id,
            'stock_quantity' => 10,
            'reserved_quantity' => 2,
        ]);
    }

    // ─── Business Rules ──────────────────────────────────────────────────────

    public function test_order_fails_with_empty_cart(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->postJson('/api/orders', ['address_id' => $address->id, 'source' => 'cart'])
            ->assertStatus(422);
    }

    public function test_order_fails_with_insufficient_stock(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);
        $variant = ProductVariant::factory()->outOfStock()->create(['price' => 100000]);

        $cart = Cart::create(['user_id' => $user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => 1,
            'unit_price_snapshot' => $variant->price,
        ]);

        $this->actingAs($user)
            ->postJson('/api/orders', ['address_id' => $address->id, 'source' => 'cart'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'INSUFFICIENT_STOCK');
    }

    public function test_order_fails_with_address_of_another_user(): void
    {
        $user = User::factory()->verified()->create();
        $otherUser = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $otherUser->id]);
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10, 'price' => 100000]);

        $cart = Cart::create(['user_id' => $user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => 1,
            'unit_price_snapshot' => $variant->price,
        ]);

        $this->actingAs($user)
            ->postJson('/api/orders', ['address_id' => $address->id, 'source' => 'cart'])
            ->assertNotFound();
    }

    // ─── Validation ──────────────────────────────────────────────────────────

    public function test_validation_fails_without_address_id(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/orders', ['source' => 'cart'])
            ->assertUnprocessable();
    }

    public function test_validation_fails_without_source(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->postJson('/api/orders', ['address_id' => $address->id])
            ->assertUnprocessable();
    }

    public function test_validation_fails_with_invalid_source(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->postJson('/api/orders', ['address_id' => $address->id, 'source' => 'invalid'])
            ->assertUnprocessable();
    }

    public function test_validation_fails_with_invalid_payment_method(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)
            ->postJson('/api/orders', [
                'address_id' => $address->id,
                'source' => 'cart',
                'payment_method' => 'bitcoin',
            ])
            ->assertUnprocessable();
    }

    public function test_validation_fails_with_an_overlong_idempotency_key(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->withHeader('Idempotency-Key', str_repeat('x', 129))
            ->postJson('/api/orders', [
                'address_id' => $address->id,
                'source' => 'cart',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonPath('error.details.fields.idempotency_key.0', 'Khóa chống trùng không được quá 128 ký tự.');
    }

    // ─── Payment method ──────────────────────────────────────────────────────

    public function test_default_payment_method_is_payos(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);
        $variant = ProductVariant::factory()->create(['stock_quantity' => 5, 'price' => 100000]);

        $cart = Cart::create(['user_id' => $user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => 1,
            'unit_price_snapshot' => $variant->price,
        ]);

        $this->actingAs($user)
            ->postJson('/api/orders', ['address_id' => $address->id, 'source' => 'cart'])
            ->assertCreated()
            ->assertJsonPath('data.payment_method', 'payos')
            ->assertJsonPath('data.status', 'pending_confirmation');
    }

    public function test_cod_order_waits_for_confirmation_and_reserves_inventory(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);
        $variant = ProductVariant::factory()->create([
            'stock_quantity' => 10,
            'reserved_quantity' => 0,
            'price' => 200000,
        ]);

        $cart = Cart::create(['user_id' => $user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => 2,
            'unit_price_snapshot' => $variant->price,
        ]);

        $response = $this->actingAs($user)
            ->postJson('/api/orders', [
                'address_id' => $address->id,
                'source' => 'cart',
                'payment_method' => 'cod',
            ])
            ->assertCreated()
            ->assertJsonPath('data.payment_method', 'cod')
            ->assertJsonPath('data.status', 'pending_confirmation');

        // COD reserves at placement; confirmation is the commit boundary.
        $this->assertDatabaseHas('product_variants', [
            'id' => $variant->id,
            'stock_quantity' => 10,
            'reserved_quantity' => 2,
        ]);

        $payment = Payment::query()->where('order_id', $response->json('data.id'))->sole();
        $this->assertSame('cod', $payment->gateway);
        $this->assertSame('pending', $payment->status->value);
        $this->assertSame('400000.00', $payment->amount);
        $this->assertSame('0.00', $payment->paid_amount);
        $this->assertNull($payment->gateway_transaction_id);
    }

    // ─── Response Shape ──────────────────────────────────────────────────────

    public function test_checkout_rejects_a_variant_deactivated_after_it_was_added_and_preserves_cart(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);
        $variant = ProductVariant::factory()->create(['stock_quantity' => 5, 'price' => 100000, 'is_active' => false]);
        $cart = Cart::create(['user_id' => $user->id]);
        CartItem::create(['cart_id' => $cart->id, 'variant_id' => $variant->id, 'quantity' => 1, 'unit_price_snapshot' => 100000]);

        $this->actingAs($user)->postJson('/api/orders', ['address_id' => $address->id, 'source' => 'cart'])
            ->assertConflict()->assertJsonPath('error.code', 'INACTIVE_VARIANT');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseHas('cart_items', ['cart_id' => $cart->id, 'variant_id' => $variant->id]);
        $this->assertSame(0, $variant->fresh()->reserved_quantity);
    }

    public function test_create_order_does_not_leak_internal_fields(): void
    {
        $user = User::factory()->verified()->create();
        $address = Address::factory()->create(['user_id' => $user->id]);
        $variant = ProductVariant::factory()->create(['stock_quantity' => 5, 'price' => 100000]);

        $cart = Cart::create(['user_id' => $user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'variant_id' => $variant->id,
            'quantity' => 1,
            'unit_price_snapshot' => $variant->price,
        ]);

        $this->actingAs($user)
            ->postJson('/api/orders', ['address_id' => $address->id, 'source' => 'cart'])
            ->assertCreated()
            ->assertJsonMissingPath('data.user_id')
            ->assertJsonMissingPath('data.voucher_id')
            ->assertJsonMissingPath('data.idempotency_key')
            ->assertJsonMissingPath('data.idempotency_fingerprint')
            ->assertJsonMissingPath('data.payment_url')
            ->assertJsonMissingPath('data.payment_session_expires_at');
    }
}
