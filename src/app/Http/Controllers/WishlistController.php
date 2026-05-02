<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WishlistController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function addItem(Request $request): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function removeItem(int $id): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function updateItem(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function moveToCart(int $id): JsonResponse
    {
        return response()->json(['data' => []]);
    }
}
