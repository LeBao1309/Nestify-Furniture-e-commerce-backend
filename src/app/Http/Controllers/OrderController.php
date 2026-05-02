<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function show(int $id): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function createPaymentSession(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function cancel(int $id): JsonResponse
    {
        return response()->json(['data' => []]);
    }
}
