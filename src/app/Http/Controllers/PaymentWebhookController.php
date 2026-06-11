<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    public function __construct(
        private readonly PaymentService $paymentService,
    ) {}

    /**
     * POST /api/webhooks/payment/payos — no auth:sanctum (gateway callback)
     * PaymentSignatureInvalidException bubbles to global handler → 400
     */
    public function payos(Request $request): JsonResponse
    {
        $this->paymentService->handleCallback('payos', $request);
        return response()->json(['data' => ['received' => true]]);
    }

    /**
     * POST /api/webhooks/payment/stripe — no auth:sanctum (gateway callback)
     * PaymentSignatureInvalidException bubbles to global handler → 400
     */
    public function stripe(Request $request): JsonResponse
    {
        $this->paymentService->handleCallback('stripe', $request);
        return response()->json(['data' => ['received' => true]]);
    }

    public function cloudinary(Request $request): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function signMedia(Request $request): JsonResponse
    {
        $params = $request->validate([
            'timestamp' => ['required', 'integer'],
            'folder'    => ['nullable', 'string'],
        ]);

        $apiSecret = config('cloudinary.api_secret');

        ksort($params);
        $stringToSign = [];
        foreach ($params as $key => $value) {
            if ($value !== '' && $value !== null) {
                $stringToSign[] = "{$key}={$value}";
            }
        }

        $signature = sha1(implode('&', $stringToSign) . $apiSecret);

        return response()->json([
            'data' => [
                'signature'  => $signature,
                'api_key'    => config('cloudinary.api_key'),
                'cloud_name' => config('cloudinary.cloud_name'),
                'timestamp'  => $params['timestamp'],
            ],
        ]);
    }
}
