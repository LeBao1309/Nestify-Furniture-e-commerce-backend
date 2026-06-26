<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AiServiceUnavailableException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Drafts an SEO-optimised product description (semantic HTML) plus meta fields
 * from a product's basic info, using Gemini. The admin reviews/edits the draft
 * before saving; the FE still sanitises the HTML (DOMPurify) before rendering.
 */
class ProductDescriptionGenerator
{
    public const MODEL = 'gemini-2.0-flash';

    /**
     * @param  array{name:string, category?:?string, keyword?:?string, attributes?:array}  $input
     * @return array{description:string, meta_title:string, meta_description:string, focus_keyword:string}
     */
    public function generate(array $input): array
    {
        $name = trim((string) $input['name']);
        $category = trim((string) ($input['category'] ?? ''));
        $keyword = trim((string) ($input['keyword'] ?? ''));
        $attributes = $input['attributes'] ?? [];

        $facts = ["Tên sản phẩm: {$name}"];
        if ($category !== '') {
            $facts[] = "Danh mục: {$category}";
        }
        if ($keyword !== '') {
            $facts[] = "Từ khóa SEO chính: {$keyword}";
        }
        foreach ($attributes as $key => $value) {
            if (is_scalar($value) && (string) $value !== '') {
                $facts[] = ucfirst((string) $key).': '.$value;
            }
        }
        $factText = implode("\n", $facts);

        $systemInstruction = <<<'TXT'
        Bạn là chuyên gia copywriting SEO cho cửa hàng nội thất cao cấp tại Việt Nam.
        Viết nội dung tiếng Việt, văn phong sang trọng, đáng tin, súc tích, KHÔNG sáo rỗng và TUYỆT ĐỐI KHÔNG bịa thông số kỹ thuật chưa được cung cấp.
        Trả về DUY NHẤT một đối tượng JSON gồm:
        - "description": chuỗi HTML mô tả sản phẩm tối ưu SEO, khoảng 150-300 từ. CHỈ dùng thẻ ngữ nghĩa: <p>, <h2>, <h3>, <ul>, <li>, <strong>, <em>. KHÔNG dùng <div>, <span>, style nội tuyến, <script>, <h1>, hay thẻ hình ảnh. Bắt đầu bằng một đoạn <p> hấp dẫn, có ít nhất một <h2> và một danh sách <ul> nêu đặc điểm nổi bật. Chèn từ khóa chính một cách tự nhiên.
        - "meta_title": tiêu đề SEO 50-60 ký tự, chứa từ khóa chính.
        - "meta_description": mô tả SEO 140-160 ký tự, có kêu gọi hành động và chứa từ khóa chính.
        - "focus_keyword": từ khóa chính (giữ nguyên nếu người dùng đã cung cấp).
        TXT;

        $response = Http::withHeaders([
            'x-goog-api-key' => config('services.gemini.api_key'),
        ])
            ->timeout(30)
            ->post(config('services.gemini.base_url').'/models/'.self::MODEL.':generateContent', [
                'systemInstruction' => ['parts' => [['text' => $systemInstruction]]],
                'contents' => [
                    ['role' => 'user', 'parts' => [['text' => "Thông tin sản phẩm:\n{$factText}"]]],
                ],
                'generationConfig' => [
                    'temperature' => 0.7,
                    'maxOutputTokens' => 1200,
                    'responseMimeType' => 'application/json',
                    'responseSchema' => [
                        'type' => 'OBJECT',
                        'properties' => [
                            'description' => ['type' => 'STRING'],
                            'meta_title' => ['type' => 'STRING'],
                            'meta_description' => ['type' => 'STRING'],
                            'focus_keyword' => ['type' => 'STRING'],
                        ],
                        'required' => ['description', 'meta_title', 'meta_description', 'focus_keyword'],
                    ],
                ],
            ]);

        if ($response->failed()) {
            Log::error('[AI] description generation request failed', [
                'status' => $response->status(),
                'message' => $response->json('error.message'),
            ]);

            throw new AiServiceUnavailableException;
        }

        $raw = $response->json('candidates.0.content.parts.0.text');
        $data = is_string($raw) ? json_decode($raw, true) : null;

        if (! is_array($data) || empty($data['description'])) {
            Log::error('[AI] description generation returned malformed payload', ['raw' => $raw]);

            throw new AiServiceUnavailableException;
        }

        return [
            'description' => (string) $data['description'],
            'meta_title' => mb_substr((string) ($data['meta_title'] ?? ''), 0, 70),
            'meta_description' => mb_substr((string) ($data['meta_description'] ?? ''), 0, 300),
            'focus_keyword' => mb_substr((string) ($data['focus_keyword'] ?? $keyword), 0, 100),
        ];
    }
}
