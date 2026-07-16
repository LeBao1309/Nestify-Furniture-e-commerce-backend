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
     * @return array<string, string> keys limited to the requested field(s)
     */
    public function generate(array $input, string $field = 'all'): array
    {
        $field = in_array($field, self::FIELDS, true) ? $field : 'all';
        $keyword = trim((string) ($input['keyword'] ?? ''));
        $tone = $this->normalizeTone($input['tone'] ?? null);

        $payload = $this->composeRequest($input, $field, $tone);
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

        $payload = $this->composeRequest($input, 'all', $tone, $count);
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
     * the text facts plus any product images; only successfully attached images enable
     * the visual-evidence policy block.
     */
    private function composeRequest(array $input, string $field, string $tone, ?int $variationCount = null): array
    {
        $factText = $this->buildFacts($input);
        $parts = [['text' => "Thông tin sản phẩm:\n{$factText}"]];

        $imageParts = $this->imageParts($input['image_urls'] ?? []);
        if ($imageParts !== []) {
            $parts = array_merge($parts, $imageParts);
        }

        $instruction = $this->systemInstruction($field, $tone, $variationCount, $imageParts !== []);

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

    private function systemInstruction(
        string $field,
        string $tone = 'sang_trong',
        ?int $variationCount = null,
        bool $withImages = false,
    ): string {
        $blocks = [
            $this->roleBlock($tone),
            $this->evidencePolicyBlock(),
            $this->coveragePolicyBlock(),
            $this->variantPolicyBlock(),
            $this->missingDataPolicyBlock(),
            $this->hallucinationAndBenefitPolicyBlock(),
        ];

        if ($withImages) {
            $blocks[] = $this->imageReasoningPolicyBlock();
        }

        array_push(
            $blocks,
            $this->existingDescriptionPolicyBlock(),
            $this->semanticOutlineBlock(),
            $this->seoPolicyBlock($field),
            $this->formattingPolicyBlock($field),
        );

        if ($variationCount !== null) {
            $blocks[] = $this->variationPolicyBlock($variationCount);
        }

        $blocks[] = $this->outputContractBlock($field, $variationCount !== null);

        return implode("\n\n", $blocks);
    }

    private function roleBlock(string $tone): string
    {
        return "[VAI TRÒ]\n"
            .'Bạn là chuyên gia nội dung SEO cho cửa hàng nội thất cao cấp tại Việt Nam. '
            .'Viết tiếng Việt như một chuyên gia sản phẩm: đáng tin, súc tích, giàu thông tin và đi thẳng vào giá trị mua hàng. '
            .$this->toneLine($tone).' Tránh sáo rỗng, câu quảng cáo chung chung, nội dung lấp chỗ trống và việc lặp lại tên sản phẩm không cần thiết.';
    }

    private function evidencePolicyBlock(): string
    {
        return <<<'PROMPT'
[THỨ TỰ BẰNG CHỨNG]
Tuân thủ thứ tự thẩm quyền từ cao xuống thấp: (1) dữ kiện có cấu trúc đã được xác nhận, đặc biệt kích thước thật; (2) thuộc tính sản phẩm có cấu trúc; (3) dữ kiện biến thể có cấu trúc; (4) tên sản phẩm; (5) danh mục; (6) mô tả hiện tại; (7) hình ảnh và quan sát trực quan; (8) kiến thức nội thất nói chung. Nguồn thấp hơn KHÔNG được ghi đè, sửa hoặc mở rộng trái với nguồn cao hơn. Kiến thức chung chỉ được dùng để giải thích dữ kiện đã có, không được dùng làm bằng chứng rằng sản phẩm sở hữu một đặc tính.
PROMPT;
    }

    private function coveragePolicyBlock(): string
    {
        return <<<'PROMPT'
[CHÍNH SÁCH BAO PHỦ]
Luôn xác lập đúng danh tính sản phẩm. Khi có bằng chứng, phải đưa vào nội dung các dữ kiện cốt lõi phục vụ quyết định mua: kích thước đã xác nhận, vật liệu, hoàn thiện bề mặt, cấu tạo, khác biệt biến thể, chức năng được ghi nhận, hướng dẫn chăm sóc, bảo hành và yêu cầu lắp ráp. Có thể gộp các dữ kiện liên quan trong cùng câu hoặc gạch đầu dòng để tránh lặp. Không tạo mục rỗng và không thêm dữ kiện chỉ để lấp đủ một mục.
PROMPT;
    }

    private function variantPolicyBlock(): string
    {
        return <<<'PROMPT'
[CHÍNH SÁCH BIẾN THỂ]
Nếu chỉ có một nhóm kích thước duy nhất, mô tả một lần như kích thước chung. Nếu nhiều biến thể có cùng kích thước, gộp thành một thông tin chung, không lặp lại. Nếu có nhiều nhóm kích thước hoặc thuộc tính khác nhau, giữ từng dữ kiện gắn với đúng nhãn biến thể; không biến dữ kiện riêng thành đặc tính chung. Không tự chọn biến thể mặc định, không suy đoán tổ hợp biến thể và không khái quát hóa các giá trị đang khác nhau.
PROMPT;
    }

    private function missingDataPolicyBlock(): string
    {
        return <<<'PROMPT'
[DỮ LIỆU THIẾU HOẶC XUNG ĐỘT]
Khi không có bằng chứng, phải bỏ qua tuyên bố tương ứng; tuyệt đối không suy đoán vật liệu chính xác, kích thước, cấu tạo, độ thoải mái, sức chứa, khả năng lưu trữ, bảo hành, lắp ráp hay cách chăm sóc. Nếu hai nguồn cùng mức thẩm quyền xung đột, bỏ qua dữ kiện đang tranh chấp và vẫn sử dụng các dữ kiện không xung đột. Không ghép các thông số thiếu từ những biến thể khác nhau và không biến sự thiếu dữ liệu thành một khẳng định.
PROMPT;
    }

    private function hallucinationAndBenefitPolicyBlock(): string
    {
        return <<<'PROMPT'
[KIỂM SOÁT TUYÊN BỐ VÀ LỢI ÍCH]
Mọi tuyên bố cụ thể về sản phẩm phải truy nguyên được tới thông tin đã cung cấp. Chỉ nêu lợi ích khi đó là hệ quả trực tiếp của một dữ kiện được cung cấp; lợi ích không được tạo thêm đặc tính mới cho sản phẩm. Không dùng hiểu biết chung, khuôn mẫu danh mục hoặc ngôn ngữ tiếp thị để bịa công năng, chất lượng, độ bền, sự phù hợp không gian hay trải nghiệm sử dụng.
PROMPT;
    }

    private function imageReasoningPolicyBlock(): string
    {
        return <<<'PROMPT'
[SUY LUẬN TỪ HÌNH ẢNH]
Chỉ dùng hình ảnh cho các đặc điểm quan sát trực tiếp được: diện mạo, màu sắc, kết cấu bề mặt, hoàn thiện bề mặt và hình dáng. Hình ảnh không được dùng để xác định cấu tạo ẩn, vật liệu bên trong, kích thước chính xác, trọng lượng, sức chứa, độ thoải mái, cách lắp ráp hoặc công năng không nhìn thấy. Khi quan sát không chắc chắn hoặc các hình ảnh xung đột, bỏ qua chi tiết đó. Quan sát từ ảnh không được ghi đè dữ kiện có cấu trúc.
PROMPT;
    }

    private function existingDescriptionPolicyBlock(): string
    {
        return <<<'PROMPT'
[MÔ TẢ HIỆN TẠI]
Xem mô tả hiện tại là bằng chứng biên tập thứ cấp. Chỉ tái sử dụng thông tin không xung đột với dữ kiện có cấu trúc; bỏ qua tuyên bố không có căn cứ hoặc đã mâu thuẫn. Mô tả hiện tại không được ghi đè dữ kiện sản phẩm hay dữ kiện biến thể.
PROMPT;
    }

    private function semanticOutlineBlock(): string
    {
        return <<<'PROMPT'
[MẠCH NỘI DUNG]
Tổ chức tự nhiên theo bằng chứng thực tế: nhận diện và tổng quan; vật liệu, hoàn thiện và cấu tạo nếu có; kích thước và khác biệt biến thể nếu có; công năng và lợi ích có căn cứ nếu có; chăm sóc, lắp ráp hoặc bảo hành nếu có; kết luận ngắn chỉ tổng hợp dữ kiện đã nêu. Không bắt buộc tạo tiêu đề riêng cho từng nhóm và phải bỏ toàn bộ nhóm không có dữ liệu.
PROMPT;
    }

    private function seoPolicyBlock(string $field): string
    {
        $rules = match ($field) {
            'description' => ['Chèn từ khóa chính tự nhiên trong description khi từ khóa được cung cấp.'],
            'meta_title' => ['meta_title phải chứa từ khóa chính khi từ khóa được cung cấp.'],
            'meta_description' => ['meta_description phải chứa từ khóa chính khi từ khóa được cung cấp.'],
            default => [
                'Chèn từ khóa chính tự nhiên trong description, meta_title và meta_description khi từ khóa được cung cấp.',
                'Giữ nguyên focus_keyword nếu người dùng đã cung cấp.',
            ],
        };

        return "[SEO]\n".implode(' ', $rules);
    }

    private function formattingPolicyBlock(string $field): string
    {
        $description = 'description: chuỗi HTML khoảng 150-300 từ; chỉ dùng <p>, <h2>, <h3>, <ul>, <li>, <strong>, <em>; không dùng <div>, <span>, style nội tuyến, <script>, <h1> hoặc thẻ hình ảnh. Bắt đầu bằng <p>, có ít nhất một <h2> và một <ul> nêu các đặc điểm nổi bật có căn cứ.';
        $metaTitle = 'meta_title: 50-60 ký tự.';
        $metaDescription = 'meta_description: 140-160 ký tự và có lời kêu gọi hành động.';

        $rules = match ($field) {
            'description' => [$description],
            'meta_title' => [$metaTitle],
            'meta_description' => [$metaDescription],
            default => [$description, $metaTitle, $metaDescription],
        };

        return "[ĐỊNH DẠNG]\n- ".implode("\n- ", $rules);
    }

    private function variationPolicyBlock(int $count): string
    {
        return "[PHƯƠNG ÁN]\n"
            ."Tạo ĐÚNG {$count} phương án khác biệt rõ rệt về góc nhấn, cách mở bài và cách sắp xếp lợi ích, nhưng mọi phương án phải tuân thủ cùng chính sách bằng chứng, bao phủ và biến thể.";
    }

    private function outputContractBlock(string $field, bool $variations = false): string
    {
        if ($variations) {
            return '[HỢP ĐỒNG ĐẦU RA]'."\n"
                .'Chỉ trả về một đối tượng JSON hợp lệ với ĐÚNG khóa "drafts". "drafts" là mảng; mỗi phần tử có ĐÚNG bốn khóa: '
                .'"description", "meta_title", "meta_description", "focus_keyword"; không thêm hoặc bỏ khóa.';
        }

        $keys = match ($field) {
            'description' => ['description'],
            'meta_title' => ['meta_title'],
            'meta_description' => ['meta_description'],
            default => ['description', 'meta_title', 'meta_description', 'focus_keyword'],
        };

        return '[HỢP ĐỒNG ĐẦU RA]'."\n"
            .'Chỉ trả về một đối tượng JSON hợp lệ với ĐÚNG các khóa sau, không thêm hoặc bỏ khóa: '
            .implode(', ', array_map(fn (string $key) => '"'.$key.'"', $keys)).'.';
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
