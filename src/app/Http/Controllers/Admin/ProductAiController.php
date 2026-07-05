<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\GenerateProductDescriptionRequest;
use App\Services\ProductDescriptionGenerator;
use Illuminate\Http\JsonResponse;

class ProductAiController extends Controller
{
    public function __construct(private readonly ProductDescriptionGenerator $generator) {}

    /**
     * POST /api/admin/products/ai/description — draft an SEO description + meta
     * fields from a product's basic info. Returns a draft the admin can edit.
     */
    public function generate(GenerateProductDescriptionRequest $request): JsonResponse
    {
        $data = $request->validated();
        $count = (int) ($data['count'] ?? 1);

        $result = $count > 1
            ? $this->generator->generateVariations($data, $count)
            : $this->generator->generate($data, $data['field'] ?? 'all');

        return response()->json(['data' => $result]);
    }
}
