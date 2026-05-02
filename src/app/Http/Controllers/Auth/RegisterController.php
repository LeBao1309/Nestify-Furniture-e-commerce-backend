<?php

namespace App\Http\Controllers\Auth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RegisterController extends \App\Http\Controllers\Controller
{
    public function store(Request $request): JsonResponse
    {
        return response()->json(['data' => []]);
    }
}
