<?php

namespace App\Http\Controllers\Auth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LogoutController extends \App\Http\Controllers\Controller
{
    public function destroy(Request $request): JsonResponse
    {
        return response()->json(['data' => []]);
    }
}
