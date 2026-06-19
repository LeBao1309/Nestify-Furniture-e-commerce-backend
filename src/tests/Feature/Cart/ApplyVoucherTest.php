<?php

declare(strict_types=1);

namespace Tests\Feature\Cart;

use App\Models\ProductVariant;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ApplyVoucherTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function createCartWithItem(User $user, float $price = 500000): void
    {
        $variant = ProductVariant::factory()->create([
            'price'          => $price,
            'stock_quantity' => 10,
        ]);

        $this->actingAs($user)->postJson('/api/cart/items', [
            'variant_id' => $variant->id,
            'quantity'   => 1,
        ]);
    }

    // ─── Authentication ──────────────────────────────────────────────────────

    public function test_guest_cannot_apply_voucher(): void
    {
        $this->postJson('/api/cart/apply-voucher', ['code' => 'TEST'])
            ->assertUnauthorized();
    }

    // ─── Happy Path ──────────────────────────────────────────────────────────

    public function test_user_can_apply_fixed_voucher(): void
    {
        $user    = User::factory()->verified()->create();
        $voucher = Voucher::factory()->create(['value' => 50000, 'min_order_value' => 0]);

        $this->createCartWithItem($user, 500000);

        $this->actingAs($user)
            ->postJson('/api/cart/apply-voucher', ['code' => $voucher->code])
            ->assertOk()
            ->assertJsonStructure(['data' => ['voucher_id', 'discount_amount']])
            ->assertJsonPath('data.discount_amount', 50000.0);
    }

    public function test_user_can_apply_percentage_voucher(): void
    {
        $user    = User::factory()->verified()->create();
        $voucher = Voucher::factory()->percentage()->create([
            'value'        => 20,
            'max_discount' => 200000,
        ]);

        $this->createCartWithItem($user, 500000);

        $this->actingAs($user)
            ->postJson('/api/cart/apply-voucher', ['code' => $voucher->code])
            ->assertOk()
            ->assertJsonPath('data.discount_amount', 100000.0); // 20% of 500000 = 100000
    }

    // ─── Business Rules ──────────────────────────────────────────────────────

    public function test_apply_voucher_fails_with_invalid_code(): void
    {
        $user = User::factory()->verified()->create();
        $this->createCartWithItem($user);

        $this->actingAs($user)
            ->postJson('/api/cart/apply-voucher', ['code' => 'INVALID-CODE-XYZ'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'VOUCHER_NOT_APPLICABLE');
    }

    public function test_apply_voucher_fails_when_exhausted(): void
    {
        $user    = User::factory()->verified()->create();
        $voucher = Voucher::factory()->exhausted()->create();

        $this->createCartWithItem($user);

        $this->actingAs($user)
            ->postJson('/api/cart/apply-voucher', ['code' => $voucher->code])
            ->assertStatus(409);
    }

    public function test_apply_voucher_fails_below_min_order_value(): void
    {
        $user    = User::factory()->verified()->create();
        $voucher = Voucher::factory()->create(['min_order_value' => 1000000]);

        $this->createCartWithItem($user, 500000); // Below 1,000,000

        $this->actingAs($user)
            ->postJson('/api/cart/apply-voucher', ['code' => $voucher->code])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'VOUCHER_NOT_APPLICABLE');
    }

    public function test_apply_voucher_fails_when_expired(): void
    {
        $user    = User::factory()->verified()->create();
        $voucher = Voucher::factory()->expired()->create();

        $this->createCartWithItem($user);

        $this->actingAs($user)
            ->postJson('/api/cart/apply-voucher', ['code' => $voucher->code])
            ->assertStatus(409);
    }

    // ─── Validation ──────────────────────────────────────────────────────────

    public function test_validation_fails_without_code(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/cart/apply-voucher', [])
            ->assertUnprocessable();
    }

    public function test_validation_fails_with_code_too_long(): void
    {
        $user = User::factory()->verified()->create();

        $this->actingAs($user)
            ->postJson('/api/cart/apply-voucher', ['code' => str_repeat('A', 51)])
            ->assertUnprocessable();
    }
}
