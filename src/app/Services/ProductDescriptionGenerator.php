<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\AiServiceUnavailableException;
use App\Services\Ai\VertexClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Drafts an SEO-optimised product description (semantic HTML) plus meta fields
 * from a product's basic info, using Gemini. The admin reviews/edits the draft
 * before saving; the FE still sanitises the HTML (DOMPurify) before rendering.
 */
class ProductDescriptionGenerator
{
    /** Fields the generator can draft. 'all' returns the full SEO set. */
    public const FIELDS = ['all', 'description', 'meta_title', 'meta_description'];

    /**
     * Hosts we're willing to fetch product images from. Locked to Cloudinary (where all
     * product media lives) so a crafted image_url can't turn this into an SSRF probe of
     * internal/metadata endpoints. https + this allowlist, not the scheme alone.
     */
    private const ALLOWED_IMAGE_HOSTS = ['res.cloudinary.com'];

    public function __construct(private readonly VertexClient $vertex) {}

    /**
     * Draft the whole SEO set (`$field='all'`) or a single field. Single-field mode is
     * used by the per-field "Gợi ý" buttons and takes the current draft description as
     * context so the title/meta track the real content.
     *
     * @param  array{name:string, category?:?string, keyword?:?string, attributes?:array, description?:?string}  $input
     * @return array<string, string>  keys limited to the requested field(s)
     */
    public function generate(array $input, string $field = 'all'): array
    {
        $field = in_array($field, self::FIELDS, true) ? $field : 'all';
        $keyword = trim((string) ($input['keyword'] ?? ''));
        $tone = $this->normalizeTone($input['tone'] ?? null);

        $payload = $this->composeRequest($input, $this->systemInstruction($field, $tone));
        $payload['generationConfig'] = [
            'temperature' => 0.7,
            // gemini-2.5-flash enables "thinking" by default and those tokens are
            // billed against maxOutputTokens — with a tight cap the JSON draft got
            // truncated mid-string (malformed → 503). This is copywriting, not
            // reasoning, so disable thinking and leave ample room for the output.
            'thinkingConfig' => ['thinkingBudget' => 0],
            'maxOutputTokens' => 4096,
            'responseMimeType' => 'application/json',
            'responseSchema' => $this->responseSchema($field),
        ];

        $response = $this->vertex->generateContent(config('services.vertex.chat_model'), $payload, timeout: 30);

        if ($response->failed()) {
            Log::error('[AI] description generation request failed', [
                'status' => $response->status(),
                'message' => $response->json('error.message'),
                'field' => $field,
            ]);

            throw new AiServiceUnavailableException;
        }

        $raw = $response->json('candidates.0.content.parts.0.text');
        $data = $this->decodeJson($raw);
        $contentKey = $field === 'all' ? 'description' : $field;

        if (! is_array($data) || empty($data[$contentKey])) {
            Log::error('[AI] description generation returned malformed payload', [
                'finish_reason' => $response->json('candidates.0.finishReason'),
                'field' => $field,
                'raw' => $raw,
            ]);

            throw new AiServiceUnavailableException;
        }

        return $this->normalize($data, $field, $keyword);
    }

    /**
     * Draft several full SEO variations in one request so the admin can pick one.
     *
     * @return array{drafts: array<int, array<string, string>>}
     */
    public function generateVariations(array $input, int $count): array
    {
        $count = max(2, min(3, $count));
        $keyword = trim((string) ($input['keyword'] ?? ''));
        $tone = $this->normalizeTone($input['tone'] ?? null);

        $instruction = $this->systemInstruction('all', $tone)
            ."\nTạo ĐÚNG {$count} phương án KHÁC BIỆT rõ rệt (khác góc nhấn, cách mở bài, cách sắp xếp lợi ích). Trả về mảng \"drafts\", mỗi phần tử là một đối tượng đủ 4 trường trên.";

        $payload = $this->composeRequest($input, $instruction);
        $payload['generationConfig'] = [
            'temperature' => 0.9, // more spread between variations
            'thinkingConfig' => ['thinkingBudget' => 0],
            'maxOutputTokens' => 8192, // room for several full drafts
            'responseMimeType' => 'application/json',
            'responseSchema' => $this->variationsSchema(),
        ];

        $response = $this->vertex->generateContent(config('services.vertex.chat_model'), $payload, timeout: 45);

        if ($response->failed()) {
            Log::error('[AI] description variations request failed', [
                'status' => $response->status(),
                'message' => $response->json('error.message'),
            ]);

            throw new AiServiceUnavailableException;
        }

        $raw = $response->json('candidates.0.content.parts.0.text');
        $data = $this->decodeJson($raw);
        $drafts = is_array($data) ? ($data['drafts'] ?? null) : null;

        if (! is_array($drafts) || $drafts === [] || empty($drafts[0]['description'])) {
            Log::error('[AI] description variations returned malformed payload', [
                'finish_reason' => $response->json('candidates.0.finishReason'),
                'raw' => $raw,
            ]);

            throw new AiServiceUnavailableException;
        }

        return [
            'drafts' => array_values(array_map(
                fn (array $draft) => $this->normalize($draft, 'all', $keyword),
                array_slice($drafts, 0, $count),
            )),
        ];
    }

