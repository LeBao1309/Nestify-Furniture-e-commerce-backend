<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Product;

class RecentlyViewedService
{
    public const VIEW_ACTION = 'product_viewed';

    public function record(int $userId, Product $product): void
    {
        AuditLog::create([
            'user_id'     => $userId,
            'action'      => self::VIEW_ACTION,
            'entity_type' => 'product',
            'entity_id'   => $product->id,
        ]);
    }

    public function list(int $userId, int $limit): \Illuminate\Support\Collection
    {
        // Dedup dalam PHP để portable giữa Postgres và sqlite (không DISTINCT ON).
        // Giới hạn cửa sổ quét để tránh tải toàn bộ lịch sử.
        $events = AuditLog::query()
            ->where('user_id', $userId)
            ->where('action', self::VIEW_ACTION)
            ->where('entity_type', 'product')
            ->orderByDesc('created_at')
            ->limit(500)
            ->get(['entity_id']);

        $orderedIds = $events->pluck('entity_id')->unique()->take($limit)->values();

        if ($orderedIds->isEmpty()) {
            return collect();
        }

        $products = Product::active()
            ->with([
                'category',
                'variants' => fn ($q) => $q->active(),
                'media'    => fn ($q) => $q->orderBy('sort_order')->limit(1),
            ])
            ->whereIn('id', $orderedIds)
            ->get()
            ->keyBy('id');

        // Giữ đúng thứ tự mới-nhất-trước; bỏ id đã bị lọc (archived/đã xoá).
        return $orderedIds
            ->map(fn ($id) => $products->get($id))
            ->filter()
            ->values();
    }
}
