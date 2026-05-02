<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function index(string $slug): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function store(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => []]);
    }
}