    /**
     * Build the Gemini request (systemInstruction + user contents). The user message is
     * the text facts plus any product images; when images are attached the instruction
     * is extended to ground the copy in what's visible.
     */
    private function composeRequest(array $input, string $instruction): array
    {
        $factText = $this->buildFacts($input);
        $parts = [['text' => "Thông tin sản phẩm:\n{$factText}"]];

        $imageParts = $this->imageParts($input['image_urls'] ?? []);
        if ($imageParts !== []) {
            $parts = array_merge($parts, $imageParts);
            $instruction .= "\nQUAN TRỌNG: mô tả DỰA TRÊN hình ảnh sản phẩm đính kèm — nêu đúng chất liệu, màu sắc, kiểu dáng quan sát được; KHÔNG bịa chi tiết không có trong ảnh.";
        }

        return [
            'systemInstruction' => ['parts' => [['text' => $instruction]]],
            'contents' => [['role' => 'user', 'parts' => $parts]],
        ];
    }

    /**
     * Fetch up to 4 product images and turn them into Gemini inlineData parts.
     * https-only (SSRF guard); Cloudinary URLs are downsized to cap payload/cost;
     * fetch failures and non-image responses are skipped, never fatal.
     *
     * @param  mixed  $urls
     * @return array<int, array{inlineData: array{mimeType: string, data: string}}>
     */
    private function imageParts($urls): array
    {
        if (! is_array($urls)) {
            return [];
        }

        $parts = [];
        foreach (array_slice(array_values($urls), 0, 4) as $url) {
            if (! is_string($url) || ! $this->isAllowedImageUrl($url)) {
                continue;
            }

            try {
                // Don't follow redirects — an allowlisted URL must not be able to bounce
                // the request to an internal host.
                $response = Http::withOptions(['allow_redirects' => false])->timeout(10)->get($this->resizedUrl($url));
            } catch (Throwable $e) {
                Log::warning('[AI] product image fetch failed', ['url' => $url, 'error' => $e->getMessage()]);

                continue;
            }

            $mime = explode(';', (string) $response->header('Content-Type'))[0] ?: 'image/jpeg';
            if ($response->failed() || ! str_starts_with($mime, 'image/')) {
                continue;
            }

            $parts[] = ['inlineData' => ['mimeType' => $mime, 'data' => base64_encode($response->body())]];
        }

        return $parts;
    }

    /** SSRF guard: only https URLs on the trusted image-host allowlist are fetched. */
    private function isAllowedImageUrl(string $url): bool
    {
        return parse_url($url, PHP_URL_SCHEME) === 'https'
            && in_array(strtolower((string) parse_url($url, PHP_URL_HOST)), self::ALLOWED_IMAGE_HOSTS, true);
    }

    /** Cloudinary: insert a size-limiting transformation to cap payload/cost. */
    private function resizedUrl(string $url): string
    {
        if (str_contains($url, '/image/upload/')) {
            return str_replace('/image/upload/', '/image/upload/c_limit,w_768,q_auto/', $url);
        }

        return $url;
    }

    /** Build the product-fact block, including the current description as context. */
    private function buildFacts(array $input): string
    {
        $facts = ['Tên sản phẩm: '.trim((string) $input['name'])];

        if (($category = trim((string) ($input['category'] ?? ''))) !== '') {
            $facts[] = "Danh mục: {$category}";
        }
        if (($keyword = trim((string) ($input['keyword'] ?? ''))) !== '') {
            $facts[] = "Từ khóa SEO chính: {$keyword}";
        }
        foreach ($input['attributes'] ?? [] as $key => $value) {
            if (is_scalar($value) && (string) $value !== '') {
                $facts[] = ucfirst((string) $key).': '.$value;
            }
        }

        $plainDescription = trim((string) preg_replace('/\s+/', ' ', strip_tags((string) ($input['description'] ?? ''))));
        if ($plainDescription !== '') {
            $facts[] = 'Mô tả hiện tại (tham khảo, có thể bám theo): '.mb_substr($plainDescription, 0, 1500);
        }

        return implode("\n", $facts);
    }

