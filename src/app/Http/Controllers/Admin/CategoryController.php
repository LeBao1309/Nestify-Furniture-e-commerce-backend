<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Services\CategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function __construct(private readonly CategoryService $service) {}

    /**
     * GET /api/admin/categories — list all categories (tree).
     */
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => CategoryResource::collection($this->service->allWithChildren()),
        ]);
    }

    /**
     * POST /api/admin/categories — create a category.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name'      => ['required', 'string', 'max:255'],
            'slug'      => ['required', 'string', 'max:255', 'alpha_dash', 'unique:categories,slug'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'image_url' => ['nullable', 'string', 'url', 'max:500'],
            'image_public_id' => ['nullable', 'string', 'max:255'],
            'media_asset_id' => ['nullable', 'integer', 'exists:media_assets,id'],
        ]);

        try {
            $category = $this->service->create($data);

            return response()->json([
                'data' => new CategoryResource($category),
            ], 201);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'error' => ['code' => 'VALIDATION_FAILED', 'message' => $e->getMessage()],
            ], 422);
        }
    }

    /**
     * PATCH /api/admin/categories/{id} — update a category.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'name'      => ['sometimes', 'string', 'max:255'],
            'slug'      => ['sometimes', 'string', 'max:255', 'alpha_dash', Rule::unique('categories', 'slug')->ignore($id)],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'image_url' => ['nullable', 'string', 'url', 'max:500'],
            'image_public_id' => ['nullable', 'string', 'max:255'],
            'media_asset_id' => ['nullable', 'integer', 'exists:media_assets,id'],
        ]);

        try {
            $category = $this->service->update($id, $data);

            return response()->json([
                'data' => new CategoryResource($category),
            ]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Danh mục không tồn tại.'],
            ], 404);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'error' => ['code' => 'VALIDATION_FAILED', 'message' => $e->getMessage()],
            ], 422);
        }
    }

    /**
     * DELETE /api/admin/categories/{id} — delete a category.
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $this->service->delete($id);

            return response()->json(null, 204);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Danh mục không tồn tại.'],
            ], 404);
        } catch (\LogicException $e) {
            return response()->json([
                'error' => ['code' => 'HAS_ACTIVE_PRODUCTS', 'message' => $e->getMessage()],
            ], 409);
        }
    }
}
