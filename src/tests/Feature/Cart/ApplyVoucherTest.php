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
            ->assertJsonStructure(['data' => ['voucher_id', 'discount_amount', 'final_total']])
            ->assertJsonPath('data.discount_amount', 50000.0)
            ->assertJsonPath('data.final_total', 450000.0);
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

    public function test_user_sees_only_vouchers_applicable_to_current_cart(): void
    {
        $user = User::factory()->verified()->create();
        $applicable = Voucher::factory()->create(['code' => 'WELCOME', 'value' => 50000, 'min_order_value' => 0]);
        Voucher::factory()->create(['code' => 'TOO-MUCH', 'min_order_value' => 1000000]);
        Voucher::factory()->exhausted()->create(['code' => 'GONE']);
        Voucher::factory()->expired()->create(['code' => 'OLD']);
        $this->createCartWithItem($user, 500000);

        $this->actingAs($user)
            ->getJson('/api/cart/available-vouchers')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', $applicable->code)
            ->assertJsonPath('data.0.discount_amount', 50000.0)
            ->assertJsonPath('data.0.final_total', 450000.0);
    }

    public function test_available_vouchers_are_ranked_by_real_savings_for_the_current_cart(): void
    {
        $user = User::factory()->verified()->create();
        Voucher::factory()->create([
            'code' => 'SAVE-LESS', 'value' => 20000, 'min_order_value' => 0,
            'max_usage_total' => 10, 'current_usage' => 3,
        ]);
        Voucher::factory()->create([
            'code' => 'SAVE-MORE', 'value' => 75000, 'min_order_value' => 0,
            'max_usage_total' => 20, 'current_usage' => 5,
        ]);
        $this->createCartWithItem($user, 500000);

        $this->actingAs($user)
            ->getJson('/api/cart/available-vouchers')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'SAVE-MORE')
            ->assertJsonPath('data.0.discount_amount', 75000.0)
            ->assertJsonPath('data.0.final_total', 425000.0)
            ->assertJsonPath('data.0.remaining_usage', 15)
            ->assertJsonPath('data.0.is_best_value', true)
            ->assertJsonPath('data.1.is_best_value', false);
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