    private function systemInstruction(string $field, string $tone = 'sang_trong'): string
    {
        $preamble = 'Bạn là chuyên gia copywriting SEO cho cửa hàng nội thất cao cấp tại Việt Nam. '
            .'Viết tiếng Việt, đáng tin, súc tích, KHÔNG sáo rỗng và TUYỆT ĐỐI KHÔNG bịa thông số kỹ thuật chưa được cung cấp. '
            .$this->toneLine($tone).' '
            .'Trả về DUY NHẤT một đối tượng JSON gồm:';

        $descriptionRule = '- "description": chuỗi HTML mô tả sản phẩm tối ưu SEO, khoảng 150-300 từ. CHỈ dùng thẻ ngữ nghĩa: <p>, <h2>, <h3>, <ul>, <li>, <strong>, <em>. KHÔNG dùng <div>, <span>, style nội tuyến, <script>, <h1>, hay thẻ hình ảnh. Bắt đầu bằng một đoạn <p> hấp dẫn, có ít nhất một <h2> và một danh sách <ul> nêu đặc điểm nổi bật. Chèn từ khóa chính một cách tự nhiên.';
        $metaTitleRule = '- "meta_title": tiêu đề SEO 50-60 ký tự, chứa từ khóa chính.';
        $metaDescriptionRule = '- "meta_description": mô tả SEO 140-160 ký tự, có kêu gọi hành động và chứa từ khóa chính.';

        $lines = match ($field) {
            'description' => [$descriptionRule],
            'meta_title' => [$metaTitleRule],
            'meta_description' => [$metaDescriptionRule],
            default => [
                $descriptionRule,
                $metaTitleRule,
                $metaDescriptionRule,
                '- "focus_keyword": từ khóa chính (giữ nguyên nếu người dùng đã cung cấp).',
            ],
        };

        return $preamble."\n".implode("\n", $lines);
    }

    private function normalizeTone(?string $tone): string
    {
        return in_array($tone, ['sang_trong', 'than_thien', 'toi_gian'], true) ? $tone : 'sang_trong';
    }

    private function toneLine(string $tone): string
    {
        return match ($tone) {
            'than_thien' => 'Giọng văn thân thiện, gần gũi, ấm áp.',
            'toi_gian' => 'Giọng văn tối giản, rõ ràng, đi thẳng vào giá trị.',
            default => 'Giọng văn sang trọng, cao cấp, tinh tế.',
        };
    }

    private function variationsSchema(): array
    {
        $draft = [
            'type' => 'OBJECT',
            'properties' => [
                'description' => ['type' => 'STRING'],
                'meta_title' => ['type' => 'STRING'],
                'meta_description' => ['type' => 'STRING'],
                'focus_keyword' => ['type' => 'STRING'],
            ],
            'required' => ['description', 'meta_title', 'meta_description', 'focus_keyword'],
        ];

        return [
            'type' => 'OBJECT',
            'properties' => ['drafts' => ['type' => 'ARRAY', 'items' => $draft]],
            'required' => ['drafts'],
        ];
    }

    private function responseSchema(string $field): array
    {
        $all = [
            'description' => ['type' => 'STRING'],
            'meta_title' => ['type' => 'STRING'],
            'meta_description' => ['type' => 'STRING'],
            'focus_keyword' => ['type' => 'STRING'],
        ];

        $keys = $field === 'all'
            ? ['description', 'meta_title', 'meta_description', 'focus_keyword']
            : [$field];

        $properties = array_intersect_key($all, array_flip($keys));

        return [
            'type' => 'OBJECT',
            'properties' => $properties,
            'required' => $keys,
        ];
    }

    /** @return array<string, string> */
    private function normalize(array $data, string $field, string $keyword): array
    {
        if ($field === 'all') {
            return [
                'description' => (string) $data['description'],
                'meta_title' => mb_substr((string) ($data['meta_title'] ?? ''), 0, 70),
                'meta_description' => mb_substr((string) ($data['meta_description'] ?? ''), 0, 300),
                'focus_keyword' => mb_substr((string) ($data['focus_keyword'] ?? $keyword), 0, 100),
            ];
        }

        $cap = match ($field) {
            'meta_title' => 70,
            'meta_description' => 300,
            default => 200000,
        };

        return [$field => mb_substr((string) $data[$field], 0, $cap)];
    }

    /**
     * Decode the model's JSON, tolerating a ```json … ``` code fence in case the
     * model wraps its output despite the application/json response mime type.
     */
    private function decodeJson(?string $raw): ?array
    {
        if (! is_string($raw)) {
            return null;
        }

        $text = trim($raw);

        if (str_starts_with($text, '```')) {
            $text = trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $text));
        }

        $decoded = json_decode($text, true);

        return is_array($decoded) ? $decoded : null;
    }
}
