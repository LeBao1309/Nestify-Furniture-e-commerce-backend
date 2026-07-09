<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\ProductStatus;
use App\Jobs\GenerateSeoDraftJob;
use App\Models\MediaAsset;
use App\Models\Product;
use App\Models\ProductMedia;
use App\Models\ProductSeoDraft;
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
}
