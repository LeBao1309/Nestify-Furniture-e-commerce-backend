<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends \App\Http\Controllers\Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function destroy(int $id): JsonResponse
    {
        return response()->json(['data' => []]);
    }
}
