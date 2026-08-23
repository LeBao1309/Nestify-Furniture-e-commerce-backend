<?php

namespace Tests\Feature\Promotion;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScheduledSaleVoucherWalletTest extends TestCase
{
    use RefreshDatabase;

    public function test_cart_uses_server_sale_window_and_reprices_after_expiry(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $variant = ProductVariant::factory()->create([
            'price' => 1000000, 'sale_price' => 800000,
            'sale_starts_at' => now()->subMinute(), 'sale_ends_at' => now()->addMinute(),
            'stock_quantity' => 5,
        ]);

        $this->actingAs($user)->postJson('/api/cart/items', ['variant_id' => $variant->id, 'quantity' => 1])
            ->assertOk()->assertJsonPath('data.items.0.unit_price_snapshot', 800000.0);

        $variant->update(['sale_ends_at' => now()->subSecond()]);
        $this->actingAs($user)->getJson('/api/cart')->assertOk()
            ->assertJsonPath('data.items.0.unit_price_snapshot', 1000000.0)
            ->assertJsonPath('data.items.0.variant.is_on_sale', false);
    }

    public function test_catalog_filters_and_sorts_by_active_sale_price_only(): void
    {
        $activeSale = ProductVariant::factory()->create([
            'price' => 2000000, 'sale_price' => 700000,
            'sale_starts_at' => now()->subMinute(), 'sale_ends_at' => now()->addHour(),
        ]);
        $regular = ProductVariant::factory()->create(['price' => 900000]);
        ProductVariant::factory()->create([
            'price' => 1600000, 'sale_price' => 100000,
            'sale_starts_at' => now()->addHour(), 'sale_ends_at' => now()->addHours(2),
        ]);

        $response = $this->getJson('/api/products?sort=base_price&filter[price_max]=800000')
            ->assertOk();

        $ids = collect($response->json('data'))->pluck('id');
        $this->assertSame([$activeSale->product_id], $ids->all());
        $this->assertFalse($ids->contains($regular->product_id));
        $response->assertJsonPath('data.0.base_price', 700000);
    }

    public function test_customer_claims_public_voucher_idempotently_and_sees_it_in_wallet(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $voucher = Voucher::factory()->create([
            'is_public' => true, 'claim_required' => true, 'starts_at' => now()->subMinute(),
            'expires_at' => now()->addDay(), 'max_usage_total' => 10,
        ]);

        $this->getJson('/api/voucher-campaigns')->assertOk()->assertJsonPath('data.0.code', $voucher->code);
        $this->actingAs($user)->postJson("/api/voucher-campaigns/{$voucher->id}/claim")->assertOk();
        $this->actingAs($user)->postJson("/api/voucher-campaigns/{$voucher->id}/claim")->assertOk();
        $this->assertDatabaseCount('user_vouchers', 1);
        $this->actingAs($user)->getJson('/api/me/vouchers')->assertOk()
            ->assertJsonPath('data.0.voucher.code', $voucher->code);
    }

    public function test_admin_can_schedule_sale_and_invalid_price_or_window_is_rejected(): void
    {
        $admin = $this->makeSuperAdmin();
        $variant = ProductVariant::factory()->create(['price' => 1000000]);

        $this->actingAs($admin)->patchJson("/api/admin/variants/{$variant->id}", [
            'sale_price' => 750000,
            'sale_starts_at' => now()->addHour()->toISOString(),
            'sale_ends_at' => now()->addHours(2)->toISOString(),
        ])->assertOk()->assertJsonPath('data.configured_sale_price', 750000);

        $this->actingAs($admin)->patchJson("/api/admin/variants/{$variant->id}", ['price' => 700000])
            ->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['fields' => ['sale_price']]]]);

        $this->actingAs($admin)->patchJson("/api/admin/variants/{$variant->id}", [
            'sale_starts_at' => now()->addHours(3)->toISOString(),
        ])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['fields' => ['sale_ends_at']]]]);
    }

    public function test_claim_required_voucher_must_be_in_wallet_and_sale_stacking_is_explicit(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $variant = ProductVariant::factory()->create([
            'price' => 1000000, 'sale_price' => 800000, 'sale_starts_at' => now()->subMinute(),
            'sale_ends_at' => now()->addDay(), 'stock_quantity' => 5,
        ]);
        $cart = Cart::create(['user_id' => $user->id]);
        CartItem::create(['cart_id' => $cart->id, 'variant_id' => $variant->id, 'quantity' => 1, 'unit_price_snapshot' => 800000]);
        $voucher = Voucher::factory()->create([
            'value' => 50000, 'min_order_value' => 0, 'is_public' => true,
            'claim_required' => true, 'stack_with_sale' => false,
        ]);

        $this->actingAs($user)->postJson('/api/cart/apply-voucher', ['code' => $voucher->code])->assertStatus(409);
        $this->actingAs($user)->postJson("/api/voucher-campaigns/{$voucher->id}/claim")->assertOk();
        $this->actingAs($user)->postJson('/api/cart/apply-voucher', ['code' => $voucher->code])->assertStatus(409);

        $voucher->update(['stack_with_sale' => true]);
        $this->actingAs($user)->postJson('/api/cart/apply-voucher', ['code' => $voucher->code])
            ->assertOk()->assertJsonPath('data.discount_amount', 50000.0);
    }

    public function test_staff_cannot_claim_purchase_voucher(): void
    {
        $voucher = Voucher::factory()->create(['is_public' => true, 'claim_required' => true]);
        $this->actingAs($this->makeSuperAdmin())
            ->postJson("/api/voucher-campaigns/{$voucher->id}/claim")->assertForbidden();
    }
}
