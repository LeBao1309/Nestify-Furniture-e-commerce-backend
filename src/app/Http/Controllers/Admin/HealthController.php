<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HealthController extends \App\Http\Controllers\Controller
{
    public function deep(Request $request): JsonResponse
    {
        return response()->json(['data' => []]);
    }
}
