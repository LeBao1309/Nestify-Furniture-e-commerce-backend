<?php

declare(strict_types=1);

namespace App\Services;

use App\Actions\GenerateEmbedding;
use App\Actions\RetrieveContext;
use App\Exceptions\AiServiceUnavailableException;
use App\Exceptions\AiTokenBudgetExceededException;
use App\Models\Product;
use App\Models\User;
use App\Services\Ai\VertexClient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ChatbotService
{
    private const MINUTE_LIMIT = 10;

    private const DAILY_LIMIT = 50;

    private const NO_CONTEXT_REPLY = 'Mình chưa tìm thấy dữ liệu sản phẩm phù hợp để xác nhận chi tiết này.';

    private const OUT_OF_SCOPE_REPLY = 'Mình là trợ lý mua sắm của Nestify nên chỉ hỗ trợ các câu hỏi về nội thất và sản phẩm của cửa hàng. Bạn muốn tìm món đồ nào cho không gian của mình?';

    /** Terms that establish a furniture, room-planning, or Nestify shopping context. */
    private const SCOPE_TERMS = [
        'nestify', 'noi that', 'san pham', 'phong khach', 'phong ngu', 'phong an',
        'phong lam viec', 'can phong', 'khong gian', 'room planner', 'trang tri',
        'bo tri', 'kich thuoc', 'chat lieu', 'mau sac', 'phong cach', 'bao hanh',
        'giao hang', 'ton kho', 'gio hang', 'dat hang', 'voucher', 'danh gia',
        'gia bao nhieu', 'bao nhieu tien', 'muon mua', 'can mua', 'tim mua',
        'sofa', 'ghe', 'ban an', 'ban hoc', 'ban tra', 'ban lam viec', 'tu quan ao',
        'tu giay', 'tu bep', 'giuong', 'ke sach', 'ke tivi', 'nem', 'tham trai san',
        'den trang tri', 'guong', 'rem cua', 'decor',
    ];

    /** Generic words that do not prove a retrieved chunk discusses the requested object. */
    private const RELEVANCE_STOP_WORDS = [
        'nestify', 'co', 'khong', 'ban', 'cho', 'toi', 'minh', 'nay', 'kia', 'do',
        'la', 'cua', 'va', 'voi', 'mot', 'nhung', 'cac', 'san', 'pham', 'noi', 'that',
        'gia', 'bao', 'nhieu', 'tien', 'mua', 'tim', 'can', 'muon', 'duoc', 'nao',
    ];

    /** Pronouns/phrases that make a short message depend on the recent conversation. */
    private const FOLLOW_UP_TERMS = [
        'cai do', 'mon do', 'san pham do', 'mau do', 'loai do', 'phuong an do',
        'no co', 'no thi', 'con no', 'con cai', 'con mon', 'cai nay', 'loai nay',
        'nhu vay', 'y tren', 'vua noi', 'vua goi y',
    ];

    public function __construct(
        private readonly GenerateEmbedding $generateEmbedding,
        private readonly RetrieveContext $retrieveContext,
        private readonly VertexClient $vertex,
    ) {}

    public function chat(string $message, ?User $user, array $history = [], ?string $guestKey = null): array
    {
        $budgetSubject = $user ? 'user:'.$user->id : ($guestKey ?? 'guest:unknown');
        Log::info('[AI] chat', ['user_id' => $user?->id, 'guest' => $user === null]);

        if (! $this->isInScope($message, $history)) {
            Log::info('[AI] chat redirected outside scope', ['user_id' => $user?->id, 'guest' => $user === null]);

            return [
                'reply' => self::OUT_OF_SCOPE_REPLY,
                'sources' => [],
            ];
        }

        // Increment up front so concurrent requests are gated atomically, but refund
        // the use if the AI provider itself fails — a failed request shouldn't burn
        // the user's quota.
        $this->checkBudget($budgetSubject, $user?->id);

        try {
            $retrievalQuery = collect($history)
                ->where('role', 'user')
                ->pluck('text')
                ->take(-2)
                ->push($message)
                ->implode("\n");
            $embedding = $this->generateEmbedding->execute($retrievalQuery, 'RETRIEVAL_QUERY');
            $contexts = $this->retrieveContext->execute($embedding);
            $contexts = $this->filterRelevantContexts($message, $contexts);

            if ($contexts->isEmpty()) {
                return [
                    'reply' => self::NO_CONTEXT_REPLY,
                    'sources' => [],
                ];
            }

            $contextText = $contexts->map(fn ($c) => $c->content)->implode("\n---\n");

            return [
                'reply' => $this->generateReply($message, $contextText, $history),
                'sources' => $this->buildSources($contexts),
            ];
        } catch (AiServiceUnavailableException $e) {
            $this->refundBudget($budgetSubject);
            throw $e;
        }
    }

    private function isInScope(string $message, array $history): bool
    {
        $normalizedMessage = Str::lower(Str::ascii($message));

        if ($this->containsAnyTerm($normalizedMessage, self::SCOPE_TERMS)) {
            return true;
        }

        if (! $this->containsAnyTerm($normalizedMessage, self::FOLLOW_UP_TERMS)) {
            return false;
        }

        $recentUserContext = collect($history)
            ->where('role', 'user')
            ->pluck('text')
            ->take(-2)
            ->implode(' ');
        $normalizedHistory = Str::lower(Str::ascii($recentUserContext));

        return $this->containsAnyTerm($normalizedHistory, self::SCOPE_TERMS);
    }

    private function containsAnyTerm(string $normalizedText, array $terms): bool
    {
        return collect($terms)->contains(
            fn (string $term) => preg_match('/(?<![a-z0-9])'.preg_quote($term, '/').'(?![a-z0-9])/u', $normalizedText) === 1
        );
    }

    private function filterRelevantContexts(string $message, Collection $contexts): Collection
    {
        $queryTerms = $this->meaningfulTerms($message);

        if ($queryTerms === []) {
            return $contexts;
        }

        return $contexts->filter(function ($context) use ($queryTerms): bool {
            $contextTerms = $this->meaningfulTerms((string) $context->content);

            return array_intersect($queryTerms, $contextTerms) !== [];
        })->values();
    }

    private function meaningfulTerms(string $text): array
    {
        $normalized = Str::lower(Str::ascii($text));
        preg_match_all('/[a-z0-9]+/u', $normalized, $matches);

        return array_values(array_unique(array_filter(
            $matches[0],
            fn (string $term): bool => strlen($term) >= 3
                && ! in_array($term, self::RELEVANCE_STOP_WORDS, true)
        )));
    }

    private function refundBudget(string $subject): void
    {
        Cache::decrement("ai_chat:{$subject}:m:".now()->format('YmdHi'));
        Cache::decrement("ai_chat:{$subject}:d:".now()->format('Ymd'));
    }

    private function generateReply(string $message, string $contextText, array $history): string
    {
        $catalogContext = $contextText !== '' ? $contextText : '(Không tìm thấy dữ liệu catalog liên quan.)';
        $systemInstruction = <<<'PROMPT'
Bạn là trợ lý tư vấn không gian của Nestify. Mục tiêu là giúp khách hàng tự tin ra quyết định, không phải cố bán sản phẩm.

Bạn có thể:
- tư vấn bố trí, tỷ lệ, lối đi, phối màu, vật liệu, cách đo và chăm sóc nội thất bằng kiến thức phổ thông;
- phân tích một món có phù hợp với kích thước/phong cách/nhu cầu khách đưa ra hay không;
- so sánh các phương án và nêu rõ đánh đổi;
- đề xuất tối đa 3 sản phẩm khi thực sự hữu ích.

Quy tắc bắt buộc:
- Mọi khẳng định cụ thể về tên, giá, kích thước, tồn kho, vật liệu, bảo hành hay giao hàng của sản phẩm Nestify chỉ được lấy từ CONTEXT CATALOG.
- Nếu context không đủ cho một chi tiết sản phẩm, nói rõ chưa thể xác nhận chi tiết đó; vẫn giúp khách bằng cách nêu cách kiểm tra, điều kiện phù hợp hoặc câu hỏi cần làm rõ.
- Trả lời trực tiếp trước, sau đó giải thích ngắn gọn. Ưu tiên 2–4 đoạn ngắn hoặc bullet dễ đọc.
- Khi khách cung cấp kích thước phòng, hãy tính khoảng trống/lối đi nếu dữ liệu cho phép và nói rõ giả định.
- Không tự bịa số liệu. Không lặp tên sản phẩm thành một danh sách vô nghĩa.
- Kết thúc bằng tối đa một câu hỏi tiếp nối có ích khi còn thiếu dữ liệu; không hỏi nếu câu trả lời đã trọn vẹn.
- Xưng “mình”, gọi người dùng là “bạn”, trả lời bằng tiếng Việt tự nhiên.
PROMPT;
        $systemInstruction .= "\n\nCONTEXT CATALOG:\n{$catalogContext}";

        $contents = collect($history)
            ->take(-6)
            ->map(fn (array $turn) => [
                'role' => $turn['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $turn['text']]],
            ])
            ->values()
            ->all();
        $contents[] = ['role' => 'user', 'parts' => [['text' => $message]]];

        $response = $this->vertex->generateContent(config('services.vertex.chat_model'), [
            'systemInstruction' => [
                'parts' => [['text' => $systemInstruction]],
            ],
            'contents' => $contents,
            'generationConfig' => [
                // gemini-2.5-flash bills "thinking" tokens against maxOutputTokens; left
                // on they starve the reply (empty text → fallback). Q&A over supplied
                // context needs no deep reasoning, so disable thinking and give the
                // answer room. Same fix as ProductDescriptionGenerator.
                'thinkingConfig' => ['thinkingBudget' => 0],
                'maxOutputTokens' => 1024,
            ],
        ]);

        if ($response->failed()) {
            Log::error('[AI] chat completion request failed', [
                'status' => $response->status(),
                'message' => $response->json('error.message'),
            ]);

            throw new AiServiceUnavailableException;
        }

        return $response->json('candidates.0.content.parts.0.text') ?? self::NO_CONTEXT_REPLY;
    }

    private function buildSources(Collection $contexts): array
    {
        $sources = $contexts->map(fn ($c) => [
            'entity_type' => $c->entity_type,
            'entity_id' => (int) $c->entity_id,
        ])->unique()->values();

        $productIds = $sources->where('entity_type', 'product')->pluck('entity_id')->all();
        $products = Product::with(['media.asset'])
            ->whereIn('id', $productIds)
            ->get(['id', 'name', 'slug', 'min_price'])
            ->keyBy('id');

        return $sources->map(function (array $source) use ($products) {
            if ($source['entity_type'] === 'product') {
                $product = $products->get($source['entity_id']);
                $source['product_name'] = $product?->name;
                $source['product_slug'] = $product?->slug;
                $source['product_price'] = $product?->min_price !== null ? (float) $product->min_price : null;
                $source['product_thumbnail'] = $product
                    ? ($product->media->firstWhere('is_thumbnail', true) ?? $product->media->first())?->asset?->url
                    : null;
            }

            return $source;
        })->values()->all();
    }

    private function checkBudget(string $subject, ?int $userId): void
    {
        $minuteKey = "ai_chat:{$subject}:m:".now()->format('YmdHi');
        Cache::add($minuteKey, 0, now()->addMinute());

        if (Cache::increment($minuteKey) > self::MINUTE_LIMIT) {
            Log::warning('[AI] chat per-minute budget exceeded', ['user_id' => $userId, 'subject' => $subject]);

            throw new AiTokenBudgetExceededException;
        }

        $dailyKey = "ai_chat:{$subject}:d:".now()->format('Ymd');
        Cache::add($dailyKey, 0, now()->endOfDay());

        if (Cache::increment($dailyKey) > self::DAILY_LIMIT) {
            Log::warning('[AI] chat daily budget exceeded', ['user_id' => $userId, 'subject' => $subject]);

            throw new AiTokenBudgetExceededException;
        }
    }
}
