<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regression: the admin voucher form sends an explicit min_order_value: null
 * when the field is left blank. The column is default(0) but NOT nullable, so
 * the insert/update used to blow up with a NOT NULL violation (500 on prod).
 * The FormRequests now coerce null → 0.
 */
class VoucherNullMinOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_voucher_with_explicit_null_min_order_value_coerces_to_zero(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin)
            ->postJson('/api/admin/vouchers', [
                'code'               => 'NULLMIN',
                'type'               => 'fixed',
                'value'              => 50000,
                'max_discount'       => null,
                'min_order_value'    => null,   // ← blank field from the UI
                'max_usage_total'    => 100,
                'max_usage_per_user' => 1,
                'starts_at'          => null,
                'expires_at'         => null,
                'status'             => 'active',
            ])
            ->assertCreated();

        $this->assertEquals(0, Voucher::where('code', 'NULLMIN')->value('min_order_value'));
    }

    public function test_updating_voucher_with_explicit_null_min_order_value_coerces_to_zero(): void
    {
        $admin = $this->makeSuperAdmin();
        $voucher = Voucher::create([
            'code'               => 'EDITMIN',
            'type'               => 'fixed',
            'value'              => 50000,
            'min_order_value'    => 200000,
            'max_usage_total'    => 100,
            'max_usage_per_user' => 1,
            'status'             => 'active',
        ]);

        $this->actingAs($admin)
            ->patchJson("/api/admin/vouchers/{$voucher->id}", ['min_order_value' => null])
            ->assertOk();

        $this->assertEquals(0, $voucher->fresh()->min_order_value);
    }

    public function test_partial_update_omitting_min_order_value_keeps_existing(): void
    {
        $admin = $this->makeSuperAdmin();
        $voucher = Voucher::create([
            'code'               => 'KEEPMIN',
            'type'               => 'fixed',
            'value'              => 50000,
            'min_order_value'    => 200000,
            'max_usage_total'    => 100,
            'max_usage_per_user' => 1,
            'status'             => 'active',
        ]);

        $this->actingAs($admin)
            ->patchJson("/api/admin/vouchers/{$voucher->id}", ['status' => 'inactive'])
            ->assertOk();

        $this->assertEquals(200000, $voucher->fresh()->min_order_value);
    }
}
