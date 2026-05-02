<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductVariantController extends \App\Http\Controllers\Controller
{
    public function store(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => []]);
    }
}
