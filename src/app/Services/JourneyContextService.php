<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\RoomScene;
use App\Models\User;
use App\Models\WishlistItem;
use Illuminate\Support\Collection;

final class JourneyContextService
{
    public function __construct(private readonly RecentlyViewedService $recentlyViewed) {}

    public function build(User $user): array
    {
        if ($user->personalization_enabled === false) {
            return $this->emptyContext(false);
        }

        $viewed = $this->recentlyViewed->list($user->id, 12);
        $wishlistItems = WishlistItem::query()
            ->whereHas('wishlist', fn ($query) => $query->where('user_id', $user->id))
            ->with('product.category')
            ->latest('added_at')
            ->get();
        $latestRoom = RoomScene::query()
            ->where('user_id', $user->id)
            ->with('items.variant.product.category')
            ->latest('updated_at')
            ->first();

        $roomProductIds = $latestRoom?->items
            ->pluck('variant.product_id')->filter()->unique()->values() ?? collect();
        $wishlistProductIds = $wishlistItems->pluck('product_id')->filter()->unique()->values();
        $viewedProductIds = $viewed->pluck('id');
        $purchasedProductIds = OrderItem::query()
            ->whereHas('order', fn ($query) => $query
                ->where('user_id', $user->id)
                ->where('status', '!=', OrderStatus::Cancelled))
            ->whereHas('variant')
            ->with('variant:id,product_id')
            ->get()
            ->pluck('variant.product_id')
            ->filter()
            ->unique()
            ->values();

        $categorySignals = $this->categorySignals($viewed, $wishlistItems, $latestRoom?->items ?? collect());
        $excludedIds = $viewedProductIds
            ->merge($wishlistProductIds)
            ->merge($roomProductIds)
            ->merge($purchasedProductIds)
            ->unique()
            ->values();
        $discovery = $this->discovery($categorySignals, $excludedIds);

        $continuation = null;
        if ($latestRoom) {
            $continuation = [
                'type' => 'room',
                'room' => [
                    'id' => $latestRoom->id,
                    'name' => $latestRoom->name,
                    'preview_url' => $latestRoom->preview_url,
                    'item_count' => $latestRoom->items->count(),
                    'updated_at' => $latestRoom->updated_at?->toIso8601String(),
                ],
                'reason' => ['code' => 'latest_saved_room', 'label' => 'Không gian bạn chỉnh gần nhất'],
            ];
        } elseif ($viewed->isNotEmpty()) {
            $continuation = [
                'type' => 'product',
                'product' => $viewed->first(),
                'reason' => ['code' => 'latest_viewed_product', 'label' => 'Sản phẩm bạn xem gần nhất'],
            ];
        } elseif ($wishlistItems->isNotEmpty()) {
            $continuation = [
                'type' => 'wishlist',
                'reason' => ['code' => 'saved_for_consideration', 'label' => 'Những lựa chọn bạn đang cân nhắc'],
            ];
        }

        return [
            'enabled' => true,
            'continuation' => $continuation,
            'signals' => [
                'saved_room_count' => RoomScene::where('user_id', $user->id)->count(),
                'wishlist_count' => $wishlistItems->count(),
                'viewed_count' => $viewed->count(),
                'considered_categories' => $categorySignals->take(3)->values()->all(),
            ],
            'discovery' => $discovery,
        ];
    }

    public function clearHistory(User $user): void
    {
        $user->auditLogs()
            ->where('action', RecentlyViewedService::VIEW_ACTION)
            ->where('entity_type', 'product')
            ->delete();
    }

    private function emptyContext(bool $enabled): array
    {
        return [
            'enabled' => $enabled,
            'continuation' => null,
            'signals' => [
                'saved_room_count' => 0,
                'wishlist_count' => 0,
                'viewed_count' => 0,
                'considered_categories' => [],
            ],
            'discovery' => [],
        ];
    }

    private function categorySignals(Collection $viewed, Collection $wishlistItems, Collection $roomItems): Collection
    {
        $signals = collect();
        $add = function ($category, int $weight, string $source) use (&$signals): void {
            if (! $category) return;
            $current = $signals->get($category->id, [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'score' => 0,
                'sources' => [],
            ]);
            $current['score'] += $weight;
            $current['sources'][] = $source;
            $current['sources'] = array_values(array_unique($current['sources']));
            $signals->put($category->id, $current);
        };

        foreach ($viewed->values() as $index => $product) {
            $add($product->category, max(1, 6 - $index), 'recently_viewed');
        }
        foreach ($wishlistItems as $item) {
            $add($item->product?->category, 7, 'wishlist');
        }
        foreach ($roomItems as $item) {
            $add($item->variant?->product?->category, 10, 'room');
        }

        return $signals->sortByDesc('score')->values();
    }

    private function discovery(Collection $categorySignals, Collection $excludedIds): Collection
    {
        $candidates = collect();
        foreach ($categorySignals->take(3) as $signal) {
            if ($candidates->count() >= 8) break;
            $products = Product::active()
                ->where('category_id', $signal['id'])
                ->whereNotIn('id', $excludedIds)
                ->with(['category', 'variants' => fn ($query) => $query->active(), 'media.asset'])
                ->latest()
                ->limit(8 - $candidates->count())
                ->get();
            foreach ($products as $product) {
                $candidates->push([
                    'product' => $product,
                    'reason' => [
                        'code' => 'considered_category',
                        'label' => "Vì bạn đang cân nhắc {$signal['name']}",
                        'category' => ['id' => $signal['id'], 'name' => $signal['name'], 'slug' => $signal['slug']],
                        'sources' => $signal['sources'],
                    ],
                ]);
            }
        }

        return $candidates;
    }
}
