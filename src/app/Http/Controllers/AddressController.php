<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AddressController extends Controller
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

    public function setDefault(int $id): JsonResponse
    {
        return response()->json(['data' => []]);
    }
}
