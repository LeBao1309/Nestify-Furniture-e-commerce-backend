<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VariantOptionsTest extends TestCase
{
    use RefreshDatabase;

    private array $options = [
        ['name' => 'Màu sắc', 'type' => 'color', 'values' => [
            ['label' => 'Đỏ', 'hex' => '#C0392B'], ['label' => 'Xanh', 'hex' => '#2E5FCC'],
        ]],
        ['name' => 'Kích thước', 'type' => 'text', 'values' => [
            ['label' => 'S'], ['label' => 'M'],
        ]],
    ];

    public function test_update_persists_and_returns_variant_options(): void
    {
        $admin   = $this->makeSuperAdmin();
        $product = Product::factory()->create();

        $this->actingAs($admin)
            ->patchJson("/api/admin/products/{$product->id}", ['variant_options' => $this->options])
            ->assertOk()
            ->assertJsonPath('data.variant_options.0.name', 'Màu sắc')
            ->assertJsonPath('data.variant_options.0.values.0.hex', '#C0392B');

        // assertEquals (không assertSame): Postgres jsonb chuẩn hoá lại THỨ TỰ key trong object
        // (key ngắn trước → 'hex' đứng trước 'label'). Thứ tự key JSON là vô nghĩa về ngữ nghĩa;
        // chỉ cần khớp key/value, không cần khớp thứ tự key.
        $this->assertEquals($this->options, $product->fresh()->variant_options);
    }

    public function test_rejects_color_option_without_hex(): void
    {
        $admin   = $this->makeSuperAdmin();
        $product = Product::factory()->create();

        $this->actingAs($admin)
            ->patchJson("/api/admin/products/{$product->id}", ['variant_options' => [
                ['name' => 'Màu sắc', 'type' => 'color', 'values' => [['label' => 'Đỏ']]],
            ]])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_accepts_valid_variant_options(): void
    {
        $admin   = $this->makeSuperAdmin();
        $product = Product::factory()->create();

        $this->actingAs($admin)
            ->patchJson("/api/admin/products/{$product->id}", ['variant_options' => $this->options])
            ->assertOk();
    }

    public function test_malformed_variant_options_element_returns_422_not_500(): void
    {
        $admin   = $this->makeSuperAdmin();
        $product = Product::factory()->create();

        $this->actingAs($admin)
            ->patchJson("/api/admin/products/{$product->id}", ['variant_options' => ['foo']])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_variant_name_is_derived_from_attributes_in_option_order(): void
    {
        $admin   = $this->makeSuperAdmin();
        $product = Product::factory()->create(['variant_options' => $this->options]);

        $this->actingAs($admin)
            ->postJson("/api/admin/products/{$product->id}/variants", [
                'attributes'     => ['Kích thước' => 'S', 'Màu sắc' => 'Đỏ'], // cố tình sai thứ tự
                'price'          => 1000,
                'stock_quantity' => 5,
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Đỏ / S'); // theo thứ tự option, không theo thứ tự gửi lên
    }

    public function test_variant_attributes_must_match_defined_options(): void
    {
        $admin   = $this->makeSuperAdmin();
        $product = Product::factory()->create(['variant_options' => $this->options]);

        $this->actingAs($admin)
            ->postJson("/api/admin/products/{$product->id}/variants", [
                'attributes'     => ['Màu sắc' => 'Tím', 'Kích thước' => 'S'], // 'Tím' không có
                'price'          => 1000,
                'stock_quantity' => 5,
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_bulk_creates_missing_combinations_and_skips_existing(): void
    {
        $admin   = $this->makeSuperAdmin();
        $product = Product::factory()->create(['variant_options' => $this->options]);

        // Đã có sẵn 1 tổ hợp Đỏ/S
        $this->actingAs($admin)->postJson("/api/admin/products/{$product->id}/variants", [
            'attributes' => ['Màu sắc' => 'Đỏ', 'Kích thước' => 'S'], 'price' => 1000, 'stock_quantity' => 1,
        ])->assertCreated();

        // Bulk gửi cả 4 tổ hợp (Đỏ/S, Đỏ/M, Xanh/S, Xanh/M)
        $payload = ['variants' => []];
        foreach (['Đỏ', 'Xanh'] as $color) {
            foreach (['S', 'M'] as $size) {
                $payload['variants'][] = [
                    'attributes' => ['Màu sắc' => $color, 'Kích thước' => $size],
                    'price' => 2000, 'stock_quantity' => 3,
                ];
            }
        }

        $this->actingAs($admin)
            ->postJson("/api/admin/products/{$product->id}/variants/bulk", $payload)
            ->assertCreated()
            ->assertJsonCount(4, 'data');

        // Tổng đúng 4 (không nhân đôi Đỏ/S)
        $this->assertCount(4, $product->fresh()->variants);
        // Đỏ/S giữ giá cũ 1000 (skip), không bị ghi đè 2000
        $this->assertDatabaseHas('product_variants', ['name' => 'Đỏ / S', 'price' => 1000]);
    }
}
