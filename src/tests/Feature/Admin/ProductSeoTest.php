<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * SEO metadata persistence + validation, and the AI description draft endpoint
 * (POST /api/admin/products/ai/description). Gemini is faked — no live calls.
 */
class ProductSeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_update_persists_and_returns_seo_fields(): void
    {
        $admin = $this->makeSuperAdmin();
        $product = Product::factory()->create();

        $this->actingAs($admin)
            ->patchJson("/api/admin/products/{$product->id}", [
                'description' => '<p>Mô tả <strong>SEO</strong></p>',
                'meta_title' => 'Sofa da bò Ý 3 chỗ cao cấp | Nestify',
                'meta_description' => 'Sofa da bò Ý 3 chỗ khung gỗ sồi, bảo hành 5 năm. Mua ngay tại Nestify.',
                'focus_keyword' => 'sofa da bò',
            ])
            ->assertOk()
            ->assertJsonPath('data.meta_title', 'Sofa da bò Ý 3 chỗ cao cấp | Nestify')
            ->assertJsonPath('data.focus_keyword', 'sofa da bò');

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'focus_keyword' => 'sofa da bò',
        ]);
    }

    public function test_meta_title_over_limit_is_rejected(): void
    {
        $admin = $this->makeSuperAdmin();
        $product = Product::factory()->create();

        $this->actingAs($admin)
            ->patchJson("/api/admin/products/{$product->id}", [
                'meta_title' => str_repeat('a', 71),
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['meta_title']]]]);
    }

    public function test_ai_description_endpoint_returns_draft(): void
    {
        $admin = $this->makeSuperAdmin();

        Http::fake([
            '*generativelanguage*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'description' => '<p>Sofa da bò Ý sang trọng.</p><h2>Đặc điểm</h2><ul><li>Khung gỗ sồi</li></ul>',
                            'meta_title' => 'Sofa da bò Ý 3 chỗ | Nestify',
                            'meta_description' => 'Sofa da bò Ý 3 chỗ khung gỗ sồi. Mua ngay tại Nestify.',
                            'focus_keyword' => 'sofa da bò',
                        ]),
                    ]]],
                ]],
            ], 200),
        ]);

        $this->actingAs($admin)
            ->postJson('/api/admin/products/ai/description', [
                'name' => 'Sofa da bò Ý 3 chỗ',
                'category' => 'Sofa',
                'keyword' => 'sofa da bò',
            ])
            ->assertOk()
            ->assertJsonPath('data.focus_keyword', 'sofa da bò')
            ->assertJsonPath('data.meta_title', 'Sofa da bò Ý 3 chỗ | Nestify')
            ->assertJsonStructure(['data' => ['description', 'meta_title', 'meta_description', 'focus_keyword']]);
    }

    public function test_ai_description_requires_name(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin)
            ->postJson('/api/admin/products/ai/description', ['category' => 'Sofa'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['name']]]]);
    }

    public function test_ai_description_returns_503_when_gemini_fails(): void
    {
        $admin = $this->makeSuperAdmin();

        Http::fake([
            '*generativelanguage*' => Http::response(['error' => ['message' => 'boom']], 500),
        ]);

        $this->actingAs($admin)
            ->postJson('/api/admin/products/ai/description', ['name' => 'Sofa da bò Ý 3 chỗ'])
            ->assertStatus(503)
            ->assertJsonPath('error.code', 'AI_SERVICE_UNAVAILABLE');
    }
}
