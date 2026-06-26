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
        $result = $this->generator->generate($request->validated());

        return response()->json(['data' => $result]);
    }
}
