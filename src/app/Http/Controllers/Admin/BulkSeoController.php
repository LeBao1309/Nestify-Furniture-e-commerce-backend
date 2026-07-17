<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MediaType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Product\BulkSeoRequest;
use App\Http\Requests\Product\UpdateSeoDraftRequest;
use App\Jobs\GenerateSeoDraftJob;
use App\Models\Product;
use App\Models\ProductSeoDraft;
use App\Services\SeoScoreCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;

/**
 * Bulk AI SEO generation + review. Admin fans out a batch of per-product jobs
 * (POST bulk), the jobs stage drafts in product_seo_drafts, and the admin reviews
 * each draft here — applying it onto the product or dismissing it.
 */
class BulkSeoController extends Controller
{
    /**
     * POST products/seo/bulk — queue SEO generation for products missing SEO
     * ('missing') or for an explicit id list ('selected'). Products that already
     * have a pending draft are skipped so we don't re-spend AI calls.
     */
    public function bulk(BulkSeoRequest $request): JsonResponse
    {
        $data = $request->validated();

        $query = $data['scope'] === 'selected'
            ? Product::whereIn('id', $data['product_ids'])
            : Product::active()->where(fn ($q) => $q->whereNull('meta_title')->orWhereNull('meta_description'));

        $ids = $query
            ->whereDoesntHave('seoDraft', fn ($q) => $q->where('status', 'pending'))
            ->pluck('id');

        if ($ids->isEmpty()) {
            return response()->json(['data' => ['batch_id' => null, 'queued' => 0]]);
        }

        $batch = Bus::batch($ids->map(fn ($id) => new GenerateSeoDraftJob((int) $id))->all())
            ->name('seo-bulk')
            ->allowFailures()
            ->dispatch();

        return response()->json(['data' => ['batch_id' => $batch->id, 'queued' => $ids->count()]]);
    }

    /**
     * GET products/seo/drafts?status=pending|failed — drafts awaiting review, with
     * the product name + thumbnail the review screen needs.
     */
    public function drafts(Request $request): JsonResponse
    {
        $status = in_array($request->query('status'), ['pending', 'failed'], true)
            ? $request->query('status')
            : 'pending';

        $drafts = ProductSeoDraft::where('status', $status)
            ->with(['product:id,name,slug', 'product.media' => fn ($q) => $q->whereHas('asset', fn ($a) => $a->where('type', MediaType::Image))->with('asset')->limit(1)])
            ->latest('generated_at')
            ->paginate(20)
            ->through(fn (ProductSeoDraft $draft) => [
                'id' => $draft->id,
                'product_id' => $draft->product_id,
                'product_name' => $draft->product?->name,
                'thumbnail' => $draft->product?->media->first()?->asset?->url,
                'status' => $draft->status,
                'description' => $draft->description,
                'meta_title' => $draft->meta_title,
                'meta_description' => $draft->meta_description,
                'focus_keyword' => $draft->focus_keyword,
                'error' => $draft->error,
                'generated_at' => $draft->generated_at,
            ]);

        return response()->json($drafts);
    }

    /** PATCH products/{product}/seo/draft — edit a staged pending draft only. */
    public function updateDraft(UpdateSeoDraftRequest $request, Product $product): JsonResponse
    {
        $draft = $product->seoDraft;
        if (! $draft || $draft->status !== 'pending') {
            abort(404);
        }

        $draft->update($request->validated());

        return response()->json(['data' => [
            'id' => $draft->id,
            'product_id' => $draft->product_id,
            'status' => $draft->status,
            'description' => $draft->description,
            'meta_title' => $draft->meta_title,
            'meta_description' => $draft->meta_description,
            'focus_keyword' => $draft->focus_keyword,
            'pending_draft_score' => SeoScoreCalculator::compute([
                'metaTitle' => $draft->meta_title,
                'metaDescription' => $draft->meta_description,
                'description' => $draft->description,
                'focusKeyword' => $draft->focus_keyword,
            ]),
            'generated_at' => $draft->generated_at,
        ]]);
    }

    /**
     * POST products/{product}/seo/draft/apply — copy the draft's non-empty fields
     * onto the product and mark it applied.
     */
    public function apply(Product $product): JsonResponse
    {
        $draft = $product->seoDraft;
        if (! $draft || $draft->status === 'applied') {
            abort(404);
        }

        $fields = array_filter([
            'description' => $draft->description,
            'meta_title' => $draft->meta_title,
            'meta_description' => $draft->meta_description,
            'focus_keyword' => $draft->focus_keyword,
        ], fn ($value) => filled($value));

        $product->fill($fields)->save();
        $draft->update(['status' => 'applied']);

        return response()->json(['data' => ['product_id' => $product->id, 'status' => 'applied']]);
    }

    /** POST products/{product}/seo/draft/dismiss — discard the draft. */
    public function dismiss(Product $product): JsonResponse
    {
        $draft = $product->seoDraft;
        if (! $draft) {
            abort(404);
        }

        $draft->update(['status' => 'dismissed']);

        return response()->json(['data' => ['product_id' => $product->id, 'status' => 'dismissed']]);
    }

    /** GET products/seo/bulk/{batchId} — batch progress for the review screen poll. */
    public function batch(string $batchId): JsonResponse
    {
        $batch = Bus::findBatch($batchId);
        if (! $batch) {
            abort(404);
        }

        return response()->json(['data' => [
            'id' => $batch->id,
            'total' => $batch->totalJobs,
            'pending' => $batch->pendingJobs,
            'processed' => $batch->processedJobs(),
            'failed' => $batch->failedJobs,
            'finished' => $batch->finished(),
        ]]);
    }
}
