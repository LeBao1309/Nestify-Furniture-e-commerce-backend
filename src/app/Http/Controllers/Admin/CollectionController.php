<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CuratedCollectionResource;
use App\Models\CuratedCollection;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CollectionController extends Controller
{
    public function productOptions(): JsonResponse
    {
        return response()->json(['data' => Product::query()
            ->select(['id', 'name', 'slug', 'status'])->orderBy('name')->get()]);
    }

    public function index(): JsonResponse
    {
        return response()->json(['data' => CuratedCollectionResource::collection(
            CuratedCollection::query()->with(['products.category', 'products.variants', 'products.media'])
                ->orderByRaw('CASE WHEN position IS NULL THEN 1 ELSE 0 END')->orderBy('position')->orderByDesc('created_at')->get()
        )]);
    }

    public function show(CuratedCollection $collection): JsonResponse
    {
        return response()->json(['data' => new CuratedCollectionResource($collection->load(['products.category', 'products.variants', 'products.media']))]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(['data' => new CuratedCollectionResource($this->persist(new CuratedCollection, $this->validated($request)))], 201);
    }

    public function update(Request $request, CuratedCollection $collection): JsonResponse
    {
        return response()->json(['data' => new CuratedCollectionResource($this->persist($collection, $this->validated($request, $collection)))]);
    }

    public function destroy(CuratedCollection $collection): JsonResponse
    {
        $collection->delete();

        return response()->json(null, 204);
    }

    private function validated(Request $request, ?CuratedCollection $collection = null): array
    {
        return $request->validate([
            'name' => [$collection ? 'sometimes' : 'required', 'string', 'max:255'],
            'slug' => [$collection ? 'sometimes' : 'required', 'string', 'max:255', 'alpha_dash', Rule::unique('collections', 'slug')->ignore($collection?->id)],
            'description' => ['nullable', 'string', 'max:3000'], 'is_active' => ['boolean'],
            'show_on_home' => ['boolean'], 'position' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'products' => ['sometimes', 'array', 'max:100'],
            'products.*.id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'products.*.position' => ['required', 'integer', 'distinct', 'min:1', 'max:9999'],
        ]);
    }

    private function persist(CuratedCollection $collection, array $data): CuratedCollection
    {
        return DB::transaction(function () use ($collection, $data) {
            $products = $data['products'] ?? null;
            unset($data['products']);
            $collection->fill($data)->save();
            if ($products !== null) {
                $collection->products()->sync(collect($products)->mapWithKeys(
                    fn (array $product) => [$product['id'] => ['position' => $product['position']]]
                )->all());
            }

            return $collection->load(['products.category', 'products.variants', 'products.media']);
        });
    }
}
