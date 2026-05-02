<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends \App\Http\Controllers\Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function assignRoles(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => []]);
    }
}
