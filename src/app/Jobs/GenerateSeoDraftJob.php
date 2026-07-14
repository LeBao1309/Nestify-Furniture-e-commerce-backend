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
use InvalidArgumentException;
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

    /**
     * Exceptions that should fail immediately without retry.
     * InvalidArgumentException = validation/input error, not transient.
     * Retryable errors (timeout, rate-limit) are not listed here.
     */
    public bool $failOnTimeout = false;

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

    /**
     * Determine if the job should be retried after an exception.
     *
     * Validation errors (InvalidArgumentException) = product input is invalid,
     * not a transient issue. Fail immediately without consuming retry budget.
     *
     * Network/rate-limit errors = transient, retry with backoff.
     */
    public function shouldRetry(Throwable $e): bool
    {
        if ($e instanceof InvalidArgumentException) {
            // Input validation failed — no point retrying, record failure immediately
            return false;
        }
        // All other exceptions (timeout, gateway error, API failure) should retry
        return true;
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

        try {
            $result = $generator->generate($this->buildInput($product), 'all');

            // Enforce: all 4 core SEO fields must be non-empty from AI generation.
            // Partial results indicate incomplete synthesis and should be rejected.
            $requiredFields = ['meta_title', 'meta_description', 'description', 'focus_keyword'];
            foreach ($requiredFields as $field) {
                if (empty($result[$field] ?? null)) {
                    throw new InvalidArgumentException(
                        "AI generation incomplete: missing or empty '{$field}' field. "
                        . "All 4 SEO fields (title, description, meta, keyword) are mandatory."
                    );
                }
            }

            ProductSeoDraft::updateOrCreate(
                ['product_id' => $product->id],
                [
                    'batch_id' => $this->batch()?->id,
                    'status' => 'pending',
                    'description' => $result['description'],
                    'meta_title' => $result['meta_title'],
                    'meta_description' => $result['meta_description'],
                    'focus_keyword' => $result['focus_keyword'],
                    'error' => null,
                    'generated_at' => now(),
                ],
            );
        } catch (InvalidArgumentException $e) {
            // Input validation error = product data is invalid.
            // Fail immediately without retrying (permanent failure).
            // Call $this->fail() to mark job as failed and invoke failed() callback.
            // This prevents retry loop; InvalidArgumentException will NOT consume retry budget.
            $this->fail($e);
            return;
        }
        // All other exceptions (network, timeouts, API errors) bubble up
        // and Laravel retries per $tries + backoff() automatically.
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
