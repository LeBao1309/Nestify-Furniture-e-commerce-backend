<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewModerationController extends \App\Http\Controllers\Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function approve(int $id): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function reject(int $id): JsonResponse
    {
        return response()->json(['data' => []]);
    }
}
