<?php

namespace App\Http\Controllers;

use App\Http\Resources\CategoryResource;
use App\Services\CategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function __construct(private readonly CategoryService $service) {}

    /**
     * GET /api/categories — public category tree (root + children).
     */
    public function index(Request $request): JsonResponse
    {
        $categories = $this->service->allWithChildren();

        return response()->json([
            'data' => CategoryResource::collection($categories),
        ]);
    }

    /**
     * GET /api/categories/{slug} — public category detail.
     */
    public function show(string $slug): JsonResponse
    {
        try {
            $category = $this->service->findBySlug($slug);

            return response()->json([
                'data' => new CategoryResource($category),
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Danh mục không tồn tại.'],
            ], 404);
        }
    }
}
