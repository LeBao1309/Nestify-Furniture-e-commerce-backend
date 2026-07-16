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
            '*:generateContent' => Http::response([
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
            '*:generateContent' => Http::response(['error' => ['message' => 'boom']], 500),
        ]);

        $this->actingAs($admin)
            ->postJson('/api/admin/products/ai/description', ['name' => 'Sofa da bò Ý 3 chỗ'])
            ->assertStatus(503)
            ->assertJsonPath('error.code', 'AI_SERVICE_UNAVAILABLE');
    }

    /**
     * gemini-2.5-flash enables "thinking" by default and those tokens count against
     * maxOutputTokens — with the old 1200 cap the JSON draft was truncated mid-string
     * → malformed payload → 503. The request must turn thinking off and leave ample
     * room for the actual output.
     */
    public function test_ai_description_disables_thinking_and_requests_ample_output(): void
    {
        $admin = $this->makeSuperAdmin();

        Http::fake([
            '*:generateContent' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'description' => '<p>Kệ tivi gỗ sồi.</p>',
                            'meta_title' => 'Kệ tivi gỗ sồi | Nestify',
                            'meta_description' => 'Kệ tivi gỗ sồi tự nhiên. Mua ngay tại Nestify.',
                            'focus_keyword' => 'kệ tivi',
                        ]),
                    ]]],
                ]],
            ], 200),
        ]);

        $this->actingAs($admin)
            ->postJson('/api/admin/products/ai/description', ['name' => 'Kệ tivi gỗ sồi'])
            ->assertOk();

        Http::assertSent(function ($request) {
            $config = $request->data()['generationConfig'] ?? [];

            return ($config['thinkingConfig']['thinkingBudget'] ?? null) === 0
                && ($config['maxOutputTokens'] ?? 0) >= 2048;
        });
    }

    public function test_prompt_v2_composes_each_policy_once_in_authority_order_and_preserves_contract(): void
    {
        $admin = $this->makeSuperAdmin();

        Http::fake([
            '*:generateContent' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'description' => '<p>Sofa vải linen.</p><h2>Thông tin</h2><ul><li>Rộng 210 cm</li></ul>',
                            'meta_title' => 'Sofa vải linen cao cấp | Nestify',
                            'meta_description' => 'Khám phá sofa vải linen với kích thước rõ ràng tại Nestify.',
                            'focus_keyword' => 'sofa vải linen',
                        ]),
                    ]]],
                ]],
            ], 200),
        ]);

        $this->actingAs($admin)
            ->postJson('/api/admin/products/ai/description', [
                'name' => 'Sofa Aurora',
                'category' => 'Ghế sofa',
                'keyword' => 'sofa vải linen',
                'attributes' => [
                    'Vật liệu' => 'Vải linen',
                    'Kích thước thật' => 'rộng 210cm × cao 85cm × sâu 95cm',
                ],
                'description' => '<p>Mô tả biên tập cũ.</p>',
            ])
            ->assertOk()
            ->assertJsonStructure(['data' => ['description', 'meta_title', 'meta_description', 'focus_keyword']]);

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'generateContent')) {
                return false;
            }

            $data = $request->data();
            $instruction = $data['systemInstruction']['parts'][0]['text'] ?? '';
            $headings = [
                '[VAI TRÒ]',
                '[THỨ TỰ BẰNG CHỨNG]',
                '[CHÍNH SÁCH BAO PHỦ]',
                '[CHÍNH SÁCH BIẾN THỂ]',
                '[DỮ LIỆU THIẾU HOẶC XUNG ĐỘT]',
                '[KIỂM SOÁT TUYÊN BỐ VÀ LỢI ÍCH]',
                '[MÔ TẢ HIỆN TẠI]',
                '[MẠCH NỘI DUNG]',
                '[SEO]',
                '[ĐỊNH DẠNG]',
                '[HỢP ĐỒNG ĐẦU RA]',
            ];

            $positions = [];
            foreach ($headings as $heading) {
                if (substr_count($instruction, $heading) !== 1) {
                    return false;
                }
                $positions[] = strpos($instruction, $heading);
            }

            $schema = $data['generationConfig']['responseSchema'] ?? [];

            return $positions === collect($positions)->sort()->values()->all()
                && str_contains($instruction, 'Nguồn thấp hơn KHÔNG được ghi đè')
                && str_contains($instruction, 'Mọi tuyên bố cụ thể về sản phẩm phải truy nguyên được')
                && str_contains($instruction, 'không suy đoán vật liệu chính xác, kích thước, cấu tạo, độ thoải mái, sức chứa, khả năng lưu trữ, bảo hành, lắp ráp hay cách chăm sóc')
                && str_contains($instruction, 'Không tự chọn biến thể mặc định')
                && str_contains($instruction, 'không khái quát hóa các giá trị đang khác nhau')
                && array_keys($schema['properties'] ?? []) === ['description', 'meta_title', 'meta_description', 'focus_keyword']
                && ($schema['required'] ?? []) === ['description', 'meta_title', 'meta_description', 'focus_keyword'];
        });
    }

    public function test_ai_description_single_field_returns_only_that_field(): void
    {
        $admin = $this->makeSuperAdmin();

        Http::fake([
            '*:generateContent' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode(['meta_title' => 'Kệ tivi gỗ sồi tự nhiên | Nestify']),
                    ]]],
                ]],
            ], 200),
        ]);

        $this->actingAs($admin)
            ->postJson('/api/admin/products/ai/description', [
                'name' => 'Kệ tivi gỗ sồi',
                'keyword' => 'kệ tivi',
                'field' => 'meta_title',
                'description' => '<p>Kệ tivi gỗ sồi tự nhiên, phong cách Bắc Âu.</p>',
            ])
            ->assertOk()
            ->assertJsonPath('data.meta_title', 'Kệ tivi gỗ sồi tự nhiên | Nestify')
            ->assertJsonMissingPath('data.description')
            ->assertJsonMissingPath('data.meta_description');

        // Only the meta_title property is requested in the schema.
        Http::assertSent(function ($request) {
            $schema = $request->data()['generationConfig']['responseSchema'] ?? [];

            return array_keys($schema['properties'] ?? []) === ['meta_title']
                && ($schema['required'] ?? []) === ['meta_title'];
        });
    }

    public function test_ai_description_returns_multiple_variations_when_count_gt_1(): void
    {
        $admin = $this->makeSuperAdmin();

        $draft = fn (string $suffix) => [
            'description' => "<p>Sofa da bò Ý {$suffix}.</p>",
            'meta_title' => "Sofa da bò Ý {$suffix} | Nestify",
            'meta_description' => "Sofa da bò Ý {$suffix} khung gỗ sồi. Mua ngay.",
            'focus_keyword' => 'sofa da bò',
        ];

        Http::fake([
            '*:generateContent' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode(['drafts' => [$draft('phương án A'), $draft('phương án B')]]),
                    ]]],
                ]],
            ], 200),
        ]);

        $this->actingAs($admin)
            ->postJson('/api/admin/products/ai/description', [
                'name' => 'Sofa da bò Ý 3 chỗ',
                'keyword' => 'sofa da bò',
                'tone' => 'than_thien',
                'count' => 2,
            ])
            ->assertOk()
            ->assertJsonCount(2, 'data.drafts')
            ->assertJsonPath('data.drafts.0.meta_title', 'Sofa da bò Ý phương án A | Nestify')
            ->assertJsonStructure(['data' => ['drafts' => [['description', 'meta_title', 'meta_description', 'focus_keyword']]]]);

        // The chosen tone reaches the model's system instruction.
        Http::assertSent(function ($request) {
            $instruction = $request->data()['systemInstruction']['parts'][0]['text'] ?? '';
            $schema = $request->data()['generationConfig']['responseSchema'] ?? [];

            return str_contains($instruction, 'thân thiện')
                && substr_count($instruction, '[PHƯƠNG ÁN]') === 1
                && str_contains($instruction, 'ĐÚNG 2 phương án')
                && str_contains($instruction, 'ĐÚNG khóa "drafts"')
                && array_keys($schema['properties'] ?? []) === ['drafts']
                && ($schema['required'] ?? []) === ['drafts'];
        });
    }

    public function test_ai_description_attaches_product_images_as_context(): void
    {
        $admin = $this->makeSuperAdmin();

        Http::fake([
            '*res.cloudinary.com*' => Http::response('binary-image-bytes', 200, ['Content-Type' => 'image/jpeg']),
            '*:generateContent' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode([
                            'description' => '<p>Kệ tivi gỗ sồi.</p>',
                            'meta_title' => 'Kệ tivi gỗ sồi | Nestify',
                            'meta_description' => 'Kệ tivi gỗ sồi tự nhiên. Mua ngay tại Nestify.',
                            'focus_keyword' => 'kệ tivi',
                        ]),
                    ]]],
                ]],
            ], 200),
        ]);

        $this->actingAs($admin)
            ->postJson('/api/admin/products/ai/description', [
                'name' => 'Kệ tivi gỗ sồi',
                'image_urls' => ['https://res.cloudinary.com/demo/image/upload/v1/ke-tivi.jpg'],
            ])
            ->assertOk();

        // The generateContent request carries an inlineData image part.
        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'generateContent')) {
                return false;
            }
            $parts = $request->data()['contents'][0]['parts'] ?? [];
            $instruction = $request->data()['systemInstruction']['parts'][0]['text'] ?? '';

            return collect($parts)->contains(fn ($part) => isset($part['inlineData']['data']))
                && substr_count($instruction, '[SUY LUẬN TỪ HÌNH ẢNH]') === 1
                && str_contains($instruction, 'diện mạo, màu sắc, kết cấu bề mặt, hoàn thiện bề mặt và hình dáng')
                && str_contains($instruction, 'cấu tạo ẩn, vật liệu bên trong, kích thước chính xác, trọng lượng, sức chứa, độ thoải mái, cách lắp ráp');
        });
    }

    public function test_ai_description_skips_non_https_images(): void
    {
        $admin = $this->makeSuperAdmin();

        Http::fake([
            '*:generateContent' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'description' => '<p>x</p>', 'meta_title' => 'x', 'meta_description' => 'x', 'focus_keyword' => 'x',
                ])]]]]],
            ], 200),
        ]);

        $this->actingAs($admin)
            ->postJson('/api/admin/products/ai/description', [
                'name' => 'Kệ tivi gỗ sồi',
                'image_urls' => ['http://insecure.example/ke-tivi.jpg'],
            ])
            ->assertOk();

        // Non-https URL is never fetched, and no image part is attached.
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'insecure.example'));
        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'generateContent')) {
                return false;
            }
            $parts = $request->data()['contents'][0]['parts'] ?? [];

            return collect($parts)->doesntContain(fn ($part) => isset($part['inlineData']));
        });
    }

    public function test_ai_description_blocks_images_from_untrusted_hosts(): void
    {
        $admin = $this->makeSuperAdmin();

        Http::fake([
            '*:generateContent' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'description' => '<p>x</p>', 'meta_title' => 'x', 'meta_description' => 'x', 'focus_keyword' => 'x',
                ])]]]]],
            ], 200),
        ]);

        // A well-formed https URL pointing at a non-allowlisted host (SSRF vector, e.g.
        // cloud metadata) must never be fetched, and contributes no image part.
        $this->actingAs($admin)
            ->postJson('/api/admin/products/ai/description', [
                'name' => 'Kệ tivi gỗ sồi',
                'image_urls' => ['https://169.254.169.254/latest/meta-data/'],
            ])
            ->assertOk();

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '169.254.169.254'));
        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'generateContent')) {
                return false;
            }
            $parts = $request->data()['contents'][0]['parts'] ?? [];

            return collect($parts)->doesntContain(fn ($part) => isset($part['inlineData']));
        });
    }

    public function test_ai_description_rejects_more_than_four_images(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin)
            ->postJson('/api/admin/products/ai/description', [
                'name' => 'Kệ tivi gỗ sồi',
                'image_urls' => array_fill(0, 5, 'https://res.cloudinary.com/demo/image/upload/v1/x.jpg'),
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['image_urls']]]]);
    }

    public function test_ai_description_rejects_invalid_tone(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin)
            ->postJson('/api/admin/products/ai/description', [
                'name' => 'Sofa da bò Ý 3 chỗ',
                'tone' => 'hài hước',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['tone']]]]);
    }

    public function test_ai_description_rejects_invalid_field(): void
    {
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin)
            ->postJson('/api/admin/products/ai/description', [
                'name' => 'Kệ tivi gỗ sồi',
                'field' => 'price',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['fields' => ['field']]]]);
    }

    /**
     * Defensive: if the model wraps its JSON in a ```json fence (despite the
     * application/json mime type), the draft is still parsed rather than 503-ing.
     */
    public function test_ai_description_parses_markdown_fenced_json(): void
    {
        $admin = $this->makeSuperAdmin();

        $json = json_encode([
            'description' => '<p>Kệ tivi gỗ sồi.</p>',
            'meta_title' => 'Kệ tivi gỗ sồi | Nestify',
            'meta_description' => 'Kệ tivi gỗ sồi tự nhiên. Mua ngay tại Nestify.',
            'focus_keyword' => 'kệ tivi',
        ]);

        Http::fake([
            '*:generateContent' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => "```json\n{$json}\n```"]]],
                ]],
            ], 200),
        ]);

        $this->actingAs($admin)
            ->postJson('/api/admin/products/ai/description', ['name' => 'Kệ tivi gỗ sồi'])
            ->assertOk()
            ->assertJsonPath('data.focus_keyword', 'kệ tivi');
    }
}
