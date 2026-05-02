<?php

namespace App\Http\Controllers\Auth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PasswordResetController extends \App\Http\Controllers\Controller
{
    public function sendLink(Request $request): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function reset(Request $request): JsonResponse
    {
        return response()->json(['data' => []]);
    }
}
