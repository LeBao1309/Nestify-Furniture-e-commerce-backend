<?php

namespace App\Jobs;

use App\Enums\MediaType;
use App\Models\Product;
use App\Models\ProductSeoDraft;
use App\Services\ProductDescriptionGenerator;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Str;
use Throwable;

/**
 * Generates a full SEO draft (description + meta) for one product and stages it
 * in product_seo_drafts for admin review. One product per job so a batch of them
 * fans out with isolated retries; the AI rate quota is respected via the
 * 'ai-seo' limiter and per-job backoff on failure.
 */
class GenerateSeoDraftJob implements ShouldQueue
{
    use Batchable, Queueable;

    public int $tries = 3;

    public function __construct(public int $productId) {}

    /** @return array<int, int> seconds to wait before each retry (429/AI hiccups). */
    public function backoff(): array
    {
        return [30, 60, 120];
    }

    /** Cap AI calls at 10/min across all bulk jobs to stay under the LLM rate quota. */
    public function middleware(): array
    {
        return [new RateLimited('ai-seo')];
    }

    public function handle(ProductDescriptionGenerator $generator): void
    {
        // If another job in the batch failed hard and the batch was cancelled,
        // stop doing (billable) AI work.
        if ($this->batch()?->cancelled()) {
            return;
        }

        $product = Product::with(['category', 'media'])->find($this->productId);
        if (! $product) {
            return;
        }

        $result = $generator->generate($this->buildInput($product), 'all');

        ProductSeoDraft::updateOrCreate(
            ['product_id' => $product->id],
            [
                'batch_id' => $this->batch()?->id,
                'status' => 'pending',
                'description' => $result['description'] ?? null,
                'meta_title' => $result['meta_title'] ?? null,
                'meta_description' => $result['meta_description'] ?? null,
                'focus_keyword' => $result['focus_keyword'] ?? null,
                'error' => null,
                'generated_at' => now(),
            ],
        );
    }

    /** After the final retry, record the failure so it shows in the review "Lỗi" tab. */
    public function failed(Throwable $e): void
    {
        ProductSeoDraft::updateOrCreate(
            ['product_id' => $this->productId],
            [
                'batch_id' => $this->batch()?->id,
                'status' => 'failed',
                'error' => Str::limit($e->getMessage(), 490),
                'generated_at' => now(),
            ],
        );
    }

    /** Assemble the generator input straight from the product's own data. */
    private function buildInput(Product $product): array
    {
        return [
            'name' => $product->name,
            'category' => $product->category?->name,
            'keyword' => $product->focus_keyword,
            'attributes' => $product->attributes ?? [],
            'description' => $product->description,
            'image_urls' => $product->media
                ->filter(fn ($m) => $m->asset?->type === MediaType::Image)
                ->map(fn ($m) => $m->asset?->url)
                ->filter()
                ->take(4)
                ->values()
                ->all(),
        ];
    }
}
