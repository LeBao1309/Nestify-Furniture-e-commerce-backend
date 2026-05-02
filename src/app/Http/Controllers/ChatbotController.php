<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatbotController extends Controller
{
    public function chat(Request $request): JsonResponse
    {
        return response()->json(['data' => []]);
    }
}
