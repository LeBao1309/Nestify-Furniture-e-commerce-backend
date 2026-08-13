<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\RecentlyViewedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class RecentlyViewedController extends Controller
{
    public function __construct(private readonly RecentlyViewedService $service) {}

    public function index(Request $request): JsonResponse
    {
        abort_if($request->user()->isStaff(), 403);
        if ($request->user()->personalization_enabled === false) {
            return response()->json(['data' => []]);
        }
        $limit = (int) $request->integer('limit', 10);
        $limit = max(1, min($limit, 20));

        $products = $this->service->list($request->user()->id, $limit);

        return response()->json([
            'data' => ProductResource::collection($products),
        ]);
    }

    public function store(Request $request, string $slug): Response
    {
        abort_if($request->user()->isStaff(), 403);
        if ($request->user()->personalization_enabled === false) {
            return response()->noContent();
        }
        $product = Product::active()->where('slug', $slug)->firstOrFail();
        $this->service->record($request->user()->id, $product);

        return response()->noContent();
    }
}
