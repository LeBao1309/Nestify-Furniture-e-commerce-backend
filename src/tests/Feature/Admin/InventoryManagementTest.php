<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class InventoryManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_adjustment_requires_reason_and_writes_an_idempotent_ledger_entry(): void
    {
        $admin = $this->makeSuperAdmin();
        $variant = ProductVariant::factory()->create([
            'stock_quantity' => 10,
            'reserved_quantity' => 2,
        ]);
        $payload = [
            'quantity_delta' => 3,
            'reason' => 'Kiểm kê kho tuần 34',
            'idempotency_key' => 'inventory-count-34-'.$variant->id,
        ];

        $this->actingAs($admin)->postJson("/api/admin/variants/{$variant->id}/stock-adjustments", $payload)
            ->assertOk()
            ->assertJsonPath('data.stock_quantity', 13)
            ->assertJsonPath('data.reserved_quantity', 2)
            ->assertJsonPath('data.available_stock', 11);

        $this->actingAs($admin)->postJson("/api/admin/variants/{$variant->id}/stock-adjustments", $payload)
            ->assertOk()
            ->assertJsonPath('data.stock_quantity', 13);

        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseHas('stock_movements', [
            'variant_id' => $variant->id,
            'actor_id' => $admin->id,
            'type' => 'adjustment',
            'quantity_delta' => 3,
            'stock_before' => 10,
            'stock_after' => 13,
            'reason' => 'Kiểm kê kho tuần 34',
        ]);
    }

    public function test_adjustment_cannot_reduce_stock_below_reserved_quantity(): void
    {
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10, 'reserved_quantity' => 4]);

        $this->actingAs($this->makeSuperAdmin())
            ->postJson("/api/admin/variants/{$variant->id}/stock-adjustments", [
                'quantity_delta' => -7,
                'reason' => 'Kiểm kê phát hiện thiếu',
                'idempotency_key' => 'unsafe-adjustment-'.$variant->id,
            ])
            ->assertUnprocessable();

        $this->assertDatabaseHas('product_variants', ['id' => $variant->id, 'stock_quantity' => 10]);
    }

    public function test_admin_can_query_movement_history_and_low_stock(): void
    {
        $low = ProductVariant::factory()->create(['stock_quantity' => 6, 'reserved_quantity' => 2]);
        ProductVariant::factory()->create(['stock_quantity' => 20, 'reserved_quantity' => 1]);
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin)->postJson("/api/admin/variants/{$low->id}/stock-adjustments", [
            'quantity_delta' => 1,
            'reason' => 'Bổ sung một sản phẩm trưng bày',
            'idempotency_key' => 'display-return-'.$low->id,
        ])->assertOk();

        $this->actingAs($admin)->getJson("/api/admin/variants/{$low->id}/stock-movements")
            ->assertOk()
            ->assertJsonPath('data.data.0.type', 'adjustment');

        $this->actingAs($admin)->getJson('/api/admin/inventory/low-stock?threshold=5')
            ->assertOk()
            ->assertJsonPath('data.0.id', $low->id)
            ->assertJsonPath('threshold', 5);
    }
}
