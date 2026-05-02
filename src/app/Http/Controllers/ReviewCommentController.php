<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewCommentController extends Controller
{
    public function store(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => []]);
    }
}
