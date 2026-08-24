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
            'operation' => 'inventory_gain',
            'quantity_delta' => 3,
            'reference' => 'KK-T34-2026',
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
            'type' => 'inventory_gain',
            'quantity_delta' => 3,
            'stock_before' => 10,
            'stock_after' => 13,
            'reason' => 'Kiểm kê kho tuần 34',
            'reference' => 'KK-T34-2026',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'inventory.adjusted',
            'entity_type' => 'product_variant',
            'entity_id' => $variant->id,
        ]);
    }

    public function test_adjustment_cannot_reduce_stock_below_reserved_quantity(): void
    {
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10, 'reserved_quantity' => 4]);

        $this->actingAs($this->makeSuperAdmin())
            ->postJson("/api/admin/variants/{$variant->id}/stock-adjustments", [
                'operation' => 'inventory_loss',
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
            'operation' => 'stock_in',
            'quantity_delta' => 1,
            'reference' => 'PN-2026-034',
            'reason' => 'Bổ sung một sản phẩm trưng bày',
            'idempotency_key' => 'display-return-'.$low->id,
        ])->assertOk();

        $this->actingAs($admin)->getJson("/api/admin/variants/{$low->id}/stock-movements")
            ->assertOk()
            ->assertJsonPath('data.data.0.type', 'stock_in')
            ->assertJsonPath('data.data.0.reference', 'PN-2026-034');

        $this->actingAs($admin)->getJson('/api/admin/inventory/low-stock?threshold=5')
            ->assertOk()
            ->assertJsonPath('data.0.id', $low->id)
            ->assertJsonPath('threshold', 5);
    }

    public function test_manual_stock_operation_rejects_a_conflicting_quantity_direction(): void
    {
        $variant = ProductVariant::factory()->create(['stock_quantity' => 10, 'reserved_quantity' => 0]);

        $this->actingAs($this->makeSuperAdmin())
            ->postJson("/api/admin/variants/{$variant->id}/stock-adjustments", [
                'operation' => 'stock_out',
                'quantity_delta' => 2,
                'reason' => 'Xuất hàng trưng bày',
                'idempotency_key' => 'wrong-direction-'.$variant->id,
            ])
            ->assertUnprocessable();

        $this->assertDatabaseHas('product_variants', ['id' => $variant->id, 'stock_quantity' => 10]);
    }

    public function test_admin_can_search_all_variants_not_only_low_stock(): void
    {
        $variant = ProductVariant::factory()->create(['sku' => 'SOFA-HIGH-99', 'stock_quantity' => 99, 'reserved_quantity' => 0]);

        $this->actingAs($this->makeSuperAdmin())
            ->getJson('/api/admin/inventory/variants?q=HIGH-99')
            ->assertOk()
            ->assertJsonPath('data.0.id', $variant->id)
            ->assertJsonPath('data.0.available_stock', 99);
    }

    public function test_inventory_workbench_paginates_the_replenishment_queue_in_short_pages(): void
    {
        ProductVariant::factory()->count(13)->create([
            'stock_quantity' => 3,
            'reserved_quantity' => 0,
        ]);

        $this->actingAs($this->makeSuperAdmin())
            ->getJson('/api/admin/inventory/variants?low_stock_only=1&threshold=5&page=1')
            ->assertOk()
            ->assertJsonCount(12, 'data')
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.total', 13);
    }

    public function test_admin_can_filter_paginated_movements_and_export_the_same_ledger(): void
    {
        $admin = $this->makeSuperAdmin();
        $variant = ProductVariant::factory()->create(['sku' => 'LEDGER-01', 'stock_quantity' => 10]);
        $this->actingAs($admin)->postJson("/api/admin/variants/{$variant->id}/stock-adjustments", [
            'operation' => 'stock_in', 'quantity_delta' => 2, 'reference' => 'PN-FILTER-01',
            'reason' => 'Nhập hàng kiểm thử', 'idempotency_key' => 'filter-'.$variant->id,
        ])->assertOk();

        $params = 'type=stock_in&reference=FILTER&actor='.urlencode($admin->name);
        $this->actingAs($admin)->getJson("/api/admin/variants/{$variant->id}/stock-movements?{$params}")
            ->assertOk()->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.reference', 'PN-FILTER-01');

        $response = $this->actingAs($admin)->get("/api/admin/variants/{$variant->id}/stock-movements/export?{$params}");
        $response->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('PN-FILTER-01', $response->streamedContent());
    }
}
