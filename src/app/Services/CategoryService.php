<?php

namespace App\Services;

use App\Models\Category;
use App\Services\MediaService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;

class CategoryService
{
    /**
     * Resolve MediaService lazily, only when an asset actually needs deleting.
     *
     * Decision: constructor-injecting MediaService would force the Cloudinary
     * client to be built on EVERY category operation (list, create, update…),
     * and that client throws "Invalid configuration" when Cloudinary env vars are
     * absent (e.g. in the test suite). Resolving it here means Cloudinary is only
     * touched when we genuinely replace/clear/delete a category image.
     */
    private function media(): MediaService
    {
        return app(MediaService::class);
    }

    /**
     * Get all root categories with their children (2-level tree).
     */
    public function allWithChildren(): Collection
    {
        Log::info('CategoryService: fetching category tree');

        return Category::root()
            ->with(['asset', 'children.asset'])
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
            ->with(['asset', 'children.asset'])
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

        return $category->load('asset');
    }

    /**
     * Update an existing category.
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function update(int $id, array $data): Category
    {
        $category = Category::findOrFail($id);

        if (! empty($data['parent_id']) && (int) $data['parent_id'] !== $category->parent_id) {
            // A category can't be its own parent (would create a self-referential cycle).
            if ((int) $data['parent_id'] === $category->id) {
                throw new \InvalidArgumentException('Danh mục không thể là cha của chính nó.');
            }

            // Enforce max 2 levels: the new parent must itself be a root.
            $newParent = Category::findOrFail($data['parent_id']);
            if ($newParent->parent_id !== null) {
                throw new \InvalidArgumentException('Danh mục chỉ hỗ trợ tối đa 2 cấp.');
            }

            // A category that already has children can't become a child itself,
            // otherwise its children would end up at level 3.
            if ($category->children()->exists()) {
                throw new \InvalidArgumentException('Danh mục đang có danh mục con nên không thể chuyển thành danh mục con.');
            }
        }

        // Capture the previous Cloudinary asset id before the row changes so we can
        // delete it if the image is being replaced or cleared. Only act when the
        // caller actually sent image_public_id (a partial update that omits it must
        // not touch the existing image).
        $oldPublicId = $category->image_public_id;

        $category->update($data);
        Log::info('CategoryService: category updated', ['id' => $id]);

        if (array_key_exists('image_public_id', $data)) {
            $newPublicId = $category->image_public_id;
            if ($oldPublicId && $oldPublicId !== $newPublicId) {
                $this->media()->destroyRaw($oldPublicId);
            }
        }

        return $category->fresh()->load('asset');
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

        // Can't delete a parent that still has child categories (would orphan them).
        if ($category->children()->exists()) {
            throw new \LogicException('Không thể xóa danh mục đang có danh mục con.');
        }

        $activeProductCount = $category->products()->where('status', 'active')->count();
        if ($activeProductCount > 0) {
            Log::warning('CategoryService: cannot delete category with active products', [
                'id'    => $id,
                'count' => $activeProductCount,
            ]);
            throw new \LogicException("Không thể xóa danh mục có {$activeProductCount} sản phẩm đang hoạt động.");
        }

        $publicId = $category->image_public_id;

        $category->delete();
        Log::info('CategoryService: category deleted', ['id' => $id]);

        // Best-effort cleanup of the category's Cloudinary image after the row is gone.
        if ($publicId) {
            $this->media()->destroyRaw($publicId);
        }
    }
}
