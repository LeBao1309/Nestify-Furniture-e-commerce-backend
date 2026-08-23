<?php

namespace App\Http\Controllers;

use App\Enums\ProductStatus;
use App\Http\Resources\CuratedCollectionResource;
use App\Models\CuratedCollection;
use Illuminate\Http\JsonResponse;

class CollectionController extends Controller
{
    public function index(): JsonResponse
    {
        $collections = CuratedCollection::query()->where('is_active', true)
            ->with(['products' => fn ($query) => $query->where('products.status', ProductStatus::Active)
                ->with(['category', 'variants', 'media'])])
            ->orderByRaw('CASE WHEN position IS NULL THEN 1 ELSE 0 END')->orderBy('position')->orderByDesc('created_at')->get();

        return response()->json(['data' => CuratedCollectionResource::collection($collections)]);
    }

    public function show(string $slug): JsonResponse
    {
        $collection = CuratedCollection::query()->where('slug', $slug)->where('is_active', true)
            ->with(['products' => fn ($query) => $query->where('products.status', ProductStatus::Active)
                ->with(['category', 'variants', 'media'])])->firstOrFail();

        return response()->json(['data' => new CuratedCollectionResource($collection)]);
    }
}
