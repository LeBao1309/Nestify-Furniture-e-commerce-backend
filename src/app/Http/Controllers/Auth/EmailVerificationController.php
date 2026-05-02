<?php

namespace App\Http\Controllers\Auth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends \App\Http\Controllers\Controller
{
    public function verify(Request $request): JsonResponse
    {
        return response()->json(['data' => []]);
    }
}
