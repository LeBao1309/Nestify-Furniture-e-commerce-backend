<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    public function payos(Request $request): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function stripe(Request $request): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function cloudinary(Request $request): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function signMedia(Request $request): JsonResponse
    {
        return response()->json(['data' => []]);
    }
}
