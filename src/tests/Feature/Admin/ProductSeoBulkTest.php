<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\ProductStatus;
use App\Jobs\GenerateSeoDraftJob;
use App\Models\MediaAsset;
use App\Models\Product;
use App\Models\ProductMedia;
use App\Models\ProductSeoDraft;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\ProductDescriptionGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

/**
 * Bulk SEO generation: batching the right products, staging drafts, and the
 * review actions (apply/dismiss). Gemini is faked — no live calls.
 */
class ProductSeoBulkTest extends TestCase
{
    use RefreshDatabase;

    private function fakeGeminiSuccess(): void
    {
        Http::fake([
            '*:generateContent' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'description' => '<p>Bàn gỗ sồi tối giản.</p><h2>Đặc điểm</h2><ul><li>Gỗ sồi</li></ul>',
                            'meta_title' => 'Bàn gỗ sồi | Nestify',
                            'meta_description' => 'Bàn gỗ sồi tự nhiên, bền đẹp. Mua ngay tại Nestify.',
                            'focus_keyword' => 'bàn gỗ sồi',
                        ]),
                    ]]],
                    'finishReason' => 'STOP',
                ]],
            ]),
        ]);
    }

    public function test_bulk_missing_scope_queues_only_products_missing_seo(): void
    {
        Bus::fake();
        $admin = $this->makeSuperAdmin();

        $missing = Product::factory()->create(['status' => ProductStatus::Active, 'meta_title' => null, 'meta_description' => null]);
        // Fully-tagged product — should be skipped.
        Product::factory()->create(['status' => ProductStatus::Active, 'meta_title' => 'x', 'meta_description' => 'y']);

        $this->actingAs($admin)
            ->postJson('/api/admin/products/seo/bulk', ['scope' => 'missing'])
            ->assertOk()
            ->assertJsonPath('data.queued', 1);

        Bus::assertBatched(fn ($batch) => $batch->jobs->count() === 1
            && $batch->jobs->first()->productId === $missing->id);
    }

    public function test_bulk_missing_scope_skips_products_with_pending_draft(): void
    {
        Bus::fake();
        $admin = $this->makeSuperAdmin();

        $product = Product::factory()->create(['status' => ProductStatus::Active, 'meta_title' => null]);
        ProductSeoDraft::create(['product_id' => $product->id, 'status' => 'pending']);

        $this->actingAs($admin)
            ->postJson('/api/admin/products/seo/bulk', ['scope' => 'missing'])
            ->assertOk()
            ->assertJsonPath('data.queued', 0);

        Bus::assertNothingBatched();
    }

    public function test_bulk_selected_scope_queues_the_given_ids(): void
    {
        Bus::fake();
        $admin = $this->makeSuperAdmin();

        $a = Product::factory()->create(['meta_title' => 'has']);
        $b = Product::factory()->create(['meta_title' => 'has']);

        $this->actingAs($admin)
            ->postJson('/api/admin/products/seo/bulk', ['scope' => 'selected', 'product_ids' => [$a->id, $b->id]])
            ->assertOk()
            ->assertJsonPath('data.queued', 2);

        Bus::assertBatched(fn ($batch) => $batch->jobs->count() === 2);
    }

    public function test_job_stages_a_pending_draft_using_product_media(): void
    {
        $this->fakeGeminiSuccess();

        $product = Product::factory()->create(['name' => 'Bàn gỗ sồi']);
        $asset = MediaAsset::factory()->create([
            'type' => 'image',
            'url' => 'https://res.cloudinary.com/demo/image/upload/ban.jpg',
        ]);
        ProductMedia::create([
            'product_id' => $product->id,
            'media_asset_id' => $asset->id,
            'sort_order' => 0,
        ]);

        (new GenerateSeoDraftJob($product->id))->handle(app(ProductDescriptionGenerator::class));

        $this->assertDatabaseHas('product_seo_drafts', [
            'product_id' => $product->id,
            'status' => 'pending',
            'meta_title' => 'Bàn gỗ sồi | Nestify',
            'focus_keyword' => 'bàn gỗ sồi',
        ]);

        // The product image was fetched and attached as inlineData.
        Http::assertSent(fn ($request) => str_contains($request->url(), 'res.cloudinary.com'));
    }

    public function test_job_omits_dimensions_without_a_confirmed_variant(): void
    {
        $this->fakeGeminiSuccess();
        $product = Product::factory()->create();
        ProductVariant::factory()->for($product)->create([
            'model_scaled_at' => null,
            'width_cm' => 210,
            'height_cm' => 85,
            'depth_cm' => 95,
        ]);

        (new GenerateSeoDraftJob($product->id))->handle(app(ProductDescriptionGenerator::class));

        Http::assertSent(fn ($request) => ! str_contains($this->promptText($request), 'Kích thước thật')
            && ! str_contains($this->promptText($request), 'Các kích thước theo phiên bản'));
    }

    public function test_job_passes_one_confirmed_variant_as_a_universal_dimension_fact(): void
    {
        $this->fakeGeminiSuccess();
        $product = Product::factory()->create();
        ProductVariant::factory()->for($product)->create([
            'model_scaled_at' => now(),
            'width_cm' => 210,
            'height_cm' => 85.5,
            'depth_cm' => 95,
        ]);

        (new GenerateSeoDraftJob($product->id))->handle(app(ProductDescriptionGenerator::class));

        Http::assertSent(fn ($request) => str_contains(
            $this->promptText($request),
            'Kích thước thật: rộng 210cm × cao 85.5cm × sâu 95cm',
        ) && ! str_contains($this->promptText($request), 'Các kích thước theo phiên bản'));
    }

    public function test_job_collapses_multiple_variants_with_the_same_dimensions(): void
    {
        $this->fakeGeminiSuccess();
        $product = Product::factory()->create();
        foreach (['Đỏ', 'Xanh'] as $name) {
            ProductVariant::factory()->for($product)->create([
                'name' => $name,
                'model_scaled_at' => now(),
                'width_cm' => 210,
                'height_cm' => 85,
                'depth_cm' => 95,
            ]);
        }

        (new GenerateSeoDraftJob($product->id))->handle(app(ProductDescriptionGenerator::class));

        Http::assertSent(function ($request) {
            $prompt = $this->promptText($request);

            return substr_count($prompt, 'Kích thước thật: rộng 210cm × cao 85cm × sâu 95cm') === 1
                && ! str_contains($prompt, 'Các kích thước theo phiên bản');
        });
    }

    public function test_job_lists_different_dimension_sets_by_variant_in_id_order(): void
    {
        $this->fakeGeminiSuccess();
        $product = Product::factory()->create();
        ProductVariant::factory()->for($product)->create([
            'name' => 'Bản nhỏ',
            'model_scaled_at' => now(),
            'width_cm' => 180,
            'height_cm' => 75,
            'depth_cm' => 80,
        ]);
        ProductVariant::factory()->for($product)->create([
            'name' => 'Bản lớn màu kem',
            'model_scaled_at' => now(),
            'width_cm' => 220,
            'height_cm' => 90,
            'depth_cm' => 100,
        ]);
        ProductVariant::factory()->for($product)->create([
            'name' => 'Bản lớn màu xanh',
            'model_scaled_at' => now(),
            'width_cm' => 220,
            'height_cm' => 90,
            'depth_cm' => 100,
        ]);

        (new GenerateSeoDraftJob($product->id))->handle(app(ProductDescriptionGenerator::class));

        Http::assertSent(function ($request) {
            $prompt = $this->promptText($request);
            $expected = "Các kích thước theo phiên bản: \n"
                ."- Bản nhỏ: rộng 180cm × cao 75cm × sâu 80cm\n"
                .'- Bản lớn màu kem, Bản lớn màu xanh: rộng 220cm × cao 90cm × sâu 100cm';

            return str_contains($prompt, $expected)
                && ! str_contains($prompt, 'Kích thước thật:');
        });
    }

    public function test_job_omits_partial_variant_while_preserving_confirmed_dimensions(): void
    {
        $this->fakeGeminiSuccess();
        $product = Product::factory()->create();
        ProductVariant::factory()->for($product)->create([
            'name' => 'Thiếu chiều sâu',
            'model_scaled_at' => now(),
            'width_cm' => 999,
            'height_cm' => 999,
            'depth_cm' => null,
        ]);
        ProductVariant::factory()->for($product)->create([
            'name' => 'Đầy đủ',
            'model_scaled_at' => now(),
            'width_cm' => 210,
            'height_cm' => 85,
            'depth_cm' => 95,
        ]);

        (new GenerateSeoDraftJob($product->id))->handle(app(ProductDescriptionGenerator::class));

        Http::assertSent(fn ($request) => str_contains(
            $this->promptText($request),
            'Kích thước thật: rộng 210cm × cao 85cm × sâu 95cm',
        ) && ! str_contains($this->promptText($request), '999'));
    }

    public function test_job_normalizes_equivalent_decimal_dimension_values(): void
    {
        $this->fakeGeminiSuccess();
        $product = Product::factory()->create();
        foreach (['210', '210.0', '210.00'] as $width) {
            ProductVariant::factory()->for($product)->create([
                'model_scaled_at' => now(),
                'width_cm' => $width,
                'height_cm' => '85.00',
                'depth_cm' => '95.0',
            ]);
        }

        (new GenerateSeoDraftJob($product->id))->handle(app(ProductDescriptionGenerator::class));

        Http::assertSent(function ($request) {
            $prompt = $this->promptText($request);

            return substr_count($prompt, 'Kích thước thật: rộng 210cm × cao 85cm × sâu 95cm') === 1
                && ! str_contains($prompt, 'Các kích thước theo phiên bản');
        });
    }

    public function test_job_failure_records_a_failed_draft(): void
    {
        $product = Product::factory()->create();

        (new GenerateSeoDraftJob($product->id))->failed(new RuntimeException('Gemini down'));

        $this->assertDatabaseHas('product_seo_drafts', [
            'product_id' => $product->id,
            'status' => 'failed',
            'error' => 'Gemini down',
        ]);
    }

    public function test_drafts_list_returns_pending_by_default_and_can_filter_failed(): void
    {
        $admin = $this->makeSuperAdmin();
        $p1 = Product::factory()->create(['name' => 'Chờ']);
        $p2 = Product::factory()->create(['name' => 'Lỗi']);
        ProductSeoDraft::create(['product_id' => $p1->id, 'status' => 'pending', 'generated_at' => now()]);
        ProductSeoDraft::create(['product_id' => $p2->id, 'status' => 'failed', 'error' => 'boom', 'generated_at' => now()]);

        $this->actingAs($admin)
            ->getJson('/api/admin/products/seo/drafts')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.product_name', 'Chờ');

        $this->actingAs($admin)
            ->getJson('/api/admin/products/seo/drafts?status=failed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.error', 'boom');
    }

    public function test_apply_copies_non_empty_draft_fields_onto_the_product(): void
    {
        $admin = $this->makeSuperAdmin();
        $product = Product::factory()->create(['meta_title' => null, 'focus_keyword' => 'cũ']);
        ProductSeoDraft::create([
            'product_id' => $product->id,
            'status' => 'pending',
            'meta_title' => 'Tiêu đề mới',
            'meta_description' => 'Mô tả mới',
            'focus_keyword' => '', // empty → must NOT overwrite the existing keyword
        ]);

        $this->actingAs($admin)
            ->postJson("/api/admin/products/{$product->id}/seo/draft/apply")
            ->assertOk()
            ->assertJsonPath('data.status', 'applied');

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'meta_title' => 'Tiêu đề mới',
            'focus_keyword' => 'cũ',
        ]);
        $this->assertDatabaseHas('product_seo_drafts', ['product_id' => $product->id, 'status' => 'applied']);
    }

    public function test_apply_rejects_a_failed_or_dismissed_draft(): void
    {
        $admin = $this->makeSuperAdmin();
        $product = Product::factory()->create(['meta_title' => 'Gốc']);
        ProductSeoDraft::create([
            'product_id' => $product->id,
            'status' => 'failed',
            'meta_title' => 'Không được áp dụng',
        ]);

        $this->actingAs($admin)
            ->postJson("/api/admin/products/{$product->id}/seo/draft/apply")
            ->assertNotFound();
        $this->assertSame('Gốc', $product->fresh()->meta_title);
    }

    public function test_update_edits_the_pending_draft_without_changing_the_product(): void
    {
        $admin = $this->makeSuperAdmin();
        $product = Product::factory()->create([
            'description' => '<p>Nội dung gốc</p>',
            'meta_title' => 'Tiêu đề gốc',
            'meta_description' => 'Mô tả gốc',
            'focus_keyword' => 'từ khóa gốc',
        ]);
        ProductSeoDraft::create([
            'product_id' => $product->id,
            'status' => 'pending',
            'description' => '<p>Bản nháp cũ</p>',
            'meta_title' => 'Tiêu đề nháp cũ',
            'meta_description' => 'Mô tả nháp cũ',
            'focus_keyword' => 'từ khóa nháp cũ',
        ]);

        $payload = [
            'description' => '<p>Bản nháp mới</p><h2>Đặc điểm</h2><ul><li>Tốt</li></ul>',
            'meta_title' => 'Tiêu đề nháp mới',
            'meta_description' => 'Mô tả nháp mới',
            'focus_keyword' => 'từ khóa nháp mới',
        ];

        $this->actingAs($admin)
            ->patchJson("/api/admin/products/{$product->id}/seo/draft", $payload)
            ->assertOk()
            ->assertJsonPath('data.product_id', $product->id)
            ->assertJsonPath('data.meta_title', $payload['meta_title'])
            ->assertJsonStructure(['data' => ['pending_draft_score']]);

        $draft = ProductSeoDraft::where('product_id', $product->id)->firstOrFail();
        $this->assertSame('pending', $draft->status);
        $this->assertSame($payload['description'], $draft->description);
        $this->assertSame($payload['meta_title'], $draft->meta_title);
        $this->assertSame($payload['meta_description'], $draft->meta_description);
        $this->assertSame($payload['focus_keyword'], $draft->focus_keyword);

        $product->refresh();
        $this->assertSame('<p>Nội dung gốc</p>', $product->description);
        $this->assertSame('Tiêu đề gốc', $product->meta_title);
        $this->assertSame('Mô tả gốc', $product->meta_description);
        $this->assertSame('từ khóa gốc', $product->focus_keyword);
    }

    public function test_update_returns_not_found_when_the_product_has_no_draft(): void
    {
        $admin = $this->makeSuperAdmin();
        $product = Product::factory()->create();

        $validPayload = [
            'description' => '<p>Mô tả</p>',
            'meta_title' => 'Tiêu đề',
            'meta_description' => 'Mô tả SEO',
            'focus_keyword' => 'từ khóa',
        ];

        $this->actingAs($admin)
            ->patchJson("/api/admin/products/{$product->id}/seo/draft", $validPayload)
            ->assertNotFound();
    }

    public function test_update_returns_not_found_for_an_applied_draft(): void
    {
        $admin = $this->makeSuperAdmin();
        $product = Product::factory()->create();
        ProductSeoDraft::create(['product_id' => $product->id, 'status' => 'applied']);

        $this->actingAs($admin)
            ->patchJson("/api/admin/products/{$product->id}/seo/draft", [
                'description' => '<p>Mô tả</p>',
                'meta_title' => 'Tiêu đề',
                'meta_description' => 'Mô tả SEO',
                'focus_keyword' => null,
            ])
            ->assertNotFound();
    }

    public function test_update_validates_draft_column_limits(): void
    {
        $admin = $this->makeSuperAdmin();
        $product = Product::factory()->create();
        ProductSeoDraft::create(['product_id' => $product->id, 'status' => 'pending']);

        $this->actingAs($admin)
            ->patchJson("/api/admin/products/{$product->id}/seo/draft", [
                'description' => '<p>Mô tả</p>',
                'meta_title' => str_repeat('a', 256),
                'meta_description' => str_repeat('b', 501),
                'focus_keyword' => null,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('error.details.fields.meta_title.0', 'Tiêu đề SEO không được vượt quá 255 ký tự.')
            ->assertJsonPath('error.details.fields.meta_description.0', 'Mô tả SEO không được vượt quá 500 ký tự.');
    }

    public function test_dismiss_marks_the_draft_dismissed(): void
    {
        $admin = $this->makeSuperAdmin();
        $product = Product::factory()->create();
        ProductSeoDraft::create(['product_id' => $product->id, 'status' => 'pending']);

        $this->actingAs($admin)
            ->postJson("/api/admin/products/{$product->id}/seo/draft/dismiss")
            ->assertOk()
            ->assertJsonPath('data.status', 'dismissed');

        $this->assertDatabaseHas('product_seo_drafts', ['product_id' => $product->id, 'status' => 'dismissed']);
    }

    public function test_bulk_requires_manage_products_permission(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)
            ->postJson('/api/admin/products/seo/bulk', ['scope' => 'missing'])
            ->assertForbidden();
    }

    private function promptText($request): string
    {
        return $request->data()['contents'][0]['parts'][0]['text'] ?? '';
    }
}
