<?php

namespace App\Services;

use App\Models\Category;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;

class CategoryService
{
    /**
     * Get all root categories with their children (2-level tree).
     */
    public function allWithChildren(): Collection
    {
        Log::info('CategoryService: fetching category tree');

        return Category::root()
            ->with('children')
            ->get();
    }

    /**
     * Find a category by slug, including children.
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function findBySlug(string $slug): Category
    {
        Log::info('CategoryService: finding category by slug', ['slug' => $slug]);

        return Category::where('slug', $slug)
            ->with('children')
            ->firstOrFail();
    }

    /**
     * Create a new category.
     */
    public function create(array $data): Category
    {
        // Enforce max 2 levels of nesting
        if (! empty($data['parent_id'])) {
            $parent = Category::findOrFail($data['parent_id']);
            if ($parent->parent_id !== null) {
                throw new \InvalidArgumentException('Danh mục chỉ hỗ trợ tối đa 2 cấp.');
            }
        }

        $category = Category::create($data);
        Log::info('CategoryService: category created', ['id' => $category->id, 'name' => $category->name]);

        return $category;
    }

    /**
     * Update an existing category.
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function update(int $id, array $data): Category
    {
        $category = Category::findOrFail($id);

        // Enforce max 2 levels if parent changes
        if (! empty($data['parent_id']) && $data['parent_id'] !== $category->parent_id) {
            $newParent = Category::findOrFail($data['parent_id']);
            if ($newParent->parent_id !== null) {
                throw new \InvalidArgumentException('Danh mục chỉ hỗ trợ tối đa 2 cấp.');
            }
        }

        $category->update($data);
        Log::info('CategoryService: category updated', ['id' => $id]);

        return $category->fresh();
    }

    /**
     * Delete a category (only if it has no active products).
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     * @throws \LogicException
     */
    public function delete(int $id): void
    {
        $category = Category::findOrFail($id);

        $activeProductCount = $category->products()->where('status', 'active')->count();
        if ($activeProductCount > 0) {
            Log::warning('CategoryService: cannot delete category with active products', [
                'id'    => $id,
                'count' => $activeProductCount,
            ]);
            throw new \LogicException("Không thể xóa danh mục có {$activeProductCount} sản phẩm đang hoạt động.");
        }

        $category->delete();
        Log::info('CategoryService: category deleted', ['id' => $id]);
    }
}
